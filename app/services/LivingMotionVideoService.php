<?php

declare(strict_types=1);

namespace App\services;

use finfo;
use InvalidArgumentException;
use PDO;
use Src\Media\LivingMotion\LivingMotionMediaPrimitives;
use Src\Media\R2StorageService;
use Throwable;

/**
 * ATG Sovereign Living Motion Photo-to-Video Service.
 *
 * Multi-tier architecture:
 *  - Tier 1: Cloud Diffusion I2V (Fal.ai Kling 2.1 / OmniHuman, Veo, Replicate, or ATG GPU Sidecar)
 *  - Tier 2: Parallel Gemini Neural Keyframes (curl_multi) + Gemini Neural TTS (24kHz PCM -> WAV)
 *            + Server Lightweight H.264 MP4 (ffmpeg xfade=transition=fade + zoompan) + Client WebGL2 478-Point Delaunay Morph
 *  - Tier 3: Deterministic Offline / Test Safe Fallback
 */
final class LivingMotionVideoService
{
    public const MAX_AUDIO_BYTES = 8 * 1024 * 1024; // 8 MB (supports up to 30s WAV/WebM/M4A voice clips)
    public const MAX_VIDEO_DOWNLOAD_BYTES = 35 * 1024 * 1024; // 35 MB
    public const STORAGE_SUBDIR = 'public/uploads/heirloom-videos';
    public const LOCAL_QUEUE_PREFIX = 'local_queue:';
    public const LOCAL_RUNNING_PREFIX = 'local_running:';
    public const STALE_LOCAL_JOB_SECONDS = 180;
    public const DEFAULT_FFMPEG_MODE = 'lightweight';
    public const DEFAULT_FFMPEG_THREADS = 2;
    public const BRAND_WATERMARK_TEXT = 'myfamilyplatform.com';
    public const MEMORY_REEL_MIN_PHOTOS = 2;
    public const MEMORY_REEL_MAX_PHOTOS = 5;
    public const DEFAULT_DAILY_QUOTA_STANDARD = 10;
    public const DEFAULT_DAILY_QUOTA_PREMIUM = 50;
    public const DEFAULT_CLOUD_VIDEO_DAILY_LIMIT_FREE = 1;
    public const DEFAULT_CLOUD_VIDEO_DAILY_LIMIT_PREMIUM = 5;
    public const DEFAULT_CLOUD_VIDEO_MONTHLY_GLOBAL_CAP = 50;
    private const PAID_CLOUD_VIDEO_PROVIDERS = ['fal_kling', 'replicate', 'veo'];
    private const CHOREO_CACHE_VERSION = 'choreo_v21_expressive_local_and_fal_cap';
    private const MEMORY_REEL_CACHE_VERSION = 'memory_reel_v2';

    public const TTS_VOICES = [
        'Kore'   => 'Warm Feminine',
        'Charon' => 'Warm Masculine',
        'Aoede'  => 'Gentle Storyteller',
        'Puck'   => 'Lively & Bright',
    ];

    public const MUSIC_BEDS = [
        'none'               => 'None',
        'warm_piano'         => 'Warm Piano',
        'joyful_celebration' => 'Joyful Celebration',
        'nostalgic_acoustic' => 'Nostalgic Acoustic',
    ];

    /**
     * Supported output video aspect/format presets.
     *
     * @var array<string, array{label: string, width: int, height: int, aspect: string}>
     */
    public const OUTPUT_FORMATS = [
        'portrait' => [
            'label'  => 'Portrait (Feed)',
            'width'  => 512,
            'height' => 576,
            'aspect' => '8:9',
        ],
        'story_9_16' => [
            'label'  => '9:16 WhatsApp Story',
            'width'  => 576,
            'height' => 1024,
            'aspect' => '9:16',
        ],
    ];

    /**
     * Curated Photo-to-Video motion presets with sequential keyframe prompts.
     *
     * @var array<string, array{
     *     label: string,
     *     icon: string,
     *     tagline: string,
     *     video_prompt: string,
     *     frame_prompts: array<int, string>
     * }>
     */
    public const PRESETS = [
        'warm_smile' => [
            'label'        => 'Warm Smile',
            'icon'         => '😊',
            'tagline'      => 'Natural emerging smile, soft eye crinkles & gentle nod',
            'video_prompt' => 'Natural subtle living portrait video: the person gently blinks, breaks into a warm affectionate smile with natural eye crinkles, and gives a subtle loving nod while keeping exact identity and background.',
            'frame_prompts' => [
                'Frame 1 of a living video: the exact person gently begins to smile with softened eyes, slightly lifted mouth corners, and a subtle warm expression.',
                'Frame 2 of a living video: the exact person beams with a full, radiant, natural Duchenne smile, realistic teeth and dimples, and joyful crinkled eyes directed at the viewer.',
                'Frame 3 of a living video: the exact person holds a warm affectionate smile while tilting their head slightly in a gentle loving nod.',
            ],
        ],
        'talk_tribute' => [
            'label'        => 'Speak Tribute',
            'icon'         => '🗣️',
            'tagline'      => 'Natural talking lip-sync shapes & engaged conversational gaze',
            'video_prompt' => 'Natural talking portrait video: the person speaks warmly and clearly with expressive lip and jaw movement, blinking naturally and nodding gently in conversation.',
            'frame_prompts' => [
                'Frame 1 of a speaking portrait (open_vowel A/O/U viseme): the exact person has lips naturally parted and jaw relaxed open mid-syllable as if warmly speaking an open vowel ("ah" or "oh"), engaged bright eyes, steady head pose.',
                'Frame 2 of a speaking portrait (wide_smile_spread E/I/S viseme): the exact person has a warm speaking smile with lips drawn gently outward horizontally showing subtle upper teeth as if speaking "ee" or "see", engaged conversational eyes, steady head pose.',
                'Frame 3 of a speaking portrait (soft open_vowel OO viseme): the exact person has softly rounded parted lips mid-phrase ("oo") with natural engaged eyes and steady head pose.',
            ],
        ],
        'wave_gesture' => [
            'label'        => 'Wave & Gesture',
            'icon'         => '👋',
            'tagline'      => 'Friendly raised hand wave, greeting smile & warm nod',
            'video_prompt' => 'Warm greeting portrait video: the person lights up with recognition, smiles warmly, raises a hand in a sustained friendly side-to-side wave toward the viewer, and nods affectionately.',
            'frame_prompts' => [
                'Frame 1 of a greeting video: the exact person lights up with bright eyes and a beaming smile while clearly raising one open hand near shoulder-to-cheek level angled slightly left in a friendly greeting wave (or warm hand-over-heart greeting if closely cropped).',
                'Frame 2 of a greeting video: the exact person keeps their raised friendly waving hand clearly up near shoulder-to-cheek level and sways their open hand smoothly to the right in mid-wave with a radiant smile and crinkled eyes.',
                'Frame 3 of a greeting video: the exact person holds a warm, proud, lingering affectionate smile with a slight welcoming head nod as their hand settles warmly near chest level.',
            ],
        ],
        'joyful_laugh' => [
            'label'        => 'Joyful Laugh',
            'icon'         => '😂',
            'tagline'      => 'Hearty radiant laugh with lifted cheeks & lively energy',
            'video_prompt' => 'Heartfelt laughing portrait video: the person breaks into a genuine joyful laugh with lifted cheekbones, crinkled bright eyes, and lively natural head movement.',
            'frame_prompts' => [
                'Frame 1 of a laughing portrait: the exact person breaks into an amused bright grin with lifted cheeks and sparkling eyes.',
                'Frame 2 of a laughing portrait: the exact person is mid-joyful laugh with an open beaming mouth, lifted cheekbones, crinkled eyes, and a lively slight head tilt.',
                'Frame 3 of a laughing portrait: the exact person settles into a radiant, glowing after-laugh smile full of warmth.',
            ],
        ],
        'loving_blessing' => [
            'label'        => 'Gentle Nod & Blessing',
            'icon'         => '🙏',
            'tagline'      => 'Tender approving nod & reassuring ancestral warmth',
            'video_prompt' => 'Tender blessing portrait video: the exact person offers a proud, reassuring gentle nod with a serene affectionate smile and calm loving eyes.',
            'frame_prompts' => [
                'Frame 1 of a blessing portrait: the exact person looks forward with tender pride, soft lifted brows, and a calm gentle smile.',
                'Frame 2 of a blessing portrait: the exact person inclines their head downward slightly in a warm approving nod with a reassuring smile.',
                'Frame 3 of a blessing portrait: the exact person lifts their gaze calmly back to the viewer with serene affectionate warmth.',
            ],
        ],
        'group_celebration' => [
            'label'        => 'Group Photo Alive',
            'icon'         => '👨‍👩‍👧‍👦',
            'tagline'      => 'Harmonious warm smiles & glowing eyes for every person together',
            'video_prompt' => 'Harmonious living family group photograph with gentle cinematic push-in: EVERY visible person in both foreground and background MUST visibly animate together — especially any person who starts with a serious, neutral, or closed-mouth expression (never leave one person static while another moves). Keep EVERY person\'s outer head silhouette, hat brim, hair outline, neck, eyewear, and shoulders 100% pixel-locked to the exact same position as the original photo (ZERO leaning, ZERO sideways shift, ZERO head displacement so crossfades never ghost). Animate ONLY warm facial expressions: every person transitions into a clear, genuine warm smile with lifted cheeks, dimples, and softened crinkled eyes, keeping micro-expressions natural with NO heavy head turns and 100% intact background.',
            'frame_prompts' => [
                'Keyframe A (Warm Connection) of a living family group photograph: EVERY single person visible in the group (left to right, foreground and background) MUST visibly animate together — especially anyone starting with a serious, neutral, or closed-mouth expression. Keep every person\'s outer head silhouette, hat brim, hair outline, neck, and shoulders 100% pixel-locked in place (ZERO leaning, ZERO sideways movement, ZERO head displacement). Transition EVERY serious or neutral face into an unmistakable warm smile (lifted cheeks, natural smiling mouth showing warmth, softened crinkled eyes) while anyone already smiling beams even more warmly. Keep natural micro-expressions, NO heavy head turns, and 100% faithful eyewear, attire, and background.',
                'Keyframe B (Beaming Together) of a living family group photograph: EVERY single person visible in the group (including anyone who started with a serious or closed-mouth expression — never leave any person static or frozen) keeps their outer head contour, hat brim, hair outline, and shoulders 100% pixel-locked in place (ZERO leaning or sideways shift). Every subject radiates a clear, joyful genuine smile (lifted cheeks, relaxed smiling lips, soft happy eye crinkles) with natural micro-expressions, NO heavy head turns, and 100% faithful likeness, eyewear, clothing, lighting, and background.',
                'Keyframe C (Harmonious Settling Smile) of a living family group photograph: EVERY single person visible in the group (including previously serious or closed-mouth subjects) keeps their outer head silhouette, hat brim, hair outline, and shoulders 100% pixel-locked in place with zero lateral shift, sustaining a warm genuine smile with lifted cheeks, softened crinkled eyes, and a calm natural blink — NO heavy head turns and 100% faithful likeness, hair, eyewear, clothing, and background.',
            ],
        ],
        'warm_embrace' => [
            'label'        => 'Warm Lean-In',
            'icon'         => '🤗',
            'tagline'      => 'Locked head alignment with glowing, affectionate smiles on every face',
            'video_prompt' => 'Tender living portrait video: keep every subject\'s exact outer head silhouette, hat brim, hair outline, neck, and shoulder position 100% pixel-locked to the original photograph (ZERO leaning, ZERO sideways translation, ZERO head displacement across frames so crossfades never double-head ghost). Animate every person — especially anyone starting serious or closed-mouth — into a clear, unmistakable warm, genuine affectionate smile with lifted cheeks, happy dimples, and softened crinkled eyes while keeping exact likeness, eyewear, clothing, and background 100% faithful.',
            'frame_prompts' => [
                'Frame 1 of a tender living portrait: keep every subject\'s outer head silhouette, hat brim, hair outline, and shoulders 100% pixel-locked to the original photo (ZERO leaning or sideways head shift); every subject (including anyone starting serious or closed-mouth) begins a warm affectionate smile with lifted cheeks and softened happy eyes, keeping likeness, clothing, and background 100% faithful.',
                'Frame 2 of a tender living portrait: keep every subject\'s outer head silhouette, hat brim, hair outline, and shoulders 100% pixel-locked to the original photo (ZERO leaning or sideways shift); every subject beams with an unmistakable, joyful, genuine affectionate smile (lifted cheeks, bright happy mouth, soft eye crinkles) while keeping every face, hair, eyewear, clothing, and background 100% intact.',
                'Frame 3 of a tender living portrait: keep every subject\'s outer head silhouette, hat brim, hair outline, and shoulders 100% pixel-locked to the original photo (ZERO lateral drift); every subject holds a peaceful, warm lingering smile and gentle happy eyes, preserving likeness and background 100% faithfully.',
            ],
        ],
        'celebrate_kiss' => [
            'label'        => 'Send Love / Celebrate',
            'icon'         => '😘',
            'tagline'      => 'Bright joyful expression with celebratory nod or warm kiss-blowing gesture',
            'video_prompt' => 'Joyful celebratory portrait video for birthdays and family milestones: the person lights up with a beaming radiant smile, offers a warm celebratory nod or affectionate kiss-blowing gesture toward the viewer, and beams with proud happiness while keeping exact identity and background.',
            'frame_prompts' => [
                'Frame 1 of a celebratory portrait: the exact person brightens with sparkling joyful eyes and a beaming celebratory smile as they softly raise a hand near cheek level or incline warmly toward the viewer.',
                'Frame 2 of a celebratory portrait: the exact person shares a heartfelt celebratory nod or affectionate kiss-blowing gesture with softly pursed smiling lips or radiant joyful grin, lifted cheeks, and festive warmth, preserving exact identity, eyewear, attire, and background.',
                'Frame 3 of a celebratory portrait: the exact person finishes with a glowing, proud celebratory smile and relaxed warm gaze toward the camera.',
            ],
        ],
        'loving_gaze' => [
            'label'        => 'Loving Gaze',
            'icon'         => '💛',
            'tagline'      => 'Dignified gentle turn toward camera with soft eyes & reassuring proud smile',
            'video_prompt' => 'Dignified, heartfelt living portrait video ideal for grandparents and cherished memorial portraits: the exact person gently turns slightly toward the camera with soft, loving eyes, a calm natural blink, and a serene reassuring proud smile while preserving every facial detail and background.',
            'frame_prompts' => [
                'Frame 1 of a loving portrait: the exact person softly turns slightly toward the camera with calm, tender eyes and the gentle beginning of a dignified, reassuring smile.',
                'Frame 2 of a loving portrait: the exact person looks warmly straight into the camera with soft, loving eyes, lifted brow warmth, and a serene, proud affectionate smile.',
                'Frame 3 of a loving portrait: the exact person holds that dignified, reassuring gaze with a very gentle natural blink and peaceful, loving presence, keeping likeness, clothing, lighting, and background 100% faithful.',
            ],
        ],
        'group_warm_smiles' => [
            'label'        => 'Warm Smiles',
            'icon'         => '😊',
            'tagline'      => 'Staggered warm smiles & soft eyes across every family member',
            'video_prompt' => 'Staggered living group portrait video: EVERY visible person across foreground, children, and outer edges smoothly animates in a natural staggered wave into a genuine warm Duchenne smile with softened crinkled eyes, while keeping headwear, gele, caps, hair outlines, clothing, shoulders, and background 100% pixel-locked.',
            'frame_prompts' => [
                'Keyframe A (Staggered Warm Smiles Wave) of a living group photograph: every subject begins lifting into an authentic warm smile with softened eyes while keeping headwear, hair outlines, shoulders, and background 100% pixel-locked.',
                'Keyframe B (Group Warm Smiles Peak) of a living group photograph: every person radiates a clear warm affectionate smile with gentle crinkled eyes and exact identity/headwear lock.',
                'Keyframe C (Peaceful Lingering Smiles) of a living group photograph: every person holds a serene warm smile with calm eyes and zero silhouette displacement.',
            ],
        ],
        'group_joyful_laugh' => [
            'label'        => 'Joyful Laugh',
            'icon'         => '😂',
            'tagline'      => 'Staggered crinkled-eye shared laughter & bright lifted cheeks',
            'video_prompt' => 'Staggered joyful laughter group portrait video: EVERY visible person shares a bright, warm, crinkled-eye joyful laugh with lifted cheekbones in organic staggered waves, keeping headwear, caps, gele, collars, shoulders, and background 100% pixel-locked with zero ghosting.',
            'frame_prompts' => [
                'Keyframe A (Rising Shared Laughter) of a living group photograph: every subject breaks into a delighted amused grin with lifted cheeks and bright sparkling eyes while headwear and shoulders stay locked.',
                'Keyframe B (Joyful Shared Laugh Peak) of a living group photograph: every subject radiates heartfelt crinkled-eye shared laughter with lifted cheekbones while outer head silhouettes and headwear remain 100% pixel-locked.',
                'Keyframe C (Warm After-Laugh Glow) of a living group photograph: every person settles into a beaming after-laugh smile full of warmth with rock-steady headwear and background.',
            ],
        ],
        'group_loving_gaze' => [
            'label'        => 'Loving Gaze',
            'icon'         => '💛',
            'tagline'      => 'Dignified micro-smiles & gentle reassuring nods for elders & heritage portraits',
            'video_prompt' => 'Dignified heritage group portrait video for elders and cherished family portraits: EVERY visible person offers a calm, proud micro-smile with soft affectionate eyes and a gentle reassuring nod in subtle staggered timing, keeping hats, headwraps, collars, shoulders, and archival texture 100% pixel-locked.',
            'frame_prompts' => [
                'Keyframe A (Serene Heritage Gaze) of a living group photograph: every subject softens their eyes with tender pride and the calm beginning of a dignified micro-smile while headwear and shoulders remain strictly locked.',
                'Keyframe B (Reassuring Micro-Smile & Gentle Nod) of a living group photograph: every person shares a serene reassuring micro-smile and gentle affectionate nod with exact facial likeness and locked headwear.',
                'Keyframe C (Peaceful Ancestral Warmth) of a living group photograph: every person holds a warm, dignified living gaze with a natural calm blink and zero head or clothing drift.',
            ],
        ],
        'group_lean_celebrate' => [
            'label'        => 'Lean In & Celebrate',
            'icon'         => '🥂',
            'tagline'      => 'Subtle 2–4° inward head tilts with bright celebratory smiles, headwear anchored',
            'video_prompt' => 'Celebratory living group portrait video: EVERY visible person gives a subtle 2-4 degree inward head poise with bright celebratory smiles and joyful eyes in organic staggered timing, strictly keeping outer hats, headwraps, hair silhouettes, shoulders, and background anchored in place.',
            'frame_prompts' => [
                'Keyframe A (Celebratory Gathering Glow) of a living group photograph: every person brightens with a festive celebratory smile and a subtle 2-4 degree inward poise while keeping shoulders and headwear strictly anchored.',
                'Keyframe B (Inward Celebration Peak) of a living group photograph: every person beams with a joyful celebratory smile and subtle 2-4 degree inward head tilt, keeping outer headwraps, hats, collars, and shoulders pixel-locked.',
                'Keyframe C (Warm Celebratory Finish) of a living group photograph: every person holds a proud festive smile and warm eyes with steady anchored shoulders and background.',
            ],
        ],
        'vintage_heirloom' => [
            'label'        => 'Vintage Portrait',
            'icon'         => '🕰️',
            'tagline'      => 'Subtle micro-smile & natural blink with nostalgic slow zoom for historic photos',
            'video_prompt' => 'Nostalgic, faithful living historic portrait video for old or scanned family photographs: the exact person shows only a very subtle, dignified micro-smile and one calm natural blink paired with a smooth, unhurried slow zoom, preserving original photographic grain, sepia/monochrome tone, paper texture, attire, and background with zero distortion.',
            'frame_prompts' => [
                'Frame 1 of a historic family portrait with 100% preserved original paper texture, film grain, and colour/sepia/monochrome tone: the exact person softens their eyes slightly with the subtlest hint of a dignified micro-smile while keeping head pose rock-steady.',
                'Frame 2 of a historic family portrait preserving exact original film grain, paper texture, and lighting: the exact person gives a calm, natural gentle blink or softly relaxed eyelids with a serene, understated micro-smile and zero distortion of vintage textures.',
                'Frame 3 of a historic family portrait preserving exact original photographic texture and tone: the exact person holds a quiet, timeless, warm micro-smile and calm living gaze with rock-steady framing.',
            ],
        ],
    ];

    public const GROUP_ACTION_PRESETS = [
        'group_warm_smiles',
        'group_joyful_laugh',
        'group_loving_gaze',
        'group_lean_celebrate',
    ];

    private const IDENTITY_INVARIANT = ' CRITICAL INVARIANTS: Keep the EXACT same person, ethnicity, skin tone, facial structure, age, hairstyle, eyewear, attire, lighting, camera framing, and background. MATCH THE EXACT VISUAL MEDIUM AND ART STYLE OF THE INPUT IMAGE (if photographic, keep photographic realism; if painted, comic, illustrated, 3D render, or cartoon avatar, keep that EXACT same art style, brushwork, linework, and palette). Never add text, borders, or watermarks.';

    private const GROUP_IDENTITY_INVARIANT = ' CRITICAL GROUP INVARIANTS: Preserve EVERY single person in both foreground and background — do NOT crop, merge, swap, warp, or drop any individual. Keep EVERY person\'s outer head silhouette, hat brim, hair outline, neck, torso, and shoulders 100% pixel-locked to the exact coordinates of the original photo (ZERO leaning, ZERO sideways translation, ZERO head displacement across frames so crossfades never double-head ghost). EVERY visible person MUST visibly animate facial expression together — especially anyone starting with a serious, neutral, or closed-mouth expression MUST show a clear warm smile (lifted cheeks, softened eyes, unmistakable affectionate smile) and never leave one person frozen while another moves; deepen existing smiles naturally. Keep micro-expressions natural with fixed framing — NO heavy head turns, NO distorted teeth or eyes, and NO warping of faces, hair, eyewear, clothing, or background. Keep every person\'s exact likeness, ethnicity, skin tone, age, lighting, and art style. Never add text, borders, or watermarks.';

    /**
     * Optional injectable HTTP transport for deterministic testing.
     * Signature: function(string $url, array $headers, string $body, int $timeoutSec): array{code:int, body:string}
     *
     * @var (callable(string, array<int, string>, string, int): array{code: int, body: string})|null
     */
    private $httpTransport;

    private FamilyPortraitSynthesisService $portraitService;

    private string $lastFilterComplex = '';

    /**
     * @param (callable(string, array<int, string>, string, int): array{code: int, body: string})|null $httpTransport
     */
    public function __construct(?callable $httpTransport = null, ?FamilyPortraitSynthesisService $portraitService = null)
    {
        $this->httpTransport = $httpTransport;
        $this->portraitService = $portraitService ?? new FamilyPortraitSynthesisService();
    }

    /**
     * Return preset metadata safe for UI rendering.
     *
     * @return array<int, array{key: string, label: string, icon: string, tagline: string}>
     */
    public static function getPresetsForUi(): array
    {
        $out = [];
        foreach (self::PRESETS as $key => $meta) {
            $out[] = [
                'key'     => $key,
                'label'   => $meta['label'],
                'icon'    => $meta['icon'],
                'tagline' => $meta['tagline'],
            ];
        }
        return $out;
    }

    /**
     * Return group-specific action preset metadata safe for UI rendering.
     *
     * @return array<int, array{key: string, label: string, icon: string, tagline: string}>
     */
    public static function getGroupPresetsForUi(): array
    {
        $out = [];
        foreach (self::GROUP_ACTION_PRESETS as $key) {
            $meta = self::PRESETS[$key];
            $out[] = [
                'key'     => $key,
                'label'   => $meta['label'],
                'icon'    => $meta['icon'],
                'tagline' => $meta['tagline'],
            ];
        }
        return $out;
    }

    public static function isGroupPreset(string $preset): bool
    {
        $clean = strtolower(trim($preset));
        return $clean === 'group_celebration'
            || $clean === 'group_photo'
            || in_array($clean, self::GROUP_ACTION_PRESETS, true);
    }

    public function getLastFilterComplex(): string
    {
        return $this->lastFilterComplex;
    }

    /**
     * Tailored per-face tile Gemini prompt instructions keeping head/shoulders & headwear anchored.
     */
    public static function buildGroupTilePromptTone(string $preset, int $faceIndex = 0, int $totalFaces = 2): string
    {
        $leanDir = ($faceIndex < ($totalFaces * 0.5)) ? 'subtle 2-4 degree inward right tilt' : 'subtle 2-4 degree inward left tilt';
        return match ($preset) {
            'group_warm_smiles'    => 'keep their exact X/Y head centre, headwear/gele/cap, and shoulders 100% anchored while animating (even if starting serious or closed-mouth) into a gentle warm Duchenne smile with lifted cheeks and softened happy eyes',
            'group_joyful_laugh'   => 'keep their exact X/Y head centre, headwear/gele/cap, and shoulders strictly anchored while beaming with a bright crinkled-eye joyful shared laugh and lifted cheekbones',
            'group_loving_gaze'    => 'keep their exact X/Y head centre, headwear/gele/cap, and shoulders locked while offering a dignified, calm micro-smile, soft affectionate eyes, and a subtle reassuring nod ideal for elders and heritage portraits',
            'group_lean_celebrate' => 'keep their outer hats, headwraps, hair silhouette, neck, and shoulders strictly anchored in place while showing a ' . $leanDir . ' within the head centre and a bright celebratory smile with joyful eyes',
            'warm_embrace'         => 'keep their exact X/Y head centre and shoulder position anchored identically (zero lateral shift) while adding only a subtle 2-4 degree head tilt toward the centre with a clear warm affectionate smile, lifted cheeks, and joyful eyes',
            'joyful_laugh'         => 'keep their exact X/Y head centre and shoulders strictly anchored while beaming with a radiant, lifted-cheek joyful smile and warm crinkled eyes',
            'loving_gaze'          => 'keep their exact X/Y head centre and shoulders locked while softening into tender eyes and a reassuring proud warm smile',
            'celebrate_kiss'       => 'keep head/shoulders anchored while brightening with a celebratory happy smile and warm joyful eyes',
            'vintage_heirloom'     => 'keep vintage film grain and tone untouched with locked head/shoulders while adding a clear warm dignified smile and softened joyful eyes',
            default                => 'keep their exact X/Y head centre and shoulders strictly anchored in place (zero sideways drift) while transitioning (even if starting serious, neutral, or closed-mouth) into a clear, warm, genuine smile with lifted cheeks, joyful crinkled eyes, and only a subtle 2-4 degree head tilt',
        };
    }

    /**
     * Headroom-safe zoompan Y anchor biased from the highest detected face ymin minus 18% headwear clearance.
     *
     * @param list<array{x: float, y: float, w: float, h: float}> $faceBoxes
     * @return array{highest_face_y: float, headroom_top: float, anchor_y: float, expr: string}
     */
    public static function computeHeadroomSafeZoompanY(array $faceBoxes, float $maxZoom = 1.05): array
    {
        $highestY = 0.24;
        if ($faceBoxes !== []) {
            $highestY = 1.0;
            foreach ($faceBoxes as $box) {
                if ($box['y'] < $highestY) {
                    $highestY = (float)$box['y'];
                }
            }
            $highestY = max(0.0, min(0.85, $highestY));
        }
        $headroomTop = max(0.0, round($highestY - 0.18, 4));
        $anchorY = max(0.18, min(0.44, round($headroomTop + (0.48 / max(1.01, $maxZoom)) - 0.02, 4)));
        $expr = sprintf('min(ih*%.4f,max(0,ih*%.4f-(ih/zoom/2)))', $headroomTop, $anchorY);

        return [
            'highest_face_y' => round($highestY, 4),
            'headroom_top'   => $headroomTop,
            'anchor_y'       => $anchorY,
            'expr'           => $expr,
        ];
    }

    public static function sanitisePreset(string $preset): string
    {
        $clean = strtolower(trim($preset));
        if ($clean === 'group_photo') {
            return 'group_warm_smiles';
        }
        if ($clean === 'warm_lean_in') {
            return 'warm_embrace';
        }
        if ($clean === 'vintage_portrait') {
            return 'vintage_heirloom';
        }
        return array_key_exists($clean, self::PRESETS) ? $clean : 'warm_smile';
    }

    public static function sanitiseVoice(string $voice): string
    {
        $trimmed = trim($voice);
        return array_key_exists($trimmed, self::TTS_VOICES) ? $trimmed : 'Kore';
    }

    public static function sanitiseMusicBed(string $bed): string
    {
        return LivingMotionMediaPrimitives::sanitiseMusicBed($bed);
    }

    /**
     * Resolve configurable daily Living Motion / Memory Reel render limit by account privilege.
     * Admins are unlimited (null). Returns null when explicitly configured as unlimited (0).
     */
    public static function resolveDailyQuotaLimit(bool $isAdmin = false, bool $isPremium = false): ?int
    {
        return LivingMotionMediaPrimitives::resolveDailyQuotaLimit(
            $isAdmin,
            $isPremium,
            self::DEFAULT_DAILY_QUOTA_STANDARD,
            self::DEFAULT_DAILY_QUOTA_PREMIUM
        );
    }

    /**
     * Enforce and report daily per-user Living Motion / Memory Reel quota from family_living_motion_jobs.
     *
     * @return array{allowed: bool, used: int, limit: ?int, remaining: ?int, reset_at_utc: string}
     */
    public function checkDailyQuota(PDO $pdo, string $userId, bool $isAdmin = false, bool $isPremium = false): array
    {
        $this->ensureSchema($pdo);
        $limit = self::resolveDailyQuotaLimit($isAdmin, $isPremium);
        $dayStart = gmdate('Y-m-d 00:00:00');
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM family_living_motion_jobs
             WHERE user_id = ?
               AND status IN ('completed', 'processing')
               AND motion_preset != 'heritage_restore'
               AND provider != 'deterministic_local'
               AND created_at >= ?"
        );
        $stmt->execute([$userId, $dayStart]);
        $used = max(0, (int)$stmt->fetchColumn());

        return [
            'allowed'      => ($limit === null || $used < $limit),
            'used'         => $used,
            'limit'        => $limit,
            'remaining'    => $limit === null ? null : max(0, $limit - $used),
            'reset_at_utc' => gmdate('Y-m-d\T00:00:00\Z', time() + 86400),
        ];
    }

    /**
     * Enforce hard daily per-user + global monthly spend budget for paid Tier-1 cloud video
     * providers (fal_kling, replicate, veo). In-house & self-hosted GPU sidecar renders are unlimited.
     *
     * @return array{
     *     allowed: bool,
     *     used: int,
     *     limit: ?int,
     *     remaining: ?int,
     *     reset_at_utc: string,
     *     monthly_global_used: int,
     *     monthly_global_limit: ?int,
     *     global_cap_reached: bool
     * }
     */
    public function checkCloudVideoBudget(PDO $pdo, string $userId, bool $isAdmin = false, bool $isPremium = false): array
    {
        $this->ensureSchema($pdo);

        $limit = null;
        if ($isAdmin) {
            $adminEnv = self::readEnv('LIVING_MOTION_CLOUD_VIDEO_DAILY_LIMIT_ADMIN');
            if ($adminEnv !== '' && is_numeric($adminEnv) && (int)$adminEnv > 0) {
                $limit = max(1, min(1000, (int)$adminEnv));
            }
        } elseif ($isPremium) {
            $premEnv = self::readEnv('LIVING_MOTION_CLOUD_VIDEO_DAILY_LIMIT_PREMIUM');
            $limit = ($premEnv !== '' && is_numeric($premEnv))
                ? max(1, min(200, (int)$premEnv))
                : self::DEFAULT_CLOUD_VIDEO_DAILY_LIMIT_PREMIUM;
        } else {
            $freeEnv = self::readEnv('LIVING_MOTION_CLOUD_VIDEO_DAILY_LIMIT_FREE');
            $limit = ($freeEnv !== '' && is_numeric($freeEnv))
                ? max(1, min(50, (int)$freeEnv))
                : self::DEFAULT_CLOUD_VIDEO_DAILY_LIMIT_FREE;
        }

        $capEnv = self::readEnv('LIVING_MOTION_CLOUD_VIDEO_MONTHLY_GLOBAL_CAP');
        $monthlyGlobalLimit = self::DEFAULT_CLOUD_VIDEO_MONTHLY_GLOBAL_CAP;
        if ($capEnv !== '' && is_numeric($capEnv)) {
            $parsed = (int)$capEnv;
            $monthlyGlobalLimit = $parsed <= 0 ? null : min(10000, $parsed);
        }

        $placeholders = implode(', ', array_fill(0, count(self::PAID_CLOUD_VIDEO_PROVIDERS), '?'));
        $dayStart = gmdate('Y-m-d 00:00:00');
        $userSql = sprintf(
            "SELECT COUNT(*) FROM family_living_motion_jobs WHERE user_id = ? AND motion_preset != ? AND status IN ('completed', 'processing') AND created_at >= ? AND provider IN (%s)",
            $placeholders
        );
        $userStmt = $pdo->prepare($userSql);
        $userStmt->execute(array_merge([$userId, HeritagePhotoRestoreService::MOTION_PRESET_KEY, $dayStart], self::PAID_CLOUD_VIDEO_PROVIDERS));
        $used = max(0, (int)$userStmt->fetchColumn());

        $monthStart = gmdate('Y-m-01 00:00:00');
        $globalSql = sprintf(
            "SELECT COUNT(*) FROM family_living_motion_jobs WHERE motion_preset != ? AND status IN ('completed', 'processing') AND created_at >= ? AND provider IN (%s)",
            $placeholders
        );
        $globalStmt = $pdo->prepare($globalSql);
        $globalStmt->execute(array_merge([HeritagePhotoRestoreService::MOTION_PRESET_KEY, $monthStart], self::PAID_CLOUD_VIDEO_PROVIDERS));
        $monthlyGlobalUsed = max(0, (int)$globalStmt->fetchColumn());

        $globalCapReached = ($monthlyGlobalLimit !== null && $monthlyGlobalUsed >= $monthlyGlobalLimit);
        $userAllowed = ($limit === null || $used < $limit);

        return [
            'allowed'              => $userAllowed && !$globalCapReached,
            'used'                 => $used,
            'limit'                => $limit,
            'remaining'            => $limit === null ? null : max(0, $limit - $used),
            'reset_at_utc'         => gmdate('Y-m-d\T00:00:00\Z', time() + 86400),
            'monthly_global_used'  => $monthlyGlobalUsed,
            'monthly_global_limit' => $monthlyGlobalLimit,
            'global_cap_reached'   => $globalCapReached,
        ];
    }

    private function updateJobProgress(PDO $pdo, string $jobId, int $percent, string $label): void
    {
        $clampedPct = max(0, min(100, $percent));
        $cleanLabel = mb_substr(trim($label), 0, 140);
        try {
            $stmt = $pdo->prepare(
                'UPDATE family_living_motion_jobs SET progress_percent = ?, progress_label = ? WHERE job_id = ?'
            );
            $stmt->execute([$clampedPct, $cleanLabel, $jobId]);
        } catch (Throwable) {
            // Best-effort progress update
        }
    }

    public static function sanitiseOutputFormat(string $format): string
    {
        $clean = strtolower(trim($format));
        if ($clean === '9:16' || $clean === 'whatsapp_story' || $clean === 'story') {
            return 'story_9_16';
        }
        return array_key_exists($clean, self::OUTPUT_FORMATS) ? $clean : 'portrait';
    }

    /**
     * Resolve Tier-2 FFmpeg motion mode: defaults to Namecheap-safe lightweight xfade + zoompan;
     * honours explicit optical_flow override when requested without re-introducing minterpolate ghosting by default.
     */
    public static function resolveFfmpegMode(?string $override = null): string
    {
        return LivingMotionMediaPrimitives::resolveFfmpegMode($override);
    }

    /**
     * Cap FFmpeg thread count to avoid LVE CPU/RAM throttling on shared hosting.
     */
    public static function resolveFfmpegThreads(): int
    {
        return LivingMotionMediaPrimitives::resolveFfmpegThreads();
    }

    /**
     * Validate a server-configured self-hosted GPU sidecar base URL (blocks metadata IPs,
     * IPv4-mapped IPv6, numeric/hex/octal IP obfuscation, wildcard 0.0.0.0/::, & plaintext public URLs).
     */
    public static function isValidSidecarBaseUrl(string $url): bool
    {
        $clean = trim($url);
        if ($clean === '' || strlen($clean) > 512 || preg_match('/[\r\n\0\s]/', $clean) === 1) {
            return false;
        }
        $parts = parse_url($clean);
        if (!is_array($parts)) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = rtrim(strtolower(trim((string)($parts['host'] ?? ''), '[]')), '.');
        if ($host === '' || !in_array($scheme, ['https', 'http'], true)) {
            return false;
        }
        if (isset($parts['port']) && (int)$parts['port'] < 1) {
            return false;
        }

        // Reject decimal / hex / octal single-number IP obfuscation (e.g. 2852039166, 0xa9fea9fe, 0251.0376.0251.0376)
        if (
            preg_match('/^\d+$/', $host) === 1
            || preg_match('/^0x[0-9a-f]+$/i', $host) === 1
            || preg_match('/^(?:0[0-7]+|0x[0-9a-f]+|\d+)(?:\.(?:0[0-7]+|0x[0-9a-f]+|\d+)){1,3}$/i', $host) === 1
                && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false
        ) {
            return false;
        }

        // Always block cloud metadata hostnames & link-local / unspecified addresses (IPv4, IPv6 & IPv4-mapped IPv6)
        if (
            $host === 'metadata.google.internal'
            || $host === 'metadata'
            || $host === '0.0.0.0'
            || $host === '::'
            || str_starts_with($host, '169.254.')
            || str_starts_with($host, 'fe80:')
            || str_starts_with($host, 'fd00:ec2:')
        ) {
            return false;
        }

        // Inspect packed binary IP to catch IPv4-mapped IPv6 (::ffff:169.254.169.254, ::ffff:a9fe:a9fe, ::ffff:0.0.0.0)
        $packed = @inet_pton($host);
        if (is_string($packed)) {
            $effectiveIpv4 = null;
            if (strlen($packed) === 4) {
                $effectiveIpv4 = inet_ntop($packed) ?: null;
            } elseif (strlen($packed) === 16) {
                if ($packed === str_repeat("\x00", 16)) {
                    return false; // :: unspecified
                }
                // Check fe80::/10 link-local or fd00:ec2::/32 AWS IMDSv2 IPv6
                $b0 = ord($packed[0]);
                $b1 = ord($packed[1]);
                if ($b0 === 0xFE && ($b1 & 0xC0) === 0x80) {
                    return false;
                }
                if (substr($packed, 0, 4) === "\xFD\x00\x0E\xC2") {
                    return false;
                }
                // Unwrap ::ffff:0:0/96 IPv4-mapped IPv6
                if (substr($packed, 0, 12) === str_repeat("\x00", 10) . "\xFF\xFF") {
                    $effectiveIpv4 = inet_ntop(substr($packed, 12, 4)) ?: null;
                }
            }
            if ($effectiveIpv4 !== null) {
                if (str_starts_with($effectiveIpv4, '169.254.') || str_starts_with($effectiveIpv4, '0.')) {
                    return false;
                }
                if ($scheme === 'http') {
                    return self::isLoopbackOrPrivateHost($effectiveIpv4);
                }
            }
        }

        if ($scheme === 'https') {
            // Allow public HTTPS or explicitly configured private-network HTTPS (excluding metadata/unspecified above)
            return true;
        }

        // Plain HTTP is allowed ONLY for explicit local loopback or RFC1918 private LAN self-hosted GPU nodes
        return self::isLoopbackOrPrivateHost($host);
    }

    private static function isLoopbackOrPrivateHost(string $host): bool
    {
        if ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1') {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            if (str_starts_with($host, '127.') || str_starts_with($host, '10.') || str_starts_with($host, '192.168.')) {
                return true;
            }
            if (preg_match('/^172\.(1[6-9]|2\d|3[0-1])\./', $host) === 1) {
                return true;
            }
            return false;
        }
        if (str_ends_with($host, '.internal') || str_ends_with($host, '.local') || str_ends_with($host, '.lan')) {
            return $host !== 'metadata.google.internal';
        }
        return false;
    }

    private static bool $schemaEnsured = false;

    /**
     * Validate an heirloom image URL or base64 data URI (prevents tracking pixels & SVG XSS).
     */
    public static function isAllowedImageUrl(string $url): bool
    {
        $clean = trim($url);
        if ($clean === '' || strlen($clean) > 6_000_000) {
            return false;
        }
        if (preg_match('/^data:image\/(png|jpeg|jpg|webp|heic|heif);base64,[A-Za-z0-9+\/=\r\n]+$/i', $clean) === 1) {
            return true;
        }
        $canonical = preg_replace('#/+#', '/', rawurldecode((string)(strtok($clean, '?') ?: $clean))) ?? '';
        if ($canonical === '' || str_contains($canonical, '..') || str_contains($canonical, '/./') || str_ends_with($canonical, '/.')) {
            return false;
        }
        // Explicitly allow local heirloom frames, Track 2 restored portraits (lm_*_restored.png/.jpg), and family post images
        if (preg_match('#^/public/uploads/heirloom-videos/lm_[a-zA-Z0-9_\-]+_restored\.(?:png|jpe?g)$#i', $canonical) === 1) {
            return true;
        }
        if (preg_match('#^/(?:public/uploads/heirloom-videos|resources/images)/[a-zA-Z0-9_\-/ ]+\.(?:jpg|jpeg|png|webp|heic|heif)$#i', $canonical) === 1) {
            return true;
        }
        if (preg_match('#^https://#i', $clean) === 1) {
            return self::isSafeExternalMediaUrl($clean, self::getAllowlistedAppHosts());
        }
        return false;
    }

    /**
     * Validate a video URL before storing in DB or publishing to the Family Feed.
     */
    public static function isAllowedVideoUrl(string $url): bool
    {
        $clean = trim($url);
        if ($clean === '' || strlen($clean) > 2048 || str_contains($clean, '..')) {
            return false;
        }
        if (preg_match('#^/public/uploads/heirloom-videos/[a-zA-Z0-9_\-]+\.(mp4|webm)$#i', $clean) === 1) {
            return true;
        }
        if (preg_match('#^/public/uploads/living-avatars/[a-zA-Z0-9_\-]+\.(mp4|webm)$#i', $clean) === 1) {
            return true;
        }
        if (preg_match('#^/resources/videos/posts/[a-zA-Z0-9_\-]+\.(mp4|webm)$#i', $clean) === 1) {
            return true;
        }
        if (preg_match('#^https://#i', $clean) === 1) {
            return self::isSafeExternalMediaUrl($clean, self::getAllowlistedAppHosts());
        }
        return false;
    }

    /**
     * Validate that an external HTTPS URL resolves only to public IPs and optional allowed domain suffixes.
     *
     * @param array<int, string> $allowedDomains
     */
    public static function isSafeExternalMediaUrl(string $httpsUrl, array $allowedDomains = []): bool
    {
        if (preg_match('#^https://#i', $httpsUrl) !== 1) {
            return false;
        }
        $host = strtolower((string)(parse_url($httpsUrl, PHP_URL_HOST) ?? ''));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        if (!empty($allowedDomains)) {
            $matched = false;
            foreach ($allowedDomains as $domain) {
                $d = strtolower(trim($domain));
                if ($d !== '' && ($host === $d || str_ends_with($host, '.' . $d))) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                return false;
            }
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        $ips = @gethostbynamel($host);
        if (!is_array($ips) || empty($ips)) {
            return false;
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }
        return true;
    }

    /**
     * @return array<int, string>
     */
    private static function getAllowlistedAppHosts(): array
    {
        $allowedHosts = [];
        foreach (['R2_PUBLIC_DOMAIN', 'APP_URL', 'APP_URL2'] as $envKey) {
            $val = self::readEnv($envKey);
            if ($val !== '') {
                $parsed = parse_url(str_contains($val, '://') ? $val : 'https://' . $val, PHP_URL_HOST);
                if (is_string($parsed) && $parsed !== '') {
                    $allowedHosts[] = strtolower($parsed);
                }
            }
        }
        $r2Acc = self::readEnv('R2_ACCOUNT_ID');
        if ($r2Acc !== '') {
            $allowedHosts[] = strtolower($r2Acc . '.r2.cloudflarestorage.com');
        }
        return $allowedHosts;
    }

    /**
     * Ensure additive schema for jobs and heirloom video playback (memoised per process).
     */
    public function ensureSchema(PDO $pdo): void
    {
        if (self::$schemaEnsured) {
            return;
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS `family_living_motion_jobs` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `job_id` VARCHAR(64) NOT NULL,
            `user_id` VARCHAR(64) NOT NULL,
            `fam_code` VARCHAR(64) NOT NULL,
            `cache_key` VARCHAR(64) NOT NULL,
            `provider` VARCHAR(64) NOT NULL,
            `motion_preset` VARCHAR(40) NOT NULL,
            `status` VARCHAR(24) NOT NULL DEFAULT 'processing',
            `external_job_id` VARCHAR(191) NULL,
            `progress_percent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `progress_label` VARCHAR(140) NULL,
            `video_url` TEXT NULL,
            `poster_url` TEXT NULL,
            `audio_url` TEXT NULL,
            `keyframes_json` LONGTEXT NULL,
            `meta_json` LONGTEXT NULL,
            `error_message` TEXT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_job_id` (`job_id`),
            INDEX `idx_fam_user` (`fam_code`, `user_id`),
            INDEX `idx_fam_cache` (`fam_code`, `cache_key`),
            INDEX `idx_user_created` (`user_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `family_living_heirlooms` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` VARCHAR(64) NOT NULL,
            `fam_code` VARCHAR(64) NOT NULL,
            `ancestor_name` VARCHAR(255) NOT NULL,
            `era_year` VARCHAR(50) NULL,
            `image_url` TEXT NOT NULL,
            `story_note` TEXT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_fam` (`fam_code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        $chk = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $chk->execute(['family_living_heirlooms', 'video_url']);
        if ((int)$chk->fetchColumn() === 0) {
            $pdo->exec('ALTER TABLE `family_living_heirlooms` ADD COLUMN `video_url` TEXT NULL');
        }
        $chk->execute(['family_living_heirlooms', 'motion_preset']);
        if ((int)$chk->fetchColumn() === 0) {
            $pdo->exec('ALTER TABLE `family_living_heirlooms` ADD COLUMN `motion_preset` VARCHAR(40) NULL');
        }
        $chk->execute(['family_living_motion_jobs', 'progress_percent']);
        if ((int)$chk->fetchColumn() === 0) {
            $pdo->exec('ALTER TABLE `family_living_motion_jobs` ADD COLUMN `progress_percent` TINYINT UNSIGNED NOT NULL DEFAULT 0');
        }
        $chk->execute(['family_living_motion_jobs', 'progress_label']);
        if ((int)$chk->fetchColumn() === 0) {
            $pdo->exec('ALTER TABLE `family_living_motion_jobs` ADD COLUMN `progress_label` VARCHAR(140) NULL');
        }

        self::$schemaEnsured = true;
    }

    private static function isCloudVideoEnabled(string $envFlag): bool
    {
        return in_array(strtolower(trim(self::readEnv($envFlag))), ['1', 'true', 'yes'], true);
    }

    /**
     * Detect active Tier 1 / Tier 2 Photo-to-Video provider and host FFmpeg availability.
     *
     * @return array{
     *     provider: string,
     *     label: string,
     *     tier: int,
     *     ffmpeg_available: bool,
     *     sidecar_configured: bool
     * }
     */
    public function detectActiveProvider(): array
    {
        $ffmpegAvailable = self::resolveFfmpegBinary() !== null;
        $sidecarUrl = self::readEnv('ATG_VIDEO_SIDECAR_URL');
        $sidecarValid = $sidecarUrl !== '' && self::isValidSidecarBaseUrl($sidecarUrl);

        if ($sidecarValid) {
            return [
                'provider'           => 'sidecar',
                'label'              => 'ATG Sovereign GPU Sidecar',
                'tier'               => 1,
                'ffmpeg_available'   => $ffmpegAvailable,
                'sidecar_configured' => true,
            ];
        }
        if (self::readEnv('FAL_KEY') !== '' && self::isCloudVideoEnabled('LIVING_MOTION_USE_FAL_VIDEO')) {
            return [
                'provider'           => 'fal_kling',
                'label'              => 'Neural Diffusion Video (Fal Kling / OmniHuman)',
                'tier'               => 1,
                'ffmpeg_available'   => $ffmpegAvailable,
                'sidecar_configured' => false,
            ];
        }
        if (self::readEnv('VEO_API_KEY') !== '') {
            return [
                'provider'           => 'veo',
                'label'              => 'Google Veo Photo-to-Video',
                'tier'               => 1,
                'ffmpeg_available'   => $ffmpegAvailable,
                'sidecar_configured' => false,
            ];
        }
        if (self::readEnv('REPLICATE_API_TOKEN') !== '' && self::isCloudVideoEnabled('LIVING_MOTION_USE_REPLICATE_VIDEO')) {
            return [
                'provider'           => 'replicate',
                'label'              => 'Neural Diffusion Video (Replicate)',
                'tier'               => 1,
                'ffmpeg_available'   => $ffmpegAvailable,
                'sidecar_configured' => false,
            ];
        }

        return [
            'provider'           => 'gemini_neural_motion',
            'label'              => $ffmpegAvailable
                ? 'ATG Neural Keyframes + Optical-Flow MP4'
                : 'ATG Neural Keyframes + WebGL2 Delaunay Morph',
            'tier'               => 2,
            'ffmpeg_available'   => $ffmpegAvailable,
            'sidecar_configured' => false,
        ];
    }

    /**
     * Probe self-hosted GPU sidecar health without exposing internal URLs or tokens to clients.
     *
     * @return array{
     *     configured: bool,
     *     online: bool,
     *     provider: string,
     *     label: string,
     *     gpu: string,
     *     backend: string,
     *     supports: list<string>
     * }
     */
    public function checkSidecarHealth(): array
    {
        $caps = $this->detectActiveProvider();
        $sidecarUrl = self::readEnv('ATG_VIDEO_SIDECAR_URL');
        if ($sidecarUrl === '' || !self::isValidSidecarBaseUrl($sidecarUrl)) {
            return [
                'configured' => false,
                'online'     => false,
                'provider'   => $caps['provider'],
                'label'      => $caps['label'],
                'gpu'        => 'none',
                'backend'    => $caps['provider'],
                'supports'   => ['portrait', 'story_9_16', 'group_photo'],
            ];
        }

        $headers = $this->buildSidecarAuthHeaders('');
        $res = $this->httpGet(rtrim($sidecarUrl, '/') . '/health', $headers, 3);
        $decoded = json_decode($res['body'], true);
        $online = $res['code'] >= 200 && $res['code'] < 300 && is_array($decoded) && (($decoded['status'] ?? '') === 'ok');

        return [
            'configured' => true,
            'online'     => $online,
            'provider'   => $online ? 'sidecar' : 'gemini_neural_motion',
            'label'      => $online
                ? ('ATG Sovereign GPU Sidecar (' . (string)($decoded['backend'] ?? 'ready') . ')')
                : 'ATG Sovereign GPU Sidecar (Offline — Tier 2 Fallback Active)',
            'gpu'        => $online ? (string)($decoded['gpu'] ?? 'cpu/gpu') : 'offline',
            'backend'    => $online ? (string)($decoded['backend'] ?? 'sidecar') : 'offline',
            'supports'   => ($online && isset($decoded['supports']) && is_array($decoded['supports']))
                ? array_values(array_map('strval', $decoded['supports']))
                : ['portrait', 'story_9_16', 'group_photo'],
        ];
    }

    /**
     * Wrap raw 24kHz 16-bit mono PCM audio bytes (from Gemini TTS) into a valid RIFF/WAVE header.
     */
    public static function pcmToWav(string $pcmBytes, int $sampleRate = 24000, int $channels = 1, int $bitsPerSample = 16): string
    {
        return LivingMotionMediaPrimitives::pcmToWav($pcmBytes, $sampleRate, $channels, $bitsPerSample);
    }

    /**
     * Generate natural human voiceover via Gemini Native TTS (never robotic browser speechSynthesis).
     */
    public function synthesiseGeminiTts(string $text, string $voiceName = 'Kore'): ?string
    {
        $cleanText = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');
        if ($cleanText === '') {
            return null;
        }
        $cleanText = mb_substr($cleanText, 0, 500);
        $voice = self::sanitiseVoice($voiceName);

        $apiKey = self::resolveGeminiKey();
        if ($apiKey === '') {
            return null;
        }

        $payload = json_encode([
            'contents' => [
                [
                    'role'  => 'user',
                    'parts' => [
                        ['text' => 'Speak this family tribute warmly, clearly, and naturally in British English: ' . $cleanText],
                    ],
                ],
            ],
            'generationConfig' => [
                'responseModalities' => ['AUDIO'],
                'speechConfig'       => [
                    'voiceConfig' => [
                        'prebuiltVoiceConfig' => [
                            'voiceName' => $voice,
                        ],
                    ],
                ],
            ],
        ], JSON_UNESCAPED_SLASHES);

        if (!is_string($payload)) {
            return null;
        }

        foreach (['gemini-2.5-flash-preview-tts', 'gemini-3.1-flash-tts-preview'] as $model) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent';
            $res = $this->httpPostJson($url, ['x-goog-api-key: ' . $apiKey], $payload, 25);
            if ($res['code'] < 200 || $res['code'] >= 300 || $res['body'] === '') {
                continue;
            }
            $decoded = json_decode($res['body'], true);
            $parts = $decoded['candidates'][0]['content']['parts'] ?? null;
            if (!is_array($parts)) {
                continue;
            }
            foreach ($parts as $part) {
                if (!is_array($part)) {
                    continue;
                }
                $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
                $b64 = is_array($inline) ? ($inline['data'] ?? null) : null;
                if (!is_string($b64) || $b64 === '') {
                    continue;
                }
                $rawAudio = base64_decode($b64, true);
                if (!is_string($rawAudio) || $rawAudio === '') {
                    continue;
                }
                $mime = strtolower((string)($inline['mimeType'] ?? $inline['mime_type'] ?? 'audio/L16;rate=24000'));
                if (str_contains($mime, 'wav')) {
                    return $rawAudio;
                }
                $rate = 24000;
                if (preg_match('/rate=(\d+)/i', $mime, $rm)) {
                    $rate = max(8000, min(48000, (int)$rm[1]));
                }
                return self::pcmToWav($rawAudio, $rate, 1, 16);
            }
        }

        return null;
    }

    /**
     * Generate N sequential expression/gesture keyframes in parallel using curl_multi.
     *
     * @param array<int, string> $prompts
     * @return array<int, string|null> Indexed list of normalised JPEG bytes (or null if a slot failed)
     */
    public function generateKeyframesParallel(
        string $sourceJpeg,
        array $prompts,
        bool $groupPhoto = false,
        int $targetW = FamilyPortraitSynthesisService::TARGET_WIDTH,
        int $targetH = FamilyPortraitSynthesisService::TARGET_HEIGHT
    ): array {
        $apiKey = self::resolveGeminiKey();
        if ($apiKey === '' || empty($prompts)) {
            return array_fill(0, count($prompts), null);
        }

        $invariant = $groupPhoto ? self::GROUP_IDENTITY_INVARIANT : self::IDENTITY_INVARIANT;
        $b64Source = base64_encode($sourceJpeg);
        $makePayload = static function (string $prompt) use ($b64Source, $invariant): string {
            return (string)json_encode([
                'contents' => [
                    [
                        'role'  => 'user',
                        'parts' => [
                            ['text' => $prompt . $invariant],
                            [
                                'inlineData' => [
                                    'mimeType' => 'image/jpeg',
                                    'data'     => $b64Source,
                                ],
                            ],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'responseModalities' => ['IMAGE'],
                ],
            ], JSON_UNESCAPED_SLASHES);
        };

        $results = array_fill(0, count($prompts), null);
        $primaryModel = 'gemini-2.5-flash-image';
        $fallbackModel = 'gemini-3.1-flash-image';

        // Injectable transport path for deterministic unit tests
        $transport = $this->httpTransport;
        if (is_callable($transport)) {
            foreach ($prompts as $idx => $prompt) {
                $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $primaryModel . ':generateContent';
                $resp = $transport($url, ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey], $makePayload($prompt), 20);
                $results[$idx] = $this->extractNormalisedImageFromGeminiBody($resp['code'], $resp['body'], $targetW, $targetH);
            }
            return $results;
        }

        $mh = curl_multi_init();
        $handles = [];
        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $primaryModel . ':generateContent';

        foreach ($prompts as $idx => $prompt) {
            $ch = curl_init($endpoint);
            if ($ch === false) {
                continue;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $apiKey,
                ],
                CURLOPT_POSTFIELDS     => $makePayload($prompt),
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = $ch;
        }

        do {
            $status = curl_multi_exec($mh, $active);
            if ($active > 0) {
                curl_multi_select($mh, 0.25);
            }
        } while ($active > 0 && $status === CURLM_OK);

        $failedIndices = [];
        $successCount = 0;
        foreach ($handles as $idx => $ch) {
            $body = (string)(curl_multi_getcontent($ch) ?: '');
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            $imgBytes = $this->extractNormalisedImageFromGeminiBody($code, $body, $targetW, $targetH);
            if ($imgBytes !== null) {
                $results[$idx] = $imgBytes;
                $successCount++;
            } else {
                $failedIndices[] = $idx;
            }
        }
        curl_multi_close($mh);

        // Retry failed slots only if fewer than 2 neural keyframes succeeded (keeps total latency well under HTTP gateway limits)
        if ($successCount < 2 && !empty($failedIndices)) {
            $fallbackEndpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $fallbackModel . ':generateContent';
            foreach ($failedIndices as $idx) {
                $resp = $this->httpPostJson($fallbackEndpoint, ['x-goog-api-key: ' . $apiKey], $makePayload($prompts[$idx]), 12);
                $imgBytes = $this->extractNormalisedImageFromGeminiBody($resp['code'], $resp['body'], $targetW, $targetH);
                if ($imgBytes !== null) {
                    $results[$idx] = $imgBytes;
                }
            }
        }

        return $results;
    }

    /**
     * Generate N individual cropped face/head keyframes in parallel using curl_multi.
     *
     * @param list<array{jpeg: string, prompt: string, invariant: string}> $jobs
     * @return array<int, string|null> Indexed list of normalised JPEG bytes (or null if a slot failed)
     */
    private function generateKeyframesForCropsParallel(array $jobs, int $targetW, int $targetH): array
    {
        $apiKey = self::resolveGeminiKey();
        if ($apiKey === '' || empty($jobs)) {
            return array_fill(0, count($jobs), null);
        }

        $makePayload = static function (array $job): string {
            return (string)json_encode([
                'contents' => [
                    [
                        'role'  => 'user',
                        'parts' => [
                            ['text' => $job['prompt'] . $job['invariant']],
                            [
                                'inlineData' => [
                                    'mimeType' => 'image/jpeg',
                                    'data'     => base64_encode($job['jpeg']),
                                ],
                            ],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'responseModalities' => ['IMAGE'],
                ],
            ], JSON_UNESCAPED_SLASHES);
        };

        $results = array_fill(0, count($jobs), null);
        $primaryModel = 'gemini-2.5-flash-image';

        $transport = $this->httpTransport;
        if (is_callable($transport)) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $primaryModel . ':generateContent';
            foreach ($jobs as $idx => $job) {
                $resp = $transport($url, ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey], $makePayload($job), 20);
                $results[$idx] = $this->extractNormalisedImageFromGeminiBody($resp['code'], $resp['body'], $targetW, $targetH);
            }
            return $results;
        }

        $mh = curl_multi_init();
        $handles = [];
        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $primaryModel . ':generateContent';

        foreach ($jobs as $idx => $job) {
            $ch = curl_init($endpoint);
            if ($ch === false) {
                continue;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $apiKey,
                ],
                CURLOPT_POSTFIELDS     => $makePayload($job),
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = $ch;
        }

        do {
            $status = curl_multi_exec($mh, $active);
            if ($active > 0) {
                curl_multi_select($mh, 0.25);
            }
        } while ($active > 0 && $status === CURLM_OK);

        foreach ($handles as $idx => $ch) {
            $body = (string)(curl_multi_getcontent($ch) ?: '');
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            $results[$idx] = $this->extractNormalisedImageFromGeminiBody($code, $body, $targetW, $targetH);
        }
        curl_multi_close($mh);

        return $results;
    }

    /**
     * Detect 2 to $maxFaces human face bounding boxes server-side via Gemini Vision JSON (non-image model).
     *
     * @return list<array{x: float, y: float, w: float, h: float}>
     */
    public function detectGroupFaceBoxesViaGemini(
        string $baseJpeg,
        int $maxFaces = GroupFaceTileCompositor::MAX_GROUP_TILE_FACES
    ): array {
        $apiKey = self::resolveGeminiKey();
        if ($apiKey === '' || $baseJpeg === '') {
            return [];
        }

        $cap = max(2, min(GroupFaceTileCompositor::MAX_FACE_TILES, $maxFaces));
        $prompt = sprintf(
            'Detect every clearly visible human face in this family photograph (up to %d faces). '
            . 'Return ONLY strict JSON with no markdown fences in the exact schema: '
            . '{"faces":[{"x":0.12,"y":0.18,"w":0.18,"h":0.24}]} '
            . 'where x,y is the top-left corner and w,h are width and height normalised to 0.0..1.0 covering forehead to chin and cheek to cheek.',
            $cap
        );
        $payload = json_encode([
            'contents' => [[
                'role'  => 'user',
                'parts' => [
                    ['text' => $prompt],
                    [
                        'inlineData' => [
                            'mimeType' => 'image/jpeg',
                            'data'     => base64_encode($baseJpeg),
                        ],
                    ],
                ],
            ]],
            'generationConfig' => [
                'temperature'      => 0.1,
                'responseMimeType' => 'application/json',
            ],
        ], JSON_UNESCAPED_SLASHES);

        if (!is_string($payload)) {
            return [];
        }

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent';
        $resp = $this->httpPostJson($url, ['x-goog-api-key: ' . $apiKey], $payload, 10);
        if ($resp['code'] < 200 || $resp['code'] >= 300 || $resp['body'] === '') {
            return [];
        }

        $decoded = json_decode($resp['body'], true);
        if (!is_array($decoded)) {
            return [];
        }

        $textOut = '';
        $parts = $decoded['candidates'][0]['content']['parts'] ?? [];
        if (is_array($parts)) {
            foreach ($parts as $part) {
                if (is_array($part) && is_string($part['text'] ?? null)) {
                    $textOut .= $part['text'];
                }
            }
        }
        $textOut = trim($textOut);
        if ($textOut === '') {
            return [];
        }
        $textOut = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $textOut) ?? $textOut;
        $json = json_decode(trim($textOut), true);
        if (!is_array($json)) {
            return [];
        }

        $rawList = isset($json['faces']) && is_array($json['faces']) ? $json['faces'] : $json;

        $normalised = [];
        foreach ($rawList as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (isset($item['x'], $item['y'], $item['w'], $item['h'])) {
                $normalised[] = $item;
            } elseif (isset($item['box_2d']) && is_array($item['box_2d']) && count($item['box_2d']) === 4) {
                // Gemini native [ymin, xmin, ymax, xmax] in 0..1000 coordinates
                $ymin = ((float)$item['box_2d'][0]) / 1000.0;
                $xmin = ((float)$item['box_2d'][1]) / 1000.0;
                $ymax = ((float)$item['box_2d'][2]) / 1000.0;
                $xmax = ((float)$item['box_2d'][3]) / 1000.0;
                $normalised[] = [
                    'x' => $xmin,
                    'y' => $ymin,
                    'w' => max(0.0, $xmax - $xmin),
                    'h' => max(0.0, $ymax - $ymin),
                ];
            }
        }

        $sanitised = GroupFaceTileCompositor::sanitiseFaceBoxes($normalised);
        return array_slice($sanitised, 0, $cap);
    }

    /**
     * Resolve 2 to 5 group face boxes using client MediaPipe detections first,
     * then server-side Gemini multi-face detection, then deterministic spatial skin/contrast detection.
     *
     * @param list<array{x: float, y: float, w: float, h: float}> $clientFaceBoxes
     * @return list<array{x: float, y: float, w: float, h: float}>
     */
    public function resolveGroupFaceBoxes(
        string $baseJpeg,
        array $clientFaceBoxes = [],
        bool $allowGemini = true
    ): array {
        $sanitisedClient = GroupFaceTileCompositor::sanitiseFaceBoxes($clientFaceBoxes);
        if (count($sanitisedClient) >= 2) {
            return array_slice($sanitisedClient, 0, GroupFaceTileCompositor::MAX_GROUP_TILE_FACES);
        }

        if ($allowGemini && self::resolveGeminiKey() !== '') {
            $geminiBoxes = $this->detectGroupFaceBoxesViaGemini($baseJpeg, GroupFaceTileCompositor::MAX_GROUP_TILE_FACES);
            if (count($geminiBoxes) >= 2) {
                return $geminiBoxes;
            }
        }

        $detBoxes = GroupFaceTileCompositor::detectFaceRegionsDeterministic($baseJpeg, GroupFaceTileCompositor::MAX_GROUP_TILE_FACES);
        if (count($detBoxes) >= 2) {
            return $detBoxes;
        }

        return $sanitisedClient;
    }

    /**
     * Per-Face Crop-and-Composite ("Face Tile") pipeline for multi-person group photos & close-up couples:
     * crops each face (2 to 5 faces) into a padded head-and-upper-shoulders square tile, animates every face
     * concurrently via curl_multi (with deterministic warm-smile fallback & anti-freeze parity guard),
     * re-locks head anchors, and feather-blends staggered "Wave of Smiles" frames onto the untouched original
     * backdrop using Voronoi half-plane clipping + 20-28px elliptical Gaussian masks.
     *
     * @param list<array{x: float, y: float, w: float, h: float}> $faceBoxes
     * @return array{
     *     frames: list<string>,
     *     face_tiles_used: int,
     *     face_boxes_used: list<array{x: float, y: float, w: float, h: float}>,
     *     stagger_offsets_sec: list<float>
     * }
     */
    public function generateGroupFaceTileKeyframes(
        string $basePortraitJpeg,
        array $faceBoxes,
        string $preset,
        string $customPrompt,
        int $sourceW,
        int $sourceH,
        bool $forceLocal = false
    ): array {
        $cappedBoxes = array_slice(
            GroupFaceTileCompositor::sanitiseFaceBoxes($faceBoxes),
            0,
            GroupFaceTileCompositor::MAX_GROUP_TILE_FACES
        );

        if (!GroupFaceTileCompositor::canCompositeGroupFaceTiles($cappedBoxes, $sourceW, $sourceH)) {
            return [
                'frames'              => [],
                'face_tiles_used'     => 0,
                'face_boxes_used'     => [],
                'stagger_offsets_sec' => [],
            ];
        }

        /** @var list<array{rect: array{x: int, y: int, w: int, h: int}, crop: string, face_box: array{x: float, y: float, w: float, h: float}, tile_face_box: array{x: float, y: float, w: float, h: float}}> $validCrops */
        $validCrops = [];
        foreach ($cappedBoxes as $box) {
            $rect = GroupFaceTileCompositor::computePaddedCropRect($box, $sourceW, $sourceH);
            $cropJpeg = GroupFaceTileCompositor::extractFaceCropJpeg($basePortraitJpeg, $rect, GroupFaceTileCompositor::TILE_SIZE);
            if ($cropJpeg !== null && $cropJpeg !== '') {
                $validCrops[] = [
                    'rect'          => $rect,
                    'crop'          => $cropJpeg,
                    'face_box'      => $box,
                    'tile_face_box' => GroupFaceTileCompositor::mapFaceBoxToTileNormalized($box, $rect, $sourceW, $sourceH),
                ];
            }
        }

        if (count($validCrops) < 2) {
            return [
                'frames'              => [],
                'face_tiles_used'     => 0,
                'face_boxes_used'     => [],
                'stagger_offsets_sec' => [],
            ];
        }

        $extraDir = $customPrompt !== '' ? (' Extra direction: ' . $customPrompt . '.') : '';
        $includeSecondState = count($validCrops) <= 3;

        /** @var array<int, array{tile_a: ?string, tile_b: ?string}> $neuralByFace */
        $neuralByFace = [];
        foreach ($validCrops as $idx => $_unused) {
            $neuralByFace[$idx] = ['tile_a' => null, 'tile_b' => null];
        }

        if (!$forceLocal && self::resolveGeminiKey() !== '') {
            /** @var list<array{jpeg: string, prompt: string, invariant: string}> $jobs */
            $jobs = [];
            /** @var list<array{face_idx: int, slot: string}> $slotMeta */
            $slotMeta = [];

            $totalValid = count($validCrops);
            foreach ($validCrops as $idx => $cropItem) {
                $presetTone = self::buildGroupTilePromptTone($preset, $idx, $totalValid);
                $jobs[] = [
                    'jpeg'      => $cropItem['crop'],
                    'prompt'    => sprintf(
                        'Close-up cropped portrait tile of person #%d from a family group photo: make this exact individual %s. Strictly keep their exact X/Y head centre, neck, and shoulders anchored to the original crop so crossfades never double-head ghost, and keep likeness, skin tone, hair, eyewear, collar, lighting, and surrounding background edge colours 100%% consistent.%s',
                        $idx + 1,
                        $presetTone,
                        $extraDir
                    ),
                    'invariant' => self::IDENTITY_INVARIANT,
                ];
                $slotMeta[] = ['face_idx' => $idx, 'slot' => 'tile_a'];

                if ($includeSecondState) {
                    $jobs[] = [
                        'jpeg'      => $cropItem['crop'],
                        'prompt'    => sprintf(
                            'Close-up cropped portrait tile of person #%d from a family group photo: strictly keep their exact X/Y head centre and shoulder coordinates locked in place (zero lateral shift) while holding a relaxed, affectionate warm smile, lifted cheeks, a subtle 2-4 degree gentle head poise, and soft crinkled eyes. Preserve exact likeness, eyewear, hair, skin tone, lighting, and surrounding edge background colour cleanly.%s',
                            $idx + 1,
                            $extraDir
                        ),
                        'invariant' => self::IDENTITY_INVARIANT,
                    ];
                    $slotMeta[] = ['face_idx' => $idx, 'slot' => 'tile_b'];
                }
            }

            $rawOutputs = $this->generateKeyframesForCropsParallel(
                $jobs,
                GroupFaceTileCompositor::TILE_SIZE,
                GroupFaceTileCompositor::TILE_SIZE
            );

            foreach ($slotMeta as $jIdx => $metaItem) {
                $bytes = $rawOutputs[$jIdx] ?? null;
                if (!is_string($bytes) || $bytes === '') {
                    continue;
                }
                $fIdx = $metaItem['face_idx'];
                $baseCrop = $validCrops[$fIdx]['crop'];
                if (!GroupFaceTileCompositor::isCoherentKeyframe($baseCrop, $bytes)) {
                    continue;
                }
                // Re-register to upper-face/eye anchor to guarantee centroid shift <= 3.5%
                $aligned = GroupFaceTileCompositor::alignTileToBaseAnchor($baseCrop, $bytes);
                if ($metaItem['slot'] === 'tile_a') {
                    $neuralByFace[$fIdx]['tile_a'] = $aligned;
                } else {
                    $neuralByFace[$fIdx]['tile_b'] = $aligned;
                }
            }
        }

        // Assemble guaranteed animated tiles for 100% of detected faces (zero frozen secondary faces)
        /** @var list<array{rect: array{x: int, y: int, w: int, h: int}, tile_a: string, tile_b?: ?string, face_box: array{x: float, y: float, w: float, h: float}}> $readyTiles */
        $readyTiles = [];
        /** @var list<array{x: float, y: float, w: float, h: float}> $usedFaceBoxes */
        $usedFaceBoxes = [];

        $totalReady = count($validCrops);
        foreach ($validCrops as $idx => $cropItem) {
            $baseCrop = $cropItem['crop'];
            $tileFaceBox = $cropItem['tile_face_box'];
            $tiltDir = ($idx % 2 === 0) ? 1.0 : -1.0;

            $tileA = $neuralByFace[$idx]['tile_a'] ?? null;
            if (!is_string($tileA) || $tileA === '') {
                $tileA = GroupFaceTileCompositor::synthesiseGroupPresetTile($baseCrop, $tileFaceBox, $preset, $idx, $totalReady);
            } else {
                // Anti-freeze parity guard: if Gemini left this face static (ΔY < 5.0), add natural preset-tuned lift
                $deltaA = GroupFaceTileCompositor::measureMouthCheekLuminanceDelta($baseCrop, $tileA, $tileFaceBox);
                if ($deltaA < 5.0) {
                    $boostIntensity = max(0.65, min(1.10, (8.5 - $deltaA) / 7.5));
                    $tileA = GroupFaceTileCompositor::synthesiseWarmSmileTile($tileA, $tileFaceBox, $boostIntensity, $tiltDir);
                }
            }

            $tileB = $neuralByFace[$idx]['tile_b'] ?? null;
            if (!is_string($tileB) || $tileB === '') {
                $tileB = GroupFaceTileCompositor::synthesiseGroupPresetTile($baseCrop, $tileFaceBox, $preset, $idx, $totalReady);
            } else {
                $deltaB = GroupFaceTileCompositor::measureMouthCheekLuminanceDelta($baseCrop, $tileB, $tileFaceBox);
                if ($deltaB < 4.5) {
                    $boostB = max(0.55, min(0.95, (7.5 - $deltaB) / 7.5));
                    $tileB = GroupFaceTileCompositor::synthesiseWarmSmileTile($tileB, $tileFaceBox, $boostB, -$tiltDir * 0.65);
                }
            }

            $readyTiles[] = [
                'rect'     => $cropItem['rect'],
                'tile_a'   => $tileA,
                'tile_b'   => $tileB,
                'face_box' => $cropItem['face_box'],
            ];
            $usedFaceBoxes[] = $cropItem['face_box'];
        }

        if (count($readyTiles) < 2) {
            return [
                'frames'              => [],
                'face_tiles_used'     => 0,
                'face_boxes_used'     => [],
                'stagger_offsets_sec' => [],
            ];
        }

        $waveFrames = GroupFaceTileCompositor::buildStaggeredWaveFrames($basePortraitJpeg, $readyTiles);
        if (count($waveFrames) < 2) {
            return [
                'frames'              => [],
                'face_tiles_used'     => 0,
                'face_boxes_used'     => [],
                'stagger_offsets_sec' => [],
            ];
        }

        return [
            'frames'              => $waveFrames,
            'face_tiles_used'     => count($readyTiles),
            'face_boxes_used'     => $usedFaceBoxes,
            'stagger_offsets_sec' => GroupFaceTileCompositor::computeStaggerOffsetsSec(count($readyTiles)),
        ];
    }

    /**
     * Synthesise 5 feathered local facial-motion keyframes (100% in-house, zero API spend) for
     * single-person presets whenever Gemini is offline, quota-limited, or force_local=true.
     *
     * Synthesise local single-person living motion keyframes [F1..F5] at $0.00 cost using
     * expressive anatomical warps (speech visemes, eye blinks, warm smiles, brow lift & micro head tilt/nod)
     * feathered seamlessly back onto the base portrait with background & clothing locked.
     *
     * @param list<array{x: float, y: float, w: float, h: float}> $faceBoxes
     * @return array{frames: list<string>, face_boxes_used: list<array{x: float, y: float, w: float, h: float}>}
     */
    public function generateSingleFaceLocalKeyframes(
        string $basePortraitJpeg,
        array $faceBoxes,
        string $preset,
        int $sourceW,
        int $sourceH,
        bool $hasVoiceAudio = false
    ): array {
        $sanitised = GroupFaceTileCompositor::sanitiseFaceBoxes($faceBoxes);
        if ($sanitised === [] && $basePortraitJpeg !== '') {
            $detected = GroupFaceTileCompositor::detectFaceRegionsDeterministic($basePortraitJpeg, 1);
            if ($detected !== []) {
                $sanitised = GroupFaceTileCompositor::sanitiseFaceBoxes($detected);
            }
        }
        $box = $sanitised[0] ?? ['x' => 0.25, 'y' => 0.14, 'w' => 0.50, 'h' => 0.50];

        $rect = GroupFaceTileCompositor::computePaddedCropRect($box, $sourceW, $sourceH);
        $cropJpeg = GroupFaceTileCompositor::extractFaceCropJpeg($basePortraitJpeg, $rect, GroupFaceTileCompositor::TILE_SIZE);
        if ($cropJpeg === null || $cropJpeg === '') {
            return ['frames' => [], 'face_boxes_used' => []];
        }

        $tileFaceBox = GroupFaceTileCompositor::mapFaceBoxToTileNormalized($box, $rect, $sourceW, $sourceH);

        // Slight padded blend ellipse so lowered-jaw visemes do not clip against tight chin box borders
        $blendX = max(0.0, $box['x'] - ($box['w'] * 0.12));
        $blendY = max(0.0, $box['y'] - ($box['h'] * 0.08));
        $blendBox = [
            'x' => round($blendX, 5),
            'y' => round($blendY, 5),
            'w' => round(min(1.0 - $blendX, $box['w'] * 1.24), 5),
            'h' => round(min(1.0 - $blendY, $box['h'] * 1.18), 5),
        ];

        $isSpeaking = ($preset === 'talk_tribute' || $hasVoiceAudio);
        $isCalmSmile = in_array($preset, ['warm_smile', 'vintage_heirloom', 'loving_gaze', 'loving_blessing'], true);

        if ($isSpeaking) {
            // Ordered to align 1:1 with compileOpticalFlowMp4() viseme map:
            // validFrames[1]=open_vowel, validFrames[2]=wide_smile_spread, validFrames[3]=round_vowel, plus natural blink & calm smile
            $paramSpecs = [
                ['mouth_open' => 0.92, 'smile' => 0.35, 'brow_lift' => 0.45],
                ['mouth_open' => 0.52, 'smile' => 1.28, 'brow_lift' => 0.35],
                ['mouth_open' => 0.78, 'mouth_round' => 0.85, 'smile' => 0.20, 'brow_lift' => 0.60],
                ['blink' => 0.95, 'mouth_open' => 0.10, 'smile' => 0.85],
                ['mouth_open' => 0.0, 'smile' => 0.98],
            ];
        } elseif ($isCalmSmile) {
            $paramSpecs = [
                ['smile' => 0.78, 'brow_lift' => 0.30],
                ['smile' => 1.35, 'mouth_open' => 0.28, 'brow_lift' => 0.45],
                ['blink' => 0.95, 'smile' => 1.02],
                ['smile' => 1.22, 'mouth_open' => 0.18],
                ['smile' => 0.74],
            ];
        } else {
            $paramSpecs = [
                ['smile' => 1.12, 'mouth_open' => 0.45, 'brow_lift' => 0.55],
                ['smile' => 1.40, 'mouth_open' => 0.85, 'brow_lift' => 0.70],
                ['blink' => 0.95, 'smile' => 1.22, 'mouth_open' => 0.25],
                ['smile' => 1.32, 'mouth_open' => 0.58, 'brow_lift' => 0.50],
                ['smile' => 0.88],
            ];
        }

        $frames = [];
        foreach ($paramSpecs as $spec) {
            $tile = GroupFaceTileCompositor::synthesiseExpressivePortraitTile($cropJpeg, $tileFaceBox, $spec);
            if ($tile === '') {
                continue;
            }
            $comp = GroupFaceTileCompositor::compositeFeatheredFaces($basePortraitJpeg, [[
                'rect'     => $rect,
                'jpeg'     => $tile,
                'opacity'  => 1.0,
                'face_box' => $blendBox,
            ]]);
            if (is_string($comp) && $comp !== '') {
                $frames[] = $comp;
            }
        }

        return [
            'frames'          => $frames,
            'face_boxes_used' => $frames !== [] ? [$box] : [],
        ];
    }

    /**
     * Public/testable helper that builds pre-zoompan group keyframes [F0, F1, F2, F3] and exact
     * resolved face ROIs directly in memory without requiring a database row (for KPI verification).
     *
     * @param list<array{x: float, y: float, w: float, h: float}> $faceBoxes
     * @return array{
     *     base_jpeg: string,
     *     frames: list<string>,
     *     face_boxes_used: list<array{x: float, y: float, w: float, h: float}>,
     *     face_tiles_used: int,
     *     stagger_offsets_sec: list<float>,
     *     width: int,
     *     height: int
     * }
     */
    public function buildGroupPreZoompanFrames(
        string $rawImageBytes,
        array $faceBoxes = [],
        string $preset = 'group_celebration',
        bool $forceLocal = false
    ): array {
        $cleanPreset = self::sanitisePreset($preset);
        $norm = $this->normaliseSourceImage($rawImageBytes, true);
        $baseJpeg = $norm['jpeg'];
        $srcW = $norm['width'];
        $srcH = $norm['height'];

        $resolvedBoxes = $this->resolveGroupFaceBoxes($baseJpeg, $faceBoxes, !$forceLocal);
        $tileOut = $this->generateGroupFaceTileKeyframes(
            $baseJpeg,
            $resolvedBoxes,
            $cleanPreset,
            '',
            $srcW,
            $srcH,
            $forceLocal
        );

        $allFrames = [$baseJpeg];
        foreach ($tileOut['frames'] as $fBytes) {
            $allFrames[] = $fBytes;
        }

        return [
            'base_jpeg'           => $baseJpeg,
            'frames'              => $allFrames,
            'face_boxes_used'     => $tileOut['face_boxes_used'] !== [] ? $tileOut['face_boxes_used'] : $resolvedBoxes,
            'face_tiles_used'     => $tileOut['face_tiles_used'],
            'stagger_offsets_sec' => $tileOut['stagger_offsets_sec'],
            'width'               => $srcW,
            'height'              => $srcH,
        ];
    }

    /**
     * Load a bundled Music Mood WAV loop from resources/audio/music-moods/ when present,
     * or synthesise a clean royalty-free harmonic 24kHz WAV bed (Warm Piano, Joyful Celebration, Nostalgic Acoustic).
     */
    public static function generateAmbientMusicWav(string $style, float $durationSec): ?string
    {
        return LivingMotionMediaPrimitives::generateAmbientMusicWav(
            $style,
            $durationSec,
            dirname(__DIR__, 2) . '/resources/audio/music-moods'
        );
    }

    /**
     * Ensure member_living_avatars table exists for animated Living Motion profile pictures.
     */
    public function ensureLivingAvatarSchema(PDO $pdo): void
    {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS member_living_avatars (
                user_id VARCHAR(64) NOT NULL PRIMARY KEY,
                fam_code VARCHAR(64) NOT NULL,
                video_url VARCHAR(512) NOT NULL,
                poster_url VARCHAR(512) DEFAULT NULL,
                motion_preset VARCHAR(40) NOT NULL DEFAULT 'warm_smile',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_mla_fam_code (fam_code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * Batch-fetch active Living Motion profile video URLs keyed by user_id (zero N+1).
     *
     * @param array<int, string> $userIds
     * @return array<string, array{video_url: string, poster_url: ?string, motion_preset: string}>
     */
    public static function getLivingAvatarsForUsers(PDO $pdo, array $userIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('strval', $userIds), static fn(string $v): bool => trim($v) !== '')));
        if ($cleanIds === []) {
            return [];
        }
        try {
            $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
            $sql = sprintf(
                'SELECT user_id, video_url, poster_url, motion_preset FROM member_living_avatars WHERE user_id IN (%s)',
                $placeholders
            );
            $stmt = $pdo->prepare($sql);
            $stmt->execute($cleanIds);
            $out = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $uid = (string)($row['user_id'] ?? '');
                $vidUrl = trim((string)($row['video_url'] ?? ''));
                if ($uid !== '' && $vidUrl !== '') {
                    $poster = trim((string)($row['poster_url'] ?? ''));
                    $out[$uid] = [
                        'video_url'     => $vidUrl,
                        'poster_url'    => $poster !== '' ? $poster : null,
                        'motion_preset' => (string)($row['motion_preset'] ?? 'warm_smile'),
                    ];
                }
            }
            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Render a crisp, clearly visible anti-aliased stadium pill advert badge ("myfamilyplatform.com").
     */
    public static function renderBrandWatermarkPng(
        int $width = 512,
        int $height = 56,
        string $label = self::BRAND_WATERMARK_TEXT,
        bool $centred = false
    ): ?string {
        return LivingMotionMediaPrimitives::renderBrandWatermarkPng($width, $height, $label, $centred);
    }

    /**
     * Render a single cohesive rounded dark pill card (rgba(15, 18, 25, 0.78), 24px inset)
     * housing both the tribute caption and muted brand attribution sub-line inside the same container.
     */
    public static function renderCaptionOverlayPng(string $text, int $width = 512, int $height = 172): ?string
    {
        return LivingMotionMediaPrimitives::renderCaptionOverlayPng($text, $width, $height, self::BRAND_WATERMARK_TEXT);
    }

    /**
     * Restore & naturally colourise faded/scratched/B&W vintage photos before animating.
     */
    public function restoreAndColourisePortrait(
        string $sourceJpeg,
        bool $groupPhoto = false,
        int $targetW = FamilyPortraitSynthesisService::TARGET_WIDTH,
        int $targetH = FamilyPortraitSynthesisService::TARGET_HEIGHT
    ): string {
        $prompt = $groupPhoto
            ? 'Restore this historical or family group photograph into clean, high-clarity, natural full colour while repairing scratches, dust, noise, and fading. Preserve every person\'s exact face and remove sepia or monochrome cast naturally and realistically.'
            : 'Restore this historical or family portrait photo into clean, high-clarity, natural full colour while repairing scratches, dust, noise, and fading. Remove sepia or monochrome cast naturally and realistically.';
        $out = $this->generateKeyframesParallel($sourceJpeg, [$prompt], $groupPhoto, $targetW, $targetH);
        $restored = $out[0] ?? null;
        if ($restored !== null && $restored !== '') {
            return $restored;
        }
        return $sourceJpeg;
    }

    /**
     * Compile sequential portrait/group keyframes (+ optional audio, music bed, caption overlay,
     * cinema zoom & 9:16 WhatsApp Story vertical canvas) into a smooth H.264 Main L3.1 MP4 using
     * lightweight xfade=transition=fade + gentle zoompan (Namecheap-safe, 2 threads).
     *
     * @param array<int, string> $framePaths Ordered local filesystem paths
     * @param array{
     *     cinematic_polish?: bool,
     *     music_bed?: string,
     *     caption_text?: string,
     *     burn_captions?: bool,
     *     output_format?: string,
     *     group_photo?: bool,
     *     face_boxes?: list<array{x: float, y: float, w: float, h: float}>,
     *     ffmpeg_mode?: string,
     *     viseme_analysis?: array<string, mixed>|null,
     *     restore_before_frame?: string|null
     * } $options
     */
    public function compileOpticalFlowMp4(array $framePaths, ?string $audioPath, string $outputPath, string $preset = 'warm_smile', array $options = []): bool
    {
        $ffmpeg = self::resolveFfmpegBinary();
        if ($ffmpeg === null || count($framePaths) < 2) {
            return false;
        }
        $this->lastFilterComplex = '';

        $validFrames = array_values(array_filter($framePaths, static fn(string $p): bool => is_file($p) && filesize($p) > 0));
        if (count($validFrames) < 2) {
            return false;
        }

        $cinematicPolish = (bool)($options['cinematic_polish'] ?? false);
        $musicBed = self::sanitiseMusicBed((string)($options['music_bed'] ?? 'none'));
        $burnCaptions = (bool)($options['burn_captions'] ?? false);
        $captionText = trim((string)($options['caption_text'] ?? ''));
        $outputFormat = self::sanitiseOutputFormat((string)($options['output_format'] ?? 'portrait'));
        $groupPhoto = (bool)($options['group_photo'] ?? self::isGroupPreset($preset));
        $compileFaceBoxes = GroupFaceTileCompositor::sanitiseFaceBoxes($options['face_boxes'] ?? []);
        $ffmpegMode = self::resolveFfmpegMode(is_string($options['ffmpeg_mode'] ?? null) ? $options['ffmpeg_mode'] : null);
        $ffmpegThreads = self::resolveFfmpegThreads();
        $isStory = $outputFormat === 'story_9_16';

        // Determine working dimensions & final canvas dimensions (always even for H.264)
        $srcW = FamilyPortraitSynthesisService::TARGET_WIDTH;
        $srcH = FamilyPortraitSynthesisService::TARGET_HEIGHT;
        $f0Info = @getimagesize($validFrames[0]);
        if ($groupPhoto && is_array($f0Info) && $f0Info[0] >= 64 && $f0Info[1] >= 64) {
            $srcW = max(256, min(768, ((int)$f0Info[0]) & ~1));
            $srcH = max(256, min(768, ((int)$f0Info[1]) & ~1));
        }

        $outW = $isStory ? self::OUTPUT_FORMATS['story_9_16']['width'] : $srcW;
        $outH = $isStory ? self::OUTPUT_FORMATS['story_9_16']['height'] : $srcH;

        $hasAudio = is_string($audioPath) && $audioPath !== '' && is_file($audioPath) && filesize($audioPath) > 0;
        $normalisedVoicePath = null;
        $effectiveAudioPath = $audioPath;
        if ($hasAudio) {
            $ext = strtolower(pathinfo((string)$audioPath, PATHINFO_EXTENSION));
            if ($ext !== 'wav' || $this->probeAudioDurationSec((string)$audioPath) === null) {
                $normCand = $this->normaliseAudioToWav((string)$audioPath, $outputPath . '_voice_norm.wav');
                if ($normCand !== null) {
                    $normalisedVoicePath = $normCand;
                    $effectiveAudioPath = $normCand;
                }
            }
        }

        $restoreBeforeRaw = is_string($options['restore_before_frame'] ?? null) ? trim($options['restore_before_frame']) : '';
        $restoreBeforeFrame = ($restoreBeforeRaw !== '' && $preset !== 'talk_tribute' && is_file($restoreBeforeRaw) && filesize($restoreBeforeRaw) > 0)
            ? $restoreBeforeRaw
            : null;

        $probedAudioDur = $hasAudio ? $this->probeAudioDurationSec((string)$effectiveAudioPath) : null;
        $audioDur = ($probedAudioDur !== null && $probedAudioDur > 0.1) ? $probedAudioDur : 3.0;
        $targetDurationSec = $hasAudio
            ? max(2.5, min(30.0, round($audioDur + 0.6, 2)))
            : ($restoreBeforeFrame !== null ? 6.5 : 5.4);
        $clipDurStr = sprintf('%.2f', $targetDurationSec);
        $fadeOutStart = sprintf('%.2f', max(0.30, $targetDurationSec - 0.80));

        // Frame-accurate in-house PCM viseme timeline for speaking clips (30 fps = 33.33ms windows)
        // Explicitly bypass single-face mouth ROI concat for group presets so no person is skipped or cropped
        $isGroupPreset = self::isGroupPreset($preset);
        $visemeAnalysis = null;
        if ($preset === 'talk_tribute' && !$isGroupPreset && $hasAudio) {
            $passedVis = $options['viseme_analysis'] ?? null;
            if (
                is_array($passedVis)
                && !empty($passedVis['frames'])
                && abs((float)($passedVis['duration'] ?? 0.0) - $targetDurationSec) <= 0.15
            ) {
                $visemeAnalysis = $passedVis;
            } else {
                $candidateVis = $this->analyzeAudioVisemeTimeline((string)$effectiveAudioPath, $targetDurationSec, PcmVisemeAnalyzer::DEFAULT_FPS);
                if (is_array($candidateVis) && !empty($candidateVis['frames'])) {
                    $visemeAnalysis = $candidateVis;
                }
            }
        }

        $videoFps = $visemeAnalysis !== null
            ? (int)round((float)($visemeAnalysis['fps'] ?? PcmVisemeAnalyzer::DEFAULT_FPS))
            : ($groupPhoto ? 30 : 24);
        $videoFps = max(15, min(60, $videoFps));
        $totalFrames = max($videoFps, (int)round($targetDurationSec * $videoFps));

        // Subtle warm ambient bed behind voiceover when no explicit music track was selected (~12% ducked behind voice, ~45% solo)
        $effectiveMusicBed = $musicBed !== 'none' ? $musicBed : ($hasAudio ? 'warm_piano' : 'none');
        $musicMixVol = $musicBed !== 'none' ? ($hasAudio ? '0.12' : '0.45') : '0.06';

        $musicAbsPath = null;
        if ($effectiveMusicBed !== 'none') {
            $musicWav = self::generateAmbientMusicWav($effectiveMusicBed, $targetDurationSec + 0.8);
            if ($musicWav !== null) {
                $musicCandidate = $outputPath . '_bgm.wav';
                if (@file_put_contents($musicCandidate, $musicWav) !== false) {
                    $musicAbsPath = $musicCandidate;
                }
            }
        }
        $hasMusic = $musicAbsPath !== null && is_file($musicAbsPath) && filesize($musicAbsPath) > 0;

        $captionAbsPath = null;
        $overlayPng = ($burnCaptions && $captionText !== '')
            ? self::renderCaptionOverlayPng($captionText, $outW, $isStory ? 196 : 172)
            : self::renderBrandWatermarkPng($outW, 56, self::BRAND_WATERMARK_TEXT, $isStory);
        if ($overlayPng !== null) {
            $capCandidate = $outputPath . '_cap.png';
            if (@file_put_contents($capCandidate, $overlayPng) !== false) {
                $captionAbsPath = $capCandidate;
            }
        }
        $hasCaption = $captionAbsPath !== null && is_file($captionAbsPath) && filesize($captionAbsPath) > 0;
        $overlayYOffset = $isStory ? 32 : 0;

        $seqPrefix = $outputPath . '_seq_';
        $seqPattern = $seqPrefix . '%03d.jpg';
        $createdSeqFiles = [];
        $sequence = [];
        $inputFps = 2.0;

        $createdVisemeTemps = [];
        $ok = false;
        try {
            // Primary Tier-2 path:
            // - For speaking clips with voice audio: FFmpeg concat demuxer locked frame-for-frame to the PHP PCM viseme timeline
            //   (3 distinct mouth states: closed, wide_smile_spread, open_vowel + 2-frame attack / 3-frame release smoothing,
            //   forcing closed during every breath/pause and after the final word ends).
            // - For gesture/expression presets: clean xfade=transition=fade transitions + gentle continuous zoompan (1.0x -> 1.06x).
            if ($visemeAnalysis !== null) {
                $stateFramePaths = [
                    PcmVisemeAnalyzer::VISEME_CLOSED            => $validFrames[0],
                    PcmVisemeAnalyzer::VISEME_OPEN_VOWEL        => $validFrames[1],
                    PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD => $validFrames[count($validFrames) >= 3 ? 2 : 1],
                ];
                if (count($validFrames) >= 4) {
                    $stateFramePaths['round_vowel'] = $validFrames[3];
                }

                $transitionBlends = [];
                $blendCo33 = $this->createHalfBlendJpeg($stateFramePaths[PcmVisemeAnalyzer::VISEME_CLOSED], $stateFramePaths[PcmVisemeAnalyzer::VISEME_OPEN_VOWEL], $outputPath . '_vis_co33.jpg', 33);
                if ($blendCo33 !== null) {
                    $transitionBlends['closed_open_33'] = $blendCo33;
                    $createdVisemeTemps[] = $blendCo33;
                }
                $blendCo67 = $this->createHalfBlendJpeg($stateFramePaths[PcmVisemeAnalyzer::VISEME_CLOSED], $stateFramePaths[PcmVisemeAnalyzer::VISEME_OPEN_VOWEL], $outputPath . '_vis_co67.jpg', 67);
                if ($blendCo67 !== null) {
                    $transitionBlends['closed_open_67'] = $blendCo67;
                    $transitionBlends['closed_open'] = $blendCo67;
                    $createdVisemeTemps[] = $blendCo67;
                }
                if ($stateFramePaths[PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD] !== $stateFramePaths[PcmVisemeAnalyzer::VISEME_OPEN_VOWEL]) {
                    $blendCs33 = $this->createHalfBlendJpeg($stateFramePaths[PcmVisemeAnalyzer::VISEME_CLOSED], $stateFramePaths[PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD], $outputPath . '_vis_cs33.jpg', 33);
                    if ($blendCs33 !== null) {
                        $transitionBlends['closed_spread_33'] = $blendCs33;
                        $createdVisemeTemps[] = $blendCs33;
                    }
                    $blendCs67 = $this->createHalfBlendJpeg($stateFramePaths[PcmVisemeAnalyzer::VISEME_CLOSED], $stateFramePaths[PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD], $outputPath . '_vis_cs67.jpg', 67);
                    if ($blendCs67 !== null) {
                        $transitionBlends['closed_spread_67'] = $blendCs67;
                        $transitionBlends['closed_spread'] = $blendCs67;
                        $createdVisemeTemps[] = $blendCs67;
                    }
                } else {
                    if ($blendCo33 !== null) {
                        $transitionBlends['closed_spread_33'] = $blendCo33;
                    }
                    if ($blendCo67 !== null) {
                        $transitionBlends['closed_spread_67'] = $blendCo67;
                        $transitionBlends['closed_spread'] = $blendCo67;
                    }
                }

                $segments = PcmVisemeAnalyzer::buildRunLengthSegments($visemeAnalysis, $stateFramePaths, $transitionBlends);
                $manifest = PcmVisemeAnalyzer::formatFfconcatManifest($segments);
                $concatListPath = $outputPath . '_visemes.ffconcat';

                if ($manifest !== '' && @file_put_contents($concatListPath, $manifest) !== false) {
                    $createdVisemeTemps[] = $concatListPath;

                    /** @var list<string> $argsVis */
                    $argsVis = [
                        $ffmpeg, '-nostdin', '-y', '-loglevel', 'error',
                        '-threads', (string)$ffmpegThreads,
                        '-filter_threads', '1',
                        '-filter_complex_threads', '1',
                        '-f', 'concat', '-safe', '0', '-i', $concatListPath,
                    ];

                    $voiceIdxV = 1;
                    array_push($argsVis, '-i', (string)$effectiveAudioPath);
                    $nextIdxV = 2;
                    $musicIdxV = null;
                    $capIdxV = null;
                    if ($hasMusic) {
                        $musicIdxV = $nextIdxV++;
                        array_push($argsVis, '-i', (string)$musicAbsPath);
                    }
                    if ($hasCaption) {
                        $capIdxV = $nextIdxV++;
                        array_push($argsVis, '-i', (string)$captionAbsPath);
                    }

                    $filtersV = [
                        sprintf(
                            '[0:v]fps=%d,scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,format=yuv420p[vxf]',
                            $videoFps,
                            $srcW,
                            $srcH,
                            $srcW,
                            $srcH
                        ),
                    ];

                    $applyPushInV = ($ffmpegMode === 'lightweight') && ($cinematicPolish || $groupPhoto);
                    $zoompanXV = $groupPhoto ? '(iw-iw/zoom)*(0.5+0.14*sin(on*0.016))' : 'iw/2-(iw/zoom/2)';
                    $zoomExprV = sprintf("1+0.05*(1-cos(min(1,on/%d)*PI))/2", $totalFrames);

                    if ($isStory) {
                        $fgMaxW = max(240, $outW - 32);
                        $fgMaxH = max(320, $outH - 64);
                        $filtersV[] = '[vxf]split=2[sfg0][sbg0]';
                        $filtersV[] = sprintf('[sbg0]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,boxblur=28:5,eq=brightness=-0.22:saturation=1.22[sbg]', $outW, $outH, $outW, $outH);
                        $filtersV[] = sprintf('[sfg0]scale=%d:%d:force_original_aspect_ratio=decrease:force_divisible_by=2,setsar=1,format=rgba,pad=iw+4:ih+4:2:2:color=0xf59e0b@0.55[sfg]', $fgMaxW, $fgMaxH);
                        $storyComposeV = "[sbg][sfg]overlay=(W-w)/2:if(gt(H-h\\,120)\\,(H-h)/2-24\\,(H-h)/2)";
                        if ($applyPushInV) {
                            $storyComposeV .= sprintf(
                                ",scale=w=iw*2:h=ih*2:flags=bilinear,zoompan=z='%s':x='%s':y='ih*0.45-(ih/zoom/2)':d=1:s=%dx%d:fps=%d,vignette=PI/6,eq=contrast=1.02:saturation=1.04,fade=t=in:st=0:d=0.18",
                                $zoomExprV,
                                $zoompanXV,
                                $outW,
                                $outH,
                                $videoFps
                            );
                        } else {
                            $storyComposeV .= ',fade=t=in:st=0:d=0.18';
                        }
                        if ($capIdxV !== null) {
                            $filtersV[] = $storyComposeV . '[vst]';
                            $filtersV[] = sprintf('[%d:v]setsar=1[ov]', $capIdxV);
                            $filtersV[] = sprintf('[vst][ov]overlay=0:H-h-%d:eof_action=repeat,scale=out_range=tv,format=yuv420p[vout]', $overlayYOffset);
                        } else {
                            $filtersV[] = $storyComposeV . ',scale=out_range=tv,format=yuv420p[vout]';
                        }
                    } else {
                        $motionTagV = '[vxf]';
                        if ($applyPushInV) {
                            $filtersV[] = sprintf(
                                "[vxf]scale=w=iw*2:h=ih*2:flags=bilinear,zoompan=z='%s':x='%s':y='ih*0.44-(ih/zoom/2)':d=1:s=%dx%d:fps=%d,vignette=PI/6,eq=contrast=1.02:saturation=1.04,fade=t=in:st=0:d=0.18[vpan]",
                                $zoomExprV,
                                $zoompanXV,
                                $outW,
                                $outH,
                                $videoFps
                            );
                            $motionTagV = '[vpan]';
                        } else {
                            $filtersV[] = '[vxf]fade=t=in:st=0:d=0.18[vfade]';
                            $motionTagV = '[vfade]';
                        }
                        if ($capIdxV !== null) {
                            $filtersV[] = sprintf('[%d:v]setsar=1[ov]', $capIdxV);
                            $filtersV[] = sprintf('%s[ov]overlay=0:H-h-%d:eof_action=repeat,scale=out_range=tv,format=yuv420p[vout]', $motionTagV, $overlayYOffset);
                        } else {
                            $filtersV[] = $motionTagV . 'scale=out_range=tv,format=yuv420p[vout]';
                        }
                    }

                    if ($musicIdxV !== null) {
                        $filtersV[] = sprintf('[%d:a]apad=whole_dur=%s,atrim=0:%s,asetpts=PTS-STARTPTS[va]', $voiceIdxV, $clipDurStr, $clipDurStr);
                        $filtersV[] = sprintf('[%d:a]volume=%s,afade=t=in:st=0:d=0.80,afade=t=out:st=%s:d=0.80,atrim=0:%s,asetpts=PTS-STARTPTS[ma]', $musicIdxV, $musicMixVol, $fadeOutStart, $clipDurStr);
                        $filtersV[] = sprintf('[va][ma]amix=inputs=2:duration=first:dropout_transition=2:normalize=0,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $clipDurStr);
                    } else {
                        $filtersV[] = sprintf('[%d:a]apad=whole_dur=%s,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $voiceIdxV, $clipDurStr, $clipDurStr);
                    }

                    array_push($argsVis, '-filter_complex', implode(';', $filtersV), '-map', '[vout]');
                    array_push(
                        $argsVis,
                        '-c:v', 'libx264',
                        '-profile:v', 'main',
                        '-level:v', '3.1',
                        '-preset', 'veryfast',
                        '-crf', '20',
                        '-x264-params', 'threads=' . $ffmpegThreads . ':lookahead_threads=1',
                        '-r', (string)$videoFps,
                        '-color_range', 'tv',
                        '-pix_fmt', 'yuv420p',
                        '-map', '[aout]',
                        '-c:a', 'aac',
                        '-profile:a', 'aac_low',
                        '-b:a', '128k',
                        '-ac', '2',
                        '-ar', '44100'
                    );
                    array_push($argsVis, '-t', $clipDurStr, '-movflags', '+faststart', $outputPath);
                    $ok = $this->runProcessWithTimeout($argsVis, 45);
                }
            }

            if (!$ok || !is_file($outputPath) || filesize($outputPath) < 1024) {
                $choreo = $this->buildChoreographySequence($validFrames, $preset, $hasAudio, $targetDurationSec, $hasAudio ? $effectiveAudioPath : null, $groupPhoto);
                $sequence = $choreo['sequence'];
                $inputFps = $choreo['input_fps'];
            }

            if ((!$ok || !is_file($outputPath) || filesize($outputPath) < 1024) && count($sequence) >= 2) {
                $maxInputs = max(2, min(14, (int)floor($targetDurationSec / 0.34)));
                $xfSeq = $sequence;
                if (count($xfSeq) > $maxInputs) {
                    $down = [];
                    $lastIdx = count($xfSeq) - 1;
                    for ($si = 0; $si < $maxInputs; $si++) {
                        $pick = ($si === $maxInputs - 1) ? $lastIdx : (int)round(($si * $lastIdx) / max(1, $maxInputs - 1));
                        $down[] = $xfSeq[$pick];
                    }
                    $xfSeq = $down;
                }
                if ($restoreBeforeFrame !== null) {
                    array_unshift($xfSeq, $restoreBeforeFrame);
                }

                /** @var list<string> $args1 */
                $args1 = [
                    $ffmpeg, '-nostdin', '-y', '-loglevel', 'error',
                    '-threads', (string)$ffmpegThreads,
                    '-filter_threads', '1',
                    '-filter_complex_threads', '1',
                ];
                $n = count($xfSeq);
                $isSerenePreset = self::isGroupPreset($preset) || in_array($preset, ['warm_embrace', 'loving_gaze', 'vintage_heirloom'], true);
                $xfadeDur = $isSerenePreset
                    ? min(0.42, max(0.15, ($targetDurationSec / max(2, $n)) * 0.42))
                    : min(0.30, max(0.10, ($targetDurationSec / max(2, $n)) * 0.40));
                $stepDur = max($xfadeDur + 0.06, ($targetDurationSec - $xfadeDur) / max(1, $n));
                $streamFps = $groupPhoto ? 30 : 24;
                foreach ($xfSeq as $idx => $fp) {
                    $loopDur = ($idx === $n - 1) ? ($stepDur + $xfadeDur + 0.45) : ($stepDur + $xfadeDur + 0.05);
                    array_push($args1, '-loop', '1', '-t', sprintf('%.3f', $loopDur), '-i', $fp);
                }

                $nextIdx = $n;
                $voiceIdx = null;
                $musicIdx = null;
                $capIdx = null;
                if ($hasAudio) {
                    $voiceIdx = $nextIdx++;
                    array_push($args1, '-i', (string)$effectiveAudioPath);
                }
                if ($hasMusic) {
                    $musicIdx = $nextIdx++;
                    array_push($args1, '-i', (string)$musicAbsPath);
                }
                if ($hasCaption) {
                    $capIdx = $nextIdx++;
                    array_push($args1, '-i', (string)$captionAbsPath);
                }

                $filters = [];
                for ($i = 0; $i < $n; $i++) {
                    $filters[] = sprintf('[%d:v]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,fps=%d,format=yuv420p[v%d]', $i, $srcW, $srcH, $srcW, $srcH, $streamFps, $i);
                }
                $prev = '[v0]';
                for ($i = 1; $i < $n; $i++) {
                    $outTag = ($i === $n - 1) ? '[vxf]' : sprintf('[xf%d]', $i);
                    $offset = $i * $stepDur;
                    $filters[] = sprintf('%s[v%d]xfade=transition=fade:duration=%.3f:offset=%.3f%s', $prev, $i, $xfadeDur, max(0.05, $offset), $outTag);
                    $prev = $outTag;
                }

                $applyPushIn = ($ffmpegMode === 'lightweight') && ($cinematicPolish || $groupPhoto || $preset !== 'none');
                $zoompanX = $groupPhoto ? '(iw-iw/zoom)*(0.5+0.14*sin(on*0.020))' : 'iw/2-(iw/zoom/2)';
                $zoomAmp = $preset === 'vintage_heirloom' ? '0.04' : (($isSerenePreset || $groupPhoto) ? '0.05' : '0.06');
                $zoomExpr = sprintf("1+%s*(1-cos(min(1,on/%d)*PI))/2", $zoomAmp, $totalFrames);
                $zoompanY = ($groupPhoto || $compileFaceBoxes !== [])
                    ? self::computeHeadroomSafeZoompanY($compileFaceBoxes, 1.0 + (float)$zoomAmp)['expr']
                    : 'ih*0.44-(ih/zoom/2)';
                if ($isStory) {
                    $fgMaxW = max(240, $outW - 32);
                    $fgMaxH = max(320, $outH - 64);
                    $filters[] = '[vxf]split=2[sfg0][sbg0]';
                    $filters[] = sprintf('[sbg0]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,boxblur=28:5,eq=brightness=-0.22:saturation=1.22[sbg]', $outW, $outH, $outW, $outH);
                    $filters[] = sprintf('[sfg0]scale=%d:%d:force_original_aspect_ratio=decrease:force_divisible_by=2,setsar=1,format=rgba,pad=iw+4:ih+4:2:2:color=0xf59e0b@0.55[sfg]', $fgMaxW, $fgMaxH);
                    $storyCompose = "[sbg][sfg]overlay=(W-w)/2:if(gt(H-h\\,120)\\,(H-h)/2-24\\,(H-h)/2)";
                    if ($applyPushIn) {
                        $storyCompose .= sprintf(
                            ",scale=w=iw*2:h=ih*2:flags=bilinear,zoompan=z='%s':x='%s':y='%s':d=1:s=%dx%d:fps=%d,vignette=PI/6,eq=contrast=1.02:saturation=1.04,fade=t=in:st=0:d=0.22",
                            $zoomExpr,
                            $zoompanX,
                            $zoompanY,
                            $outW,
                            $outH,
                            $streamFps
                        );
                    } else {
                        $storyCompose .= ',fade=t=in:st=0:d=0.22';
                    }
                    if ($capIdx !== null) {
                        $filters[] = $storyCompose . '[vst]';
                        $filters[] = sprintf('[%d:v]setsar=1[ov]', $capIdx);
                        $filters[] = sprintf('[vst][ov]overlay=0:H-h-%d:eof_action=repeat,scale=out_range=tv,format=yuv420p[vout]', $overlayYOffset);
                    } else {
                        $filters[] = $storyCompose . ',scale=out_range=tv,format=yuv420p[vout]';
                    }
                } else {
                    $motionTag = '[vxf]';
                    if ($applyPushIn) {
                        $filters[] = sprintf(
                            "[vxf]scale=w=iw*2:h=ih*2:flags=bilinear,zoompan=z='%s':x='%s':y='%s':d=1:s=%dx%d:fps=%d,vignette=PI/6,eq=contrast=1.02:saturation=1.04,fade=t=in:st=0:d=0.22[vpan]",
                            $zoomExpr,
                            $zoompanX,
                            $zoompanY,
                            $outW,
                            $outH,
                            $streamFps
                        );
                        $motionTag = '[vpan]';
                    } else {
                        $filters[] = '[vxf]fade=t=in:st=0:d=0.22[vfade]';
                        $motionTag = '[vfade]';
                    }
                    if ($capIdx !== null) {
                        $filters[] = sprintf('[%d:v]setsar=1[ov]', $capIdx);
                        $filters[] = sprintf('%s[ov]overlay=0:H-h-%d:eof_action=repeat,scale=out_range=tv,format=yuv420p[vout]', $motionTag, $overlayYOffset);
                    } else {
                        $filters[] = $motionTag . 'scale=out_range=tv,format=yuv420p[vout]';
                    }
                }

                $audioMap = null;
                if ($voiceIdx !== null && $musicIdx !== null) {
                    $filters[] = sprintf('[%d:a]apad=whole_dur=%s,atrim=0:%s,asetpts=PTS-STARTPTS[va]', $voiceIdx, $clipDurStr, $clipDurStr);
                    $filters[] = sprintf('[%d:a]volume=%s,afade=t=in:st=0:d=0.80,afade=t=out:st=%s:d=0.80,atrim=0:%s,asetpts=PTS-STARTPTS[ma]', $musicIdx, $musicMixVol, $fadeOutStart, $clipDurStr);
                    $filters[] = sprintf('[va][ma]amix=inputs=2:duration=first:dropout_transition=2:normalize=0,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $clipDurStr);
                    $audioMap = '[aout]';
                } elseif ($voiceIdx !== null) {
                    $filters[] = sprintf('[%d:a]apad=whole_dur=%s,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $voiceIdx, $clipDurStr, $clipDurStr);
                    $audioMap = '[aout]';
                } elseif ($musicIdx !== null) {
                    $filters[] = sprintf('[%d:a]volume=%s,afade=t=in:st=0:d=0.80,afade=t=out:st=%s:d=0.80,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $musicIdx, $musicMixVol, $fadeOutStart, $clipDurStr);
                    $audioMap = '[aout]';
                }

                $this->lastFilterComplex = implode(';', $filters);
                array_push($args1, '-filter_complex', $this->lastFilterComplex, '-map', '[vout]');
                array_push(
                    $args1,
                    '-c:v', 'libx264',
                    '-profile:v', 'main',
                    '-level:v', '3.1',
                    '-preset', 'veryfast',
                    '-crf', '20',
                    '-x264-params', 'threads=' . $ffmpegThreads . ':lookahead_threads=1',
                    '-r', (string)$streamFps,
                    '-color_range', 'tv',
                    '-pix_fmt', 'yuv420p'
                );
                if ($audioMap !== null) {
                    array_push($args1, '-map', $audioMap, '-c:a', 'aac', '-profile:a', 'aac_low', '-b:a', '128k', '-ac', '2', '-ar', '44100');
                } else {
                    array_push($args1, '-an');
                }
                array_push($args1, '-t', $clipDurStr, '-movflags', '+faststart', $outputPath);
                $ok = $this->runProcessWithTimeout($args1, 45);
            }

            if ((!$ok || !is_file($outputPath) || filesize($outputPath) < 1024) && count($sequence) >= 2) {
                foreach ($sequence as $idx => $srcPath) {
                    $destSeq = sprintf('%s%03d.jpg', $seqPrefix, $idx);
                    if (@copy($srcPath, $destSeq)) {
                        $createdSeqFiles[] = $destSeq;
                    }
                }
            }

            if ((!$ok || !is_file($outputPath) || filesize($outputPath) < 1024) && count($createdSeqFiles) >= 2) {
                // Step 2: Lightweight image-sequence framerate fallback (bounded Namecheap-safe output)
                /** @var list<string> $args2 */
                $args2 = [
                    $ffmpeg, '-nostdin', '-y', '-loglevel', 'error',
                    '-threads', (string)$ffmpegThreads,
                    '-filter_threads', '1',
                    '-filter_complex_threads', '1',
                    '-framerate', sprintf('%.3f', $inputFps),
                    '-i', $seqPattern,
                ];
                $nextIdx2 = 1;
                $voiceIdx2 = null;
                $musicIdx2 = null;
                $capIdx2 = null;
                if ($hasAudio) {
                    $voiceIdx2 = $nextIdx2++;
                    $args2[] = '-i';
                    $args2[] = (string)$effectiveAudioPath;
                }
                if ($hasMusic) {
                    $musicIdx2 = $nextIdx2++;
                    $args2[] = '-i';
                    $args2[] = (string)$musicAbsPath;
                }
                if ($hasCaption) {
                    $capIdx2 = $nextIdx2++;
                    $args2[] = '-i';
                    $args2[] = (string)$captionAbsPath;
                }
                $filters2 = [];
                if ($isStory) {
                    $fgMaxW2 = max(240, $outW - 32);
                    $fgMaxH2 = max(320, $outH - 64);
                    $filters2[] = sprintf('[0:v]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,framerate=fps=24:interp_start=0:interp_end=255:scene=100,split=2[fg20][bg20]', $srcW, $srcH, $srcW, $srcH);
                    $filters2[] = sprintf('[bg20]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,eq=brightness=-0.22[bg2]', $outW, $outH, $outW, $outH);
                    $filters2[] = sprintf('[fg20]scale=%d:%d:force_original_aspect_ratio=decrease:force_divisible_by=2,setsar=1[fg2]', $fgMaxW2, $fgMaxH2);
                    if ($capIdx2 !== null) {
                        $filters2[] = '[bg2][fg2]overlay=(W-w)/2:(H-h)/2[vm2]';
                        $filters2[] = sprintf('[%d:v]setsar=1[ov2]', $capIdx2);
                        $filters2[] = sprintf('[vm2][ov2]overlay=0:H-h-%d:eof_action=repeat,format=yuv420p[vout]', $overlayYOffset);
                    } else {
                        $filters2[] = '[bg2][fg2]overlay=(W-w)/2:(H-h)/2,format=yuv420p[vout]';
                    }
                } else {
                    if ($capIdx2 !== null) {
                        $filters2[] = sprintf('[0:v]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,framerate=fps=24:interp_start=0:interp_end=255:scene=100[vm2]', $outW, $outH, $outW, $outH);
                        $filters2[] = sprintf('[%d:v]setsar=1[ov2]', $capIdx2);
                        $filters2[] = sprintf('[vm2][ov2]overlay=0:H-h-%d:eof_action=repeat,format=yuv420p[vout]', $overlayYOffset);
                    } else {
                        $filters2[] = sprintf('[0:v]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,framerate=fps=24:interp_start=0:interp_end=255:scene=100,format=yuv420p[vout]', $outW, $outH, $outW, $outH);
                    }
                }
                $audioMap2 = null;
                if ($voiceIdx2 !== null && $musicIdx2 !== null) {
                    $filters2[] = sprintf('[%d:a]apad=whole_dur=%s,atrim=0:%s,asetpts=PTS-STARTPTS[va2]', $voiceIdx2, $clipDurStr, $clipDurStr);
                    $filters2[] = sprintf('[%d:a]volume=%s,afade=t=in:st=0:d=0.80,afade=t=out:st=%s:d=0.80,atrim=0:%s,asetpts=PTS-STARTPTS[ma2]', $musicIdx2, $musicMixVol, $fadeOutStart, $clipDurStr);
                    $filters2[] = sprintf('[va2][ma2]amix=inputs=2:duration=first:dropout_transition=2:normalize=0,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $clipDurStr);
                    $audioMap2 = '[aout]';
                } elseif ($voiceIdx2 !== null) {
                    $filters2[] = sprintf('[%d:a]apad=whole_dur=%s,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $voiceIdx2, $clipDurStr, $clipDurStr);
                    $audioMap2 = '[aout]';
                } elseif ($musicIdx2 !== null) {
                    $filters2[] = sprintf('[%d:a]volume=%s,afade=t=in:st=0:d=0.80,afade=t=out:st=%s:d=0.80,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $musicIdx2, $musicMixVol, $fadeOutStart, $clipDurStr);
                    $audioMap2 = '[aout]';
                }
                array_push($args2, '-filter_complex', implode(';', $filters2), '-map', '[vout]');
                if ($audioMap2 !== null) {
                    array_push($args2, '-map', $audioMap2, '-c:a', 'aac', '-profile:a', 'aac_low', '-b:a', '128k', '-ac', '2', '-ar', '44100');
                } else {
                    array_push($args2, '-an');
                }
                array_push(
                    $args2,
                    '-c:v', 'libx264',
                    '-profile:v', 'main',
                    '-level:v', '3.1',
                    '-preset', 'veryfast',
                    '-crf', '22',
                    '-x264-params', 'threads=' . $ffmpegThreads . ':lookahead_threads=1',
                    '-r', '24',
                    '-color_range', 'tv',
                    '-pix_fmt', 'yuv420p',
                    '-t', $clipDurStr,
                    '-movflags', '+faststart',
                    $outputPath
                );
                $ok = $this->runProcessWithTimeout($args2, 30);
            }
        } finally {
            foreach ($createdSeqFiles as $tmpF) {
                @unlink($tmpF);
            }
            foreach ($createdVisemeTemps as $tmpV) {
                @unlink($tmpV);
            }
            if ($normalisedVoicePath !== null && is_file($normalisedVoicePath)) {
                @unlink($normalisedVoicePath);
            }
            if ($musicAbsPath !== null) {
                @unlink($musicAbsPath);
            }
            if ($captionAbsPath !== null) {
                @unlink($captionAbsPath);
            }
        }

        return $ok && is_file($outputPath) && filesize($outputPath) >= 1024;
    }

    /**
     * Compile 2 to 5 ordered gallery/portrait photos into a cohesive 12-20s H.264 Main L3.1 MP4 Memory Reel
     * using lightweight single-still zoompan Ken Burns motion and smooth xfade=transition=fade (never dissolve),
     * Namecheap-safe thread capping, bounded audio mixing, and the unified caption/brand card.
     *
     * @param list<string>         $photoPaths Ordered absolute file paths (2 to 5 photos)
     * @param array<string, mixed> $options
     */
    public function compileMemoryReelMp4(array $photoPaths, ?string $audioPath, string $outputPath, array $options = []): bool
    {
        $ffmpeg = self::resolveFfmpegBinary();
        $validPhotos = array_values(array_filter(
            $photoPaths,
            static fn(string $p): bool => is_file($p) && filesize($p) > 0
        ));
        $photoCount = count($validPhotos);
        if ($ffmpeg === null || $photoCount < self::MEMORY_REEL_MIN_PHOTOS || $photoCount > self::MEMORY_REEL_MAX_PHOTOS) {
            return false;
        }

        $musicBed = self::sanitiseMusicBed((string)($options['music_bed'] ?? 'none'));
        $burnCaptions = (bool)($options['burn_captions'] ?? false);
        $captionText = trim((string)($options['caption_text'] ?? ''));
        $outputFormat = self::sanitiseOutputFormat((string)($options['output_format'] ?? 'portrait'));
        $ffmpegThreads = self::resolveFfmpegThreads();
        $isStory = $outputFormat === 'story_9_16';

        $srcW = FamilyPortraitSynthesisService::TARGET_WIDTH;
        $srcH = FamilyPortraitSynthesisService::TARGET_HEIGHT;
        $outW = $isStory ? self::OUTPUT_FORMATS['story_9_16']['width'] : $srcW;
        $outH = $isStory ? self::OUTPUT_FORMATS['story_9_16']['height'] : $srcH;

        $hasAudio = is_string($audioPath) && $audioPath !== '' && is_file($audioPath) && filesize($audioPath) > 0;
        $normalisedVoicePath = null;
        $effectiveAudioPath = $audioPath;
        if ($hasAudio) {
            $ext = strtolower(pathinfo((string)$audioPath, PATHINFO_EXTENSION));
            if ($ext !== 'wav' || $this->probeAudioDurationSec((string)$audioPath) === null) {
                $normCand = $this->normaliseAudioToWav((string)$audioPath, $outputPath . '_reel_voice_norm.wav');
                if ($normCand !== null) {
                    $normalisedVoicePath = $normCand;
                    $effectiveAudioPath = $normCand;
                }
            }
        }

        $probedAudioDur = $hasAudio ? $this->probeAudioDurationSec((string)$effectiveAudioPath) : null;
        $audioDur = ($probedAudioDur !== null && $probedAudioDur > 0.1) ? $probedAudioDur : 0.0;
        $defaultDurationMap = [
            2 => 12.0,
            3 => 14.0,
            4 => 16.5,
            5 => 19.0,
        ];
        $targetDurationSec = $audioDur > 0.1
            ? max(12.0, min(20.0, round($audioDur + 1.0, 2)))
            : $defaultDurationMap[$photoCount];

        $fps = 24;
        $xfadeDur = 0.65;
        $clipDur = ($targetDurationSec + ($photoCount - 1) * $xfadeDur) / $photoCount;
        $clipFrames = max(48, (int)ceil($clipDur * $fps) + 2);
        $stepOffset = max(0.50, $clipDur - $xfadeDur);
        $clipDurStr = sprintf('%.2f', $targetDurationSec);
        $fadeOutStart = sprintf('%.2f', max(0.30, $targetDurationSec - 0.80));

        $effectiveMusicBed = $musicBed !== 'none' ? $musicBed : ($hasAudio ? 'warm_piano' : 'none');
        $musicMixVol = $musicBed !== 'none' ? ($hasAudio ? '0.12' : '0.45') : '0.06';

        $musicAbsPath = null;
        if ($effectiveMusicBed !== 'none') {
            $musicWav = self::generateAmbientMusicWav($effectiveMusicBed, $targetDurationSec + 0.8);
            if ($musicWav !== null) {
                $musicCandidate = $outputPath . '_reel_bgm.wav';
                if (@file_put_contents($musicCandidate, $musicWav) !== false) {
                    $musicAbsPath = $musicCandidate;
                }
            }
        }
        $hasMusic = $musicAbsPath !== null && is_file($musicAbsPath) && filesize($musicAbsPath) > 0;

        $captionAbsPath = null;
        $overlayPng = ($burnCaptions && $captionText !== '')
            ? self::renderCaptionOverlayPng($captionText, $outW, $isStory ? 196 : 172)
            : self::renderBrandWatermarkPng($outW, 56, self::BRAND_WATERMARK_TEXT, $isStory);
        if ($overlayPng !== null) {
            $capCandidate = $outputPath . '_reel_cap.png';
            if (@file_put_contents($capCandidate, $overlayPng) !== false) {
                $captionAbsPath = $capCandidate;
            }
        }
        $hasCaption = $captionAbsPath !== null && is_file($captionAbsPath) && filesize($captionAbsPath) > 0;
        $overlayYOffset = $isStory ? 32 : 0;

        $ok = false;
        try {
            // Primary lightweight pass: single-still inputs + zoompan Ken Burns + smooth xfade=transition=fade
            /** @var list<string> $args */
            $args = [
                $ffmpeg, '-nostdin', '-y', '-loglevel', 'error',
                '-threads', (string)$ffmpegThreads,
                '-filter_threads', '1',
                '-filter_complex_threads', '1',
            ];
            foreach ($validPhotos as $photoAbs) {
                array_push($args, '-i', $photoAbs);
            }

            $nextIdx = $photoCount;
            $voiceIdx = null;
            $musicIdx = null;
            $capIdx = null;
            if ($hasAudio) {
                $voiceIdx = $nextIdx++;
                array_push($args, '-i', (string)$effectiveAudioPath);
            }
            if ($hasMusic) {
                $musicIdx = $nextIdx++;
                array_push($args, '-i', (string)$musicAbsPath);
            }
            if ($hasCaption) {
                $capIdx = $nextIdx++;
                array_push($args, '-i', (string)$captionAbsPath);
            }

            $filters = [];
            $preW = $srcW * 2;
            $preH = $srcH * 2;
            $maxPanFrame = max(24, $clipFrames - 1);
            for ($i = 0; $i < $photoCount; $i++) {
                $motionIdx = $i % 5;
                if ($motionIdx === 0) {
                    $zpExpr = sprintf(
                        "zoompan=z='1+0.06*(1-cos(min(1,on/%d)*PI))/2':x='iw/2-(iw/zoom/2)':y='ih*0.44-(ih/zoom/2)':d=%d:s=%dx%d:fps=%d",
                        $maxPanFrame,
                        $clipFrames,
                        $srcW,
                        $srcH,
                        $fps
                    );
                } elseif ($motionIdx === 1) {
                    $zpExpr = sprintf(
                        "zoompan=z='1.06-0.06*(1-cos(min(1,on/%d)*PI))/2':x='iw/2-(iw/zoom/2)':y='ih*0.44-(ih/zoom/2)':d=%d:s=%dx%d:fps=%d",
                        $maxPanFrame,
                        $clipFrames,
                        $srcW,
                        $srcH,
                        $fps
                    );
                } elseif ($motionIdx === 2) {
                    $zpExpr = sprintf(
                        "zoompan=z='1.06':x='(iw-iw/zoom)*min(1,on/%d)':y='ih*0.44-(ih/zoom/2)':d=%d:s=%dx%d:fps=%d",
                        $maxPanFrame,
                        $clipFrames,
                        $srcW,
                        $srcH,
                        $fps
                    );
                } elseif ($motionIdx === 3) {
                    $zpExpr = sprintf(
                        "zoompan=z='1.06':x='(iw-iw/zoom)*(1-min(1,on/%d))':y='ih*0.44-(ih/zoom/2)':d=%d:s=%dx%d:fps=%d",
                        $maxPanFrame,
                        $clipFrames,
                        $srcW,
                        $srcH,
                        $fps
                    );
                } else {
                    $zpExpr = sprintf(
                        "zoompan=z='1.01+0.06*(1-cos(min(1,on/%d)*PI))/2':x='iw/2-(iw/zoom/2)':y='ih*0.42-(ih/zoom/2)':d=%d:s=%dx%d:fps=%d",
                        $maxPanFrame,
                        $clipFrames,
                        $srcW,
                        $srcH,
                        $fps
                    );
                }

                $filters[] = sprintf(
                    '[%d:v]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,%s,setsar=1,fps=%d,format=yuv420p,setpts=PTS-STARTPTS[v%d]',
                    $i,
                    $preW,
                    $preH,
                    $preW,
                    $preH,
                    $zpExpr,
                    $fps,
                    $i
                );
            }

            $prev = '[v0]';
            for ($i = 1; $i < $photoCount; $i++) {
                $outTag = ($i === $photoCount - 1) ? '[vxf]' : sprintf('[xf%d]', $i);
                $offset = $i * $stepOffset;
                $filters[] = sprintf(
                    '%s[v%d]xfade=transition=fade:duration=%.3f:offset=%.3f%s',
                    $prev,
                    $i,
                    $xfadeDur,
                    max(0.20, $offset),
                    $outTag
                );
                $prev = $outTag;
            }

            if ($isStory) {
                $fgMaxW = max(240, $outW - 32);
                $fgMaxH = max(320, $outH - 64);
                $filters[] = '[vxf]split=2[sfg0][sbg0]';
                $filters[] = sprintf('[sbg0]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,boxblur=28:5,eq=brightness=-0.22:saturation=1.22[sbg]', $outW, $outH, $outW, $outH);
                $filters[] = sprintf('[sfg0]scale=%d:%d:force_original_aspect_ratio=decrease:force_divisible_by=2,setsar=1,format=rgba,pad=iw+4:ih+4:2:2:color=0xf59e0b@0.55[sfg]', $fgMaxW, $fgMaxH);
                $storyCompose = '[sbg][sfg]overlay=(W-w)/2:if(gt(H-h\\,120)\\,(H-h)/2-24\\,(H-h)/2),eq=contrast=1.02:saturation=1.04,fade=t=in:st=0:d=0.25';
                if ($capIdx !== null) {
                    $filters[] = $storyCompose . '[vst]';
                    $filters[] = sprintf('[%d:v]setsar=1[ov]', $capIdx);
                    $filters[] = sprintf('[vst][ov]overlay=0:H-h-%d:eof_action=repeat,scale=out_range=tv,format=yuv420p[vout]', $overlayYOffset);
                } else {
                    $filters[] = $storyCompose . ',scale=out_range=tv,format=yuv420p[vout]';
                }
            } else {
                $baseChain = '[vxf]vignette=PI/6,eq=contrast=1.02:saturation=1.04,fade=t=in:st=0:d=0.25';
                if ($capIdx !== null) {
                    $filters[] = $baseChain . '[vbase]';
                    $filters[] = sprintf('[%d:v]setsar=1[ov]', $capIdx);
                    $filters[] = sprintf('[vbase][ov]overlay=0:H-h-%d:eof_action=repeat,scale=out_range=tv,format=yuv420p[vout]', $overlayYOffset);
                } else {
                    $filters[] = $baseChain . ',scale=out_range=tv,format=yuv420p[vout]';
                }
            }

            $audioMap = null;
            if ($voiceIdx !== null && $musicIdx !== null) {
                $filters[] = sprintf('[%d:a]apad=whole_dur=%s,atrim=0:%s,asetpts=PTS-STARTPTS[va]', $voiceIdx, $clipDurStr, $clipDurStr);
                $filters[] = sprintf('[%d:a]volume=%s,afade=t=in:st=0:d=0.80,afade=t=out:st=%s:d=0.80,atrim=0:%s,asetpts=PTS-STARTPTS[ma]', $musicIdx, $musicMixVol, $fadeOutStart, $clipDurStr);
                $filters[] = sprintf('[va][ma]amix=inputs=2:duration=first:dropout_transition=2:normalize=0,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $clipDurStr);
                $audioMap = '[aout]';
            } elseif ($voiceIdx !== null) {
                $filters[] = sprintf('[%d:a]apad=whole_dur=%s,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $voiceIdx, $clipDurStr, $clipDurStr);
                $audioMap = '[aout]';
            } elseif ($musicIdx !== null) {
                $filters[] = sprintf('[%d:a]volume=%s,afade=t=in:st=0:d=0.80,afade=t=out:st=%s:d=0.80,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $musicIdx, $musicMixVol, $fadeOutStart, $clipDurStr);
                $audioMap = '[aout]';
            }

            array_push($args, '-filter_complex', implode(';', $filters), '-map', '[vout]');
            array_push(
                $args,
                '-c:v', 'libx264',
                '-profile:v', 'main',
                '-level:v', '3.1',
                '-preset', 'veryfast',
                '-crf', '20',
                '-x264-params', 'threads=' . $ffmpegThreads . ':lookahead_threads=1',
                '-r', (string)$fps,
                '-color_range', 'tv',
                '-pix_fmt', 'yuv420p'
            );
            if ($audioMap !== null) {
                array_push($args, '-map', $audioMap, '-c:a', 'aac', '-profile:a', 'aac_low', '-b:a', '128k', '-ac', '2', '-ar', '44100');
            } else {
                array_push($args, '-an');
            }
            array_push($args, '-t', $clipDurStr, '-movflags', '+faststart', $outputPath);
            $ok = $this->runProcessWithTimeout($args, 60);

            if (!$ok || !is_file($outputPath) || filesize($outputPath) < 1024) {
                // Lightweight fallback pass without zoompan using -loop 1 + smooth xfade=transition=fade
                /** @var list<string> $argsFb */
                $argsFb = [
                    $ffmpeg, '-nostdin', '-y', '-loglevel', 'error',
                    '-threads', (string)$ffmpegThreads,
                    '-filter_threads', '1',
                    '-filter_complex_threads', '1',
                ];
                $loopSec = sprintf('%.3f', $clipDur + 0.35);
                foreach ($validPhotos as $photoAbs) {
                    array_push($argsFb, '-loop', '1', '-t', $loopSec, '-i', $photoAbs);
                }
                $nextIdx2 = $photoCount;
                $voiceIdx2 = null;
                $musicIdx2 = null;
                $capIdx2 = null;
                if ($hasAudio) {
                    $voiceIdx2 = $nextIdx2++;
                    array_push($argsFb, '-i', (string)$effectiveAudioPath);
                }
                if ($hasMusic) {
                    $musicIdx2 = $nextIdx2++;
                    array_push($argsFb, '-i', (string)$musicAbsPath);
                }
                if ($hasCaption) {
                    $capIdx2 = $nextIdx2++;
                    array_push($argsFb, '-i', (string)$captionAbsPath);
                }

                $filters2 = [];
                for ($i = 0; $i < $photoCount; $i++) {
                    $filters2[] = sprintf(
                        '[%d:v]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,setsar=1,fps=%d,format=yuv420p,setpts=PTS-STARTPTS[v%d]',
                        $i,
                        $outW,
                        $outH,
                        $outW,
                        $outH,
                        $fps,
                        $i
                    );
                }
                $prev2 = '[v0]';
                for ($i = 1; $i < $photoCount; $i++) {
                    $outTag2 = ($i === $photoCount - 1) ? '[vxf]' : sprintf('[xf%d]', $i);
                    $filters2[] = sprintf(
                        '%s[v%d]xfade=transition=fade:duration=%.3f:offset=%.3f%s',
                        $prev2,
                        $i,
                        $xfadeDur,
                        max(0.20, $i * $stepOffset),
                        $outTag2
                    );
                    $prev2 = $outTag2;
                }
                if ($capIdx2 !== null) {
                    $filters2[] = sprintf('[%d:v]setsar=1[ov]', $capIdx2);
                    $filters2[] = sprintf('[vxf][ov]overlay=0:H-h-%d:eof_action=repeat,scale=out_range=tv,format=yuv420p[vout]', $overlayYOffset);
                } else {
                    $filters2[] = '[vxf]scale=out_range=tv,format=yuv420p[vout]';
                }
                $audioMap2 = null;
                if ($voiceIdx2 !== null && $musicIdx2 !== null) {
                    $filters2[] = sprintf('[%d:a]apad=whole_dur=%s,atrim=0:%s,asetpts=PTS-STARTPTS[va2]', $voiceIdx2, $clipDurStr, $clipDurStr);
                    $filters2[] = sprintf('[%d:a]volume=%s,afade=t=in:st=0:d=0.80,afade=t=out:st=%s:d=0.80,atrim=0:%s,asetpts=PTS-STARTPTS[ma2]', $musicIdx2, $musicMixVol, $fadeOutStart, $clipDurStr);
                    $filters2[] = sprintf('[va2][ma2]amix=inputs=2:duration=first:dropout_transition=2:normalize=0,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $clipDurStr);
                    $audioMap2 = '[aout]';
                } elseif ($voiceIdx2 !== null) {
                    $filters2[] = sprintf('[%d:a]apad=whole_dur=%s,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $voiceIdx2, $clipDurStr, $clipDurStr);
                    $audioMap2 = '[aout]';
                } elseif ($musicIdx2 !== null) {
                    $filters2[] = sprintf('[%d:a]volume=%s,afade=t=in:st=0:d=0.80,afade=t=out:st=%s:d=0.80,atrim=0:%s,asetpts=PTS-STARTPTS[aout]', $musicIdx2, $musicMixVol, $fadeOutStart, $clipDurStr);
                    $audioMap2 = '[aout]';
                }

                array_push($argsFb, '-filter_complex', implode(';', $filters2), '-map', '[vout]');
                if ($audioMap2 !== null) {
                    array_push($argsFb, '-map', $audioMap2, '-c:a', 'aac', '-profile:a', 'aac_low', '-b:a', '128k', '-ac', '2', '-ar', '44100');
                } else {
                    array_push($argsFb, '-an');
                }
                array_push(
                    $argsFb,
                    '-c:v', 'libx264',
                    '-profile:v', 'main',
                    '-level:v', '3.1',
                    '-preset', 'veryfast',
                    '-crf', '22',
                    '-x264-params', 'threads=' . $ffmpegThreads . ':lookahead_threads=1',
                    '-r', (string)$fps,
                    '-color_range', 'tv',
                    '-pix_fmt', 'yuv420p',
                    '-t', $clipDurStr,
                    '-movflags', '+faststart',
                    $outputPath
                );
                $ok = $this->runProcessWithTimeout($argsFb, 45);
            }
        } finally {
            if ($normalisedVoicePath !== null && is_file($normalisedVoicePath)) {
                @unlink($normalisedVoicePath);
            }
            if ($musicAbsPath !== null) {
                @unlink($musicAbsPath);
            }
            if ($captionAbsPath !== null) {
                @unlink($captionAbsPath);
            }
        }

        return $ok && is_file($outputPath) && filesize($outputPath) >= 1024;
    }

    /**
     * Analyze any voice audio file (Gemini TTS WAV or uploaded WAV/WebM/MP3/M4A/OGG) at exact video framerate
     * into a smoothed per-frame RMS + ZCR + low/high energy viseme timeline.
     *
     * @return array<string, mixed>|null
     */
    public function analyzeAudioVisemeTimeline(
        string $audioPath,
        ?float $targetDurationSec = null,
        float $fps = PcmVisemeAnalyzer::DEFAULT_FPS
    ): ?array {
        if (!is_file($audioPath) || filesize($audioPath) <= 0) {
            return null;
        }

        // Fast pure-PHP path for uncompressed 16-bit RIFF/WAVE (Gemini TTS 24kHz WAV or user WAV)
        $ext = strtolower(pathinfo($audioPath, PATHINFO_EXTENSION));
        if ($ext === 'wav') {
            $raw = @file_get_contents($audioPath);
            if (is_string($raw) && strlen($raw) >= 48) {
                $parsed = PcmVisemeAnalyzer::analyzeWavBytes($raw, $fps, $targetDurationSec);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }

        // Decode non-WAV or compressed audio to 24kHz mono 16-bit PCM via FFmpeg
        $pcm24k = $this->extractMonoPcm($audioPath, 24000);
        if ($pcm24k !== null && strlen($pcm24k) >= 64) {
            $resolvedTargetDur = $targetDurationSec;
            if ($resolvedTargetDur === null) {
                $pcmDur = (strlen($pcm24k) / 2) / 24000.0;
                $resolvedTargetDur = max(2.5, min(30.0, round($pcmDur + 0.6, 2)));
            }
            return PcmVisemeAnalyzer::analyzePcm($pcm24k, 24000, $fps, $resolvedTargetDur);
        }

        // Pure-PHP WAV fallback even if file extension was omitted
        $raw = @file_get_contents($audioPath);
        if (is_string($raw) && strlen($raw) >= 48) {
            return PcmVisemeAnalyzer::analyzeWavBytes($raw, $fps, $targetDurationSec);
        }

        return null;
    }

    /**
     * Create a 50/50 GD alpha-blended intermediate frame for smooth 2-frame attack / 3-frame release transitions.
     */
    private function createHalfBlendJpeg(string $pathA, string $pathB, string $destPath, int $pctB = 50): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagecopymerge') || !function_exists('imagejpeg')) {
            return null;
        }
        $bytesA = @file_get_contents($pathA);
        $bytesB = @file_get_contents($pathB);
        if (!is_string($bytesA) || !is_string($bytesB) || $bytesA === '' || $bytesB === '') {
            return null;
        }
        $imgA = @imagecreatefromstring($bytesA);
        $imgB = @imagecreatefromstring($bytesB);
        if (!$imgA instanceof \GdImage || !$imgB instanceof \GdImage) {
            if ($imgA instanceof \GdImage) {
                imagedestroy($imgA);
            }
            if ($imgB instanceof \GdImage) {
                imagedestroy($imgB);
            }
            return null;
        }

        $wA = imagesx($imgA);
        $hA = imagesy($imgA);
        $wB = imagesx($imgB);
        $hB = imagesy($imgB);

        if ($wA !== $wB || $hA !== $hB) {
            $resizedB = imagecreatetruecolor($wA, $hA);
            if ($resizedB instanceof \GdImage) {
                imagecopyresampled($resizedB, $imgB, 0, 0, 0, 0, $wA, $hA, $wB, $hB);
                imagedestroy($imgB);
                $imgB = $resizedB;
            }
        }

        $pct = max(1, min(99, $pctB));
        @imagecopymerge($imgA, $imgB, 0, 0, 0, 0, $wA, $hA, $pct);
        $written = @imagejpeg($imgA, $destPath, 90);
        imagedestroy($imgA);
        imagedestroy($imgB);

        return ($written && is_file($destPath) && filesize($destPath) > 256) ? $destPath : null;
    }

    /**
     * Map real audio energy envelope & zero-crossing rate into closed/open/spread/round lip-sync frames
     * (5 fps compatibility view backed by the 30 fps PcmVisemeAnalyzer).
     *
     * @param list<string> $validFrames
     * @return array{sequence: list<string>, input_fps: float}|null
     */
    public function buildAudioDrivenVisemeSequence(array $validFrames, string $audioPath, float $targetDurationSec): ?array
    {
        $n = count($validFrames);
        if ($n < 3 || !is_file($audioPath) || filesize($audioPath) <= 0) {
            return null;
        }

        $analysis = $this->analyzeAudioVisemeTimeline($audioPath, $targetDurationSec, PcmVisemeAnalyzer::DEFAULT_FPS);
        if ($analysis === null || empty($analysis['has_speech']) || empty($analysis['frames'])) {
            return null;
        }

        $inputFps = 5.0; // 200ms buckets for legacy fallback sequence
        $numBuckets = max(4, min(150, (int)ceil($targetDurationSec * $inputFps)));
        $srcFps = (float)$analysis['fps'];
        $frames = $analysis['frames'];
        $totalFrames = count($frames);

        $ooIdx = $n >= 4 ? 3 : 1;
        $eeIdx = min(2, $n - 1);
        $sequence = [];

        for ($b = 0; $b < $numBuckets; $b++) {
            $tMid = ($b + 0.5) / $inputFps;
            $fIdx = min($totalFrames - 1, max(0, (int)round($tMid * $srcFps)));
            $fr = $frames[$fIdx];
            $viseme = (string)$fr['viseme'];
            if ($viseme === PcmVisemeAnalyzer::VISEME_CLOSED) {
                $sequence[] = $validFrames[0];
            } elseif ($viseme === PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD) {
                $sequence[] = $validFrames[$eeIdx];
            } elseif ($n >= 4 && (float)$fr['rms'] < 0.72 && (float)$fr['high_share'] < 0.14) {
                $sequence[] = $validFrames[$ooIdx];
            } else {
                $sequence[] = $validFrames[1];
            }
        }
        $sequence[] = $validFrames[0];
        $sequence[] = $validFrames[0];

        return ['sequence' => $sequence, 'input_fps' => $inputFps];
    }

    /**
     * Extract mono 16-bit PCM bytes at target sample rate from any WAV/MP3/WebM/M4A file (with pure-PHP WAV fallback).
     */
    private function extractMonoPcm(string $audioPath, int $targetSampleRate = 24000): ?string
    {
        $safeRate = max(8000, min(48000, $targetSampleRate));
        $ffmpeg = self::resolveFfmpegBinary();
        if ($ffmpeg !== null) {
            $tmpPcm = @tempnam(sys_get_temp_dir(), 'lm_pcm_');
            if (is_string($tmpPcm)) {
                $args = [$ffmpeg, '-nostdin', '-y', '-loglevel', 'error', '-threads', '1', '-filter_threads', '1', '-i', $audioPath, '-t', '30', '-ac', '1', '-ar', (string)$safeRate, '-f', 's16le', $tmpPcm];
                $ok = $this->runProcessWithTimeout($args, 10);
                $bytes = $ok ? @file_get_contents($tmpPcm) : false;
                @unlink($tmpPcm);
                if (is_string($bytes) && strlen($bytes) >= 64) {
                    return $bytes;
                }
            }
        }

        // Pure-PHP RIFF/WAVE fallback for mono/stereo 16-bit PCM
        $raw = @file_get_contents($audioPath);
        if (!is_string($raw) || strlen($raw) < 48) {
            return null;
        }
        $parsed = PcmVisemeAnalyzer::parseWavToMono16BitPcm($raw);
        if ($parsed === null) {
            return null;
        }
        $pcmRaw = $parsed['pcm'];
        $srcRate = $parsed['sample_rate'];
        if ($srcRate === $safeRate) {
            return $pcmRaw;
        }
        $stride = max(1, (int)round($srcRate / $safeRate));
        if ($stride === 1) {
            return $pcmRaw;
        }
        $out = '';
        $stepBytes = $stride * 2;
        $limit = strlen($pcmRaw) - 2;
        for ($p = 0; $p <= $limit; $p += $stepBytes) {
            $out .= substr($pcmRaw, $p, 2);
        }
        return $out;
    }

    /**
     * Build a preset-aware keyframe sequence with real audio lip-sync & sustained multi-beat gesture arcs.
     *
     * @param list<string> $validFrames
     * @return array{sequence: list<string>, input_fps: float}
     */
    private function buildChoreographySequence(array $validFrames, string $preset, bool $hasAudio, float $targetDurationSec, ?string $audioPath = null, bool $groupPhoto = false): array
    {
        $n = count($validFrames);

        if ($preset === 'talk_tribute' && $n >= 3) {
            if ($hasAudio && $audioPath !== null) {
                $driven = $this->buildAudioDrivenVisemeSequence($validFrames, $audioPath, $targetDurationSec);
                if ($driven !== null) {
                    return $driven;
                }
            }
            $visemePool = $n >= 4
                ? [$validFrames[1], $validFrames[2], $validFrames[3], $validFrames[2], $validFrames[1], $validFrames[3]]
                : [$validFrames[1], $validFrames[2], $validFrames[1], $validFrames[2]];
            $inputFps = 2.4;
            $neededIntervals = max(count($visemePool) + 2, (int)ceil($targetDurationSec * $inputFps));
            $sequence = [$validFrames[0]];
            for ($i = 0; $i < $neededIntervals - 2; $i++) {
                $sequence[] = $visemePool[$i % count($visemePool)];
            }
            $sequence[] = $validFrames[1];
            $sequence[] = $validFrames[0];
            $sequence[] = $validFrames[0];
            return ['sequence' => $sequence, 'input_fps' => $inputFps];
        }

        if ((self::isGroupPreset($preset) || $preset === 'vintage_heirloom' || ($groupPhoto && $preset !== 'talk_tribute')) && $n >= 2) {
            $middleArc = array_slice($validFrames, 1, min(7, $n - 1));
            $loops = $hasAudio && $targetDurationSec > 6.5 ? max(1, (int)ceil($targetDurationSec / 5.4)) : 1;
            $sequence = [$validFrames[0]];
            for ($l = 0; $l < $loops; $l++) {
                foreach ($middleArc as $frame) {
                    $sequence[] = $frame;
                }
            }
            $sequence[] = $validFrames[0];
            $effectiveIntervals = max(2, count($sequence) - 1);
            $inputFps = max(0.75, min(2.0, $effectiveIntervals / max(3.6, $targetDurationSec)));

            return ['sequence' => $sequence, 'input_fps' => $inputFps];
        }

        if ($n >= 4) {
            $middleArc = match ($preset) {
                'wave_gesture'      => [$validFrames[1], $validFrames[2], $validFrames[1], $validFrames[2], $validFrames[1], $validFrames[2], $validFrames[3], $validFrames[3]],
                'warm_smile'        => [$validFrames[1], $validFrames[2], $validFrames[2], $validFrames[3], $validFrames[3], $validFrames[2], $validFrames[2]],
                'joyful_laugh'      => [$validFrames[1], $validFrames[2], $validFrames[1], $validFrames[2], $validFrames[2], $validFrames[3], $validFrames[3], $validFrames[1]],
                'loving_blessing'   => [$validFrames[1], $validFrames[2], $validFrames[2], $validFrames[3], $validFrames[3], $validFrames[2], $validFrames[1]],
                'group_celebration' => [$validFrames[1], $validFrames[2], $validFrames[2], $validFrames[1], $validFrames[2], $validFrames[3], $validFrames[3], $validFrames[2]],
                'warm_embrace'      => [$validFrames[1], $validFrames[2], $validFrames[2], $validFrames[3], $validFrames[3], $validFrames[2], $validFrames[1]],
                'celebrate_kiss'    => [$validFrames[1], $validFrames[2], $validFrames[2], $validFrames[1], $validFrames[2], $validFrames[3], $validFrames[3], $validFrames[1]],
                'loving_gaze'       => [$validFrames[1], $validFrames[2], $validFrames[2], $validFrames[3], $validFrames[3], $validFrames[2], $validFrames[1]],
                default             => [$validFrames[1], $validFrames[2], $validFrames[2], $validFrames[3], $validFrames[3], $validFrames[2], $validFrames[1]],
            };
        } elseif ($n === 3) {
            $middleArc = [$validFrames[1], $validFrames[2], $validFrames[1], $validFrames[2], $validFrames[2]];
        } else {
            $middleArc = [$validFrames[1], $validFrames[1], $validFrames[1]];
        }

        $loops = $hasAudio && $targetDurationSec > 6.5 ? max(1, (int)ceil($targetDurationSec / 6.2)) : 1;
        $sequence = [$validFrames[0]];
        for ($l = 0; $l < $loops; $l++) {
            foreach ($middleArc as $frame) {
                $sequence[] = $frame;
            }
        }
        $sequence[] = $validFrames[0];
        // Trailing duplicate tail frame ensures clean end-of-clip hold
        $sequence[] = $validFrames[0];

        $effectiveIntervals = max(2, count($sequence) - 2);
        $inputFps = max(0.85, min(2.4, $effectiveIntervals / max(3.6, $targetDurationSec)));

        return ['sequence' => $sequence, 'input_fps' => $inputFps];
    }

    /**
     * Normalise any supported portrait source (JPEG/PNG/WEBP/GIF or SVG with embedded raster data URI),
     * apply EXIF orientation, and cover-crop with upper-third portrait bias into 512x576 JPEG.
     */
    public function normaliseSourcePortrait(string $rawBytes): string
    {
        return $this->normaliseSourceImage($rawBytes, false)['jpeg'];
    }

    /**
     * Normalise a portrait or wide group photo cleanly.
     * - Solo mode ($groupPhoto === false): cover-crops with upper-third bias to 512x576.
     * - Group mode ($groupPhoto === true): preserves the FULL natural aspect ratio (up to 768px wide/tall,
     *   even-aligned to 16px) so nobody standing on the left or right edge of a family group photo is ever cropped out.
     *
     * @return array{jpeg: string, width: int, height: int}
     */
    public function normaliseSourceImage(string $rawBytes, bool $groupPhoto = false): array
    {
        if (strlen($rawBytes) > FamilyPortraitSynthesisService::MAX_RAW_BYTES) {
            throw new InvalidArgumentException('Image exceeds maximum 4 MB size limit.');
        }

        // If SVG contains an embedded raster portrait (e.g. Living Profile SVG avatar), extract raster bytes
        if (stripos($rawBytes, '<svg') !== false) {
            if (preg_match('/href=["\']data:image\/(?:png|jpeg|jpg|webp|heic|heif);base64,([A-Za-z0-9+\/=\r\n]+)["\']/i', $rawBytes, $m) === 1) {
                $decoded = base64_decode($m[1], true);
                if (is_string($decoded) && strlen($decoded) >= 64) {
                    $rawBytes = $decoded;
                }
            }
        }

        $rawBytes = FamilyPortraitSynthesisService::transcodeHeicToJpegIfNeeded($rawBytes);
        FamilyPortraitSynthesisService::assertSafeImageDimensions($rawBytes);

        $src = @imagecreatefromstring($rawBytes);
        if (!$src instanceof \GdImage) {
            throw new InvalidArgumentException('Unsupported or corrupted portrait image format.');
        }

        // Honour EXIF orientation on JPEG mobile photos
        if (function_exists('exif_read_data') && str_starts_with($rawBytes, "\xFF\xD8")) {
            $tmpExif = @tempnam(sys_get_temp_dir(), 'lm_exif_');
            if (is_string($tmpExif)) {
                @file_put_contents($tmpExif, $rawBytes);
                $exif = @exif_read_data($tmpExif);
                @unlink($tmpExif);
                $orientation = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;
                $rotated = match ($orientation) {
                    3       => @imagerotate($src, 180, 0),
                    6       => @imagerotate($src, -90, 0),
                    8       => @imagerotate($src, 90, 0),
                    default => false,
                };
                if ($rotated instanceof \GdImage) {
                    imagedestroy($src);
                    $src = $rotated;
                }
            }
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        if ($srcW < 16 || $srcH < 16) {
            imagedestroy($src);
            throw new InvalidArgumentException('Image dimensions are too small.');
        }

        if ($groupPhoto) {
            $srcAspect = $srcW / $srcH;
            if ($srcAspect >= 1.0) {
                $targetW = 768;
                $targetH = max(320, min(768, (int)(round(($targetW / $srcAspect) / 16) * 16)));
            } else {
                $targetH = 640;
                $targetW = max(320, min(768, (int)(round(($targetH * $srcAspect) / 16) * 16)));
            }
        } else {
            $targetW = FamilyPortraitSynthesisService::TARGET_WIDTH;
            $targetH = FamilyPortraitSynthesisService::TARGET_HEIGHT;
        }

        $dst = imagecreatetruecolor($targetW, $targetH);
        if (!$dst instanceof \GdImage) {
            imagedestroy($src);
            throw new InvalidArgumentException('Unable to allocate portrait canvas.');
        }

        $srcAspect = $srcW / $srcH;
        $dstAspect = $targetW / $targetH;
        if ($srcAspect > $dstAspect) {
            $cropH = $srcH;
            $cropW = (int)round($srcH * $dstAspect);
            $cropX = (int)round(($srcW - $cropW) / 2);
            $cropY = 0;
        } else {
            $cropW = $srcW;
            $cropH = (int)round($srcW / $dstAspect);
            $cropX = 0;
            // Upper-third bias (0.25) so faces/heads are never cropped out on tall portraits
            $cropY = (int)round(($srcH - $cropH) * 0.25);
        }

        imagecopyresampled($dst, $src, 0, 0, $cropX, $cropY, $targetW, $targetH, $cropW, $cropH);
        imagedestroy($src);

        ob_start();
        imagejpeg($dst, null, 92);
        $jpeg = (string)ob_get_clean();
        imagedestroy($dst);

        return ['jpeg' => $jpeg, 'width' => $targetW, 'height' => $targetH];
    }

    /**
     * Normalise raw image bytes to exact target width x height JPEG (cover-crop centred).
     */
    private function normaliseImageToDimensions(string $rawBytes, int $targetW, int $targetH): string
    {
        if ($targetW < 1 || $targetH < 1) {
            throw new InvalidArgumentException('Invalid target keyframe dimensions.');
        }
        if (strlen($rawBytes) > FamilyPortraitSynthesisService::MAX_RAW_BYTES) {
            throw new InvalidArgumentException('Generated keyframe exceeds size limit.');
        }
        FamilyPortraitSynthesisService::assertSafeImageDimensions($rawBytes);
        $src = @imagecreatefromstring($rawBytes);
        if (!$src instanceof \GdImage) {
            throw new InvalidArgumentException('Unsupported generated keyframe format.');
        }
        $srcW = imagesx($src);
        $srcH = imagesy($src);
        if ($srcW < 16 || $srcH < 16) {
            imagedestroy($src);
            throw new InvalidArgumentException('Generated keyframe dimensions too small.');
        }

        $dst = imagecreatetruecolor($targetW, $targetH);
        if (!$dst instanceof \GdImage) {
            imagedestroy($src);
            throw new InvalidArgumentException('Unable to allocate keyframe canvas.');
        }

        $srcAspect = $srcW / $srcH;
        $dstAspect = $targetW / $targetH;
        if ($srcAspect > $dstAspect) {
            $cropH = $srcH;
            $cropW = (int)round($srcH * $dstAspect);
            $cropX = (int)round(($srcW - $cropW) / 2);
            $cropY = 0;
        } else {
            $cropW = $srcW;
            $cropH = (int)round($srcW / $dstAspect);
            $cropX = 0;
            $cropY = (int)round(($srcH - $cropH) * 0.25);
        }

        imagecopyresampled($dst, $src, 0, 0, $cropX, $cropY, $targetW, $targetH, $cropW, $cropH);
        imagedestroy($src);

        ob_start();
        imagejpeg($dst, null, 90);
        $jpeg = (string)ob_get_clean();
        imagedestroy($dst);

        return $jpeg;
    }

    /**
     * Start a Living Motion Photo-to-Video generation job.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function startGeneration(PDO $pdo, string $userId, string $famCode, array $payload): array
    {
        $this->ensureSchema($pdo);

        $imageSource = (string)($payload['image_source'] ?? '');
        $preset = self::sanitisePreset((string)($payload['motion_preset'] ?? 'warm_smile'));
        $groupPhoto = (bool)($payload['group_photo'] ?? false) || self::isGroupPreset($preset);
        $outputFormat = self::sanitiseOutputFormat((string)($payload['output_format'] ?? 'portrait'));
        $customPrompt = trim(strip_tags((string)($payload['custom_prompt'] ?? '')));
        $customPrompt = mb_substr(preg_replace('/\s+/', ' ', $customPrompt) ?? '', 0, 160);
        $tributeText = trim(strip_tags((string)($payload['tribute_text'] ?? '')));
        $tributeText = mb_substr(preg_replace('/\s+/', ' ', $tributeText) ?? '', 0, 500);
        $voiceName = self::sanitiseVoice((string)($payload['voice_name'] ?? 'Kore'));
        $audioBase64 = trim((string)($payload['audio_base64'] ?? ''));
        $forceLocal = (bool)($payload['force_local'] ?? false);
        $restoreVintage = (bool)($payload['restore_vintage'] ?? false);
        $cinematicPolish = array_key_exists('cinematic_polish', $payload) ? (bool)$payload['cinematic_polish'] : true;
        $burnCaptions = array_key_exists('burn_captions', $payload) ? (bool)$payload['burn_captions'] : ($tributeText !== '');
        $musicBed = self::sanitiseMusicBed((string)($payload['music_bed'] ?? 'none'));
        $rawFaceBoxes = !empty($payload['detected_faces_json'])
            ? $payload['detected_faces_json']
            : ($payload['face_boxes'] ?? []);
        $faceBoxes = GroupFaceTileCompositor::sanitiseFaceBoxes($rawFaceBoxes);
        $faceBoxesHash = $faceBoxes !== [] ? sha1((string)json_encode($faceBoxes)) : '';

        $rawImageBytes = $this->loadAndPrepareRawImageBytes($imageSource);
        $normSource = $this->normaliseSourceImage($rawImageBytes, $groupPhoto);
        $sourceJpeg = $normSource['jpeg'];
        $sourceW = $normSource['width'];
        $sourceH = $normSource['height'];

        $outW = ($outputFormat === 'story_9_16') ? self::OUTPUT_FORMATS['story_9_16']['width'] : $sourceW;
        $outH = ($outputFormat === 'story_9_16') ? self::OUTPUT_FORMATS['story_9_16']['height'] : $sourceH;
        $aspectRatioLabel = ($outputFormat === 'story_9_16')
            ? '9:16'
            : ($groupPhoto ? sprintf('%d:%d', $sourceW, $sourceH) : self::OUTPUT_FORMATS['portrait']['aspect']);

        // Validate optional uploaded/recorded audio bytes
        $uploadedAudio = $this->decodeOptionalAudio($audioBase64);
        $audioHash = $uploadedAudio !== null ? sha1($uploadedAudio['bytes']) : '';

        $caps = $this->detectActiveProvider();
        $activeProvider = $forceLocal ? 'deterministic_local' : $caps['provider'];

        // Server-side multi-face fallback (Gemini Vision + deterministic spatial skin/contrast detector)
        // whenever group_photo / group_celebration / warm_embrace arrives without >=2 client MediaPipe boxes
        if (count($faceBoxes) < 2 && ($groupPhoto || $preset === 'group_celebration' || $preset === 'warm_embrace')) {
            $detectedFaces = $this->resolveGroupFaceBoxes($sourceJpeg, $faceBoxes, !$forceLocal && $caps['tier'] !== 1);
            if (count($detectedFaces) >= 2) {
                $faceBoxes = $detectedFaces;
                $faceBoxesHash = sha1((string)json_encode($faceBoxes));
            }
        }

        // Keyframe reuse key intentionally omits output_format so portrait -> 9:16 Story export reuses facial frames in ~2s
        $tilesEligible = ($groupPhoto || count($faceBoxes) >= 2)
            && $preset !== 'talk_tribute'
            && GroupFaceTileCompositor::canCompositeGroupFaceTiles($faceBoxes, $sourceW, $sourceH);
        $isMultiPerson = $groupPhoto || count($faceBoxes) >= 2;
        $kfVersion = $preset === 'talk_tribute'
            ? 'kf_v5_viseme3'
            : ($tilesEligible
                ? 'kf_v11_voronoi_gaussian_group_tiles'
                : (($isMultiPerson || $preset === 'group_celebration' || $preset === 'warm_embrace') ? 'kf_v11_zero_ghost_face_lock' : 'kf_v4'));
        $kfCacheKey = hash('sha256', implode('|', [
            $kfVersion,
            sha1($sourceJpeg),
            $preset,
            $customPrompt,
            $restoreVintage ? 'r1' : 'r0',
            $groupPhoto ? 'g1' : 'g0',
            $faceBoxesHash,
        ]));

        $cacheKey = hash('sha256', implode('|', [
            self::CHOREO_CACHE_VERSION,
            sha1($sourceJpeg),
            $activeProvider,
            $preset,
            $customPrompt,
            $tributeText,
            $voiceName,
            $audioHash,
            $restoreVintage ? 'r1' : 'r0',
            $cinematicPolish ? 'c1' : 'c0',
            ($burnCaptions && $tributeText !== '') ? 'b1' : 'b0',
            $musicBed,
            $outputFormat,
            $groupPhoto ? 'g1' : 'g0',
            $faceBoxesHash,
        ]));

        // Return valid cached completed job for this user & family if files still exist
        // (If FFmpeg is now available, skip stale keyframes-only rows that have empty video_url)
        $ffmpegReady = self::resolveFfmpegBinary() !== null;
        $cacheStmt = $pdo->prepare(
            'SELECT * FROM family_living_motion_jobs WHERE user_id = ? AND fam_code = ? AND cache_key = ? AND status = ? ORDER BY id DESC LIMIT 1'
        );
        $cacheStmt->execute([$userId, $famCode, $cacheKey, 'completed']);
        $cachedRow = $cacheStmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($cachedRow) && $this->jobAssetsExist($cachedRow) && (!$ffmpegReady || !empty($cachedRow['video_url']))) {
            $formatted = $this->formatJobResponse($cachedRow, true);
            $formatted['cached'] = true;
            return $formatted;
        }

        $jobId = 'lm_' . bin2hex(random_bytes(12));
        $storageDir = $this->ensureStorageDirectory();
        $prefix = $jobId;
        $enqueueTier2 = $this->shouldEnqueueTier2($payload, $forceLocal);

        // Prepare uploaded voice bytes immediately (studio-master once so viseme analysis, MP4, and client playback match 1:1)
        $audioUrl = null;
        $audioAbsPath = null;
        if ($uploadedAudio !== null) {
            $rawExt = $uploadedAudio['ext'];
            $rawAudAbs = $storageDir . '/' . $prefix . '_voice_raw.' . $rawExt;
            $masterName = $prefix . '_voice.wav';
            $masterAbs = $storageDir . '/' . $masterName;
            file_put_contents($rawAudAbs, $uploadedAudio['bytes']);
            if (!$forceLocal && $this->masterUserVoiceToWav($rawAudAbs, $masterAbs) !== null) {
                @unlink($rawAudAbs);
                $audioAbsPath = $masterAbs;
                $audioUrl = '/public/uploads/heirloom-videos/' . $masterName;
            } else {
                $audName = $prefix . '_voice.' . $rawExt;
                $audioAbsPath = $storageDir . '/' . $audName;
                if (!@rename($rawAudAbs, $audioAbsPath)) {
                    file_put_contents($audioAbsPath, $uploadedAudio['bytes']);
                    @unlink($rawAudAbs);
                }
                $audioUrl = '/public/uploads/heirloom-videos/' . $audName;
            }
        } elseif ($tributeText !== '' && !$forceLocal && (!$enqueueTier2 || $caps['tier'] === 1)) {
            $wavBytes = $this->synthesiseGeminiTts($tributeText, $voiceName);
            if ($wavBytes !== null) {
                $audName = $prefix . '_tts.wav';
                $audioAbsPath = $storageDir . '/' . $audName;
                file_put_contents($audioAbsPath, $wavBytes);
                $audioUrl = '/public/uploads/heirloom-videos/' . $audName;
            }
        }

        $presetMeta = self::PRESETS[$preset];
        $videoPrompt = $presetMeta['video_prompt'];
        if ($groupPhoto && $preset !== 'group_celebration') {
            $videoPrompt = 'Group family photograph — animate EVERY visible person harmoniously together (never leave secondary subjects static, and deepen existing smiles rather than freezing them) with slow steady cinematic push-in, gentle head tilts, and natural micro-expressions (NO heavy head turns, NO warping of background faces or teeth/eyes): ' . $videoPrompt;
        }
        if ($customPrompt !== '') {
            $videoPrompt .= ' Additional direction: ' . $customPrompt;
        }

        // Fast asynchronous Tier-2 enqueue path (moves CPU-heavy optical-flow FFmpeg & Gemini keyframes off PHP-FPM)
        if ($caps['tier'] !== 1 && $enqueueTier2) {
            $f0Name = $prefix . '_f0.jpg';
            $f0Abs = $storageDir . '/' . $f0Name;
            file_put_contents($f0Abs, $sourceJpeg);
            $f0Url = '/public/uploads/heirloom-videos/' . $f0Name;

            return $this->enqueueLocalTier2Job(
                $pdo,
                $userId,
                $famCode,
                $jobId,
                $cacheKey,
                $preset,
                $presetMeta['label'],
                $f0Url,
                $audioUrl,
                [
                    'provider_label'   => $caps['label'],
                    'label'            => $presetMeta['label'],
                    'custom_prompt'    => $customPrompt,
                    'tribute_text'     => $tributeText,
                    'voice_name'       => $voiceName,
                    'kf_cache_key'     => $kfCacheKey,
                    'has_audio'        => ($audioUrl !== null) || ($tributeText !== '') || ($musicBed !== 'none'),
                    'music_bed'        => $musicBed,
                    'restore_vintage'  => $restoreVintage,
                    'needs_restore'    => $restoreVintage,
                    'cinematic_polish' => $cinematicPolish,
                    'burn_captions'    => $burnCaptions && $tributeText !== '',
                    'output_format'    => $outputFormat,
                    'group_photo'      => $groupPhoto,
                    'face_boxes'       => $faceBoxes,
                    'aspect_ratio'     => $aspectRatioLabel,
                    'width'            => $outW,
                    'height'           => $outH,
                    'source_width'     => $sourceW,
                    'source_height'    => $sourceH,
                    'source_f0_rel'    => $f0Url,
                    'source_audio_rel' => $audioUrl,
                    'queue_state'      => 'queued',
                    'queued_at'        => time(),
                ],
                $payload
            );
        }

        // Reuse existing viseme / expression keyframes for this exact portrait & preset when available
        // (Skip keyframe reuse if Tier 1 GPU sidecar / cloud diffusion is active so Tier 1 runs directly)
        $reusedSources = ($forceLocal || $caps['tier'] === 1) ? null : $this->findReusableKeyframes($pdo, $userId, $famCode, $preset, $kfCacheKey);
        $keyframesReused = false;
        $keyframeUrls = [];
        $keyframeAbsPaths = [];
        $neuralCount = 0;
        $faceTilesUsed = 0;
        /** @var list<array{x: float, y: float, w: float, h: float}> $usedFaceBoxes */
        $usedFaceBoxes = $faceBoxes;
        /** @var list<float> $staggerOffsets */
        $staggerOffsets = [];
        $restoreBeforeAbs = null;

        if (is_array($reusedSources) && count($reusedSources) >= 2) {
            $keyframesReused = true;
            foreach ($reusedSources as $slotIdx => $srcAbs) {
                $slotName = $prefix . '_f' . $slotIdx . '.jpg';
                $slotAbs = $storageDir . '/' . $slotName;
                if (@copy($srcAbs, $slotAbs)) {
                    $keyframeUrls[] = '/public/uploads/heirloom-videos/' . $slotName;
                    $keyframeAbsPaths[] = $slotAbs;
                    if ($slotIdx > 0) {
                        $neuralCount++;
                    }
                }
            }
        }

        if (empty($keyframeAbsPaths)) {
            $keyframesReused = false;
            $basePortraitJpeg = ($restoreVintage && !$forceLocal)
                ? $this->restoreAndColourisePortrait($sourceJpeg, $groupPhoto, $sourceW, $sourceH)
                : $sourceJpeg;
            if ($restoreVintage && !$forceLocal && $basePortraitJpeg !== $sourceJpeg) {
                $origCandidate = $storageDir . '/' . $prefix . '_orig.jpg';
                if (@file_put_contents($origCandidate, $sourceJpeg) !== false) {
                    $restoreBeforeAbs = $origCandidate;
                }
            }

            $f0Name = $prefix . '_f0.jpg';
            $f0Abs = $storageDir . '/' . $f0Name;
            file_put_contents($f0Abs, $basePortraitJpeg);
            $f0Url = '/public/uploads/heirloom-videos/' . $f0Name;

            // Tier 1 async/sync cloud diffusion or self-hosted GPU sidecar dispatch when configured
            $cloudBudgetAllowed = true;
            if (!$forceLocal && $caps['tier'] === 1 && in_array($activeProvider, self::PAID_CLOUD_VIDEO_PROVIDERS, true)) {
                $isAdminCaller = !empty($payload['caller_is_admin']);
                $isPremiumCaller = !empty($payload['caller_is_premium']);
                $cloudBudget = $this->checkCloudVideoBudget($pdo, $userId, $isAdminCaller, $isPremiumCaller);
                $cloudBudgetAllowed = $cloudBudget['allowed'];
            }
            if (!$forceLocal && $caps['tier'] === 1 && $cloudBudgetAllowed) {
                $tier1Options = [
                    'job_id'           => $jobId,
                    'motion_preset'    => $preset,
                    'group_photo'      => $groupPhoto,
                    'output_format'    => $outputFormat,
                    'aspect_ratio'     => $aspectRatioLabel,
                    'tribute_text'     => $tributeText,
                    'music_bed'        => $musicBed,
                    'burn_captions'    => $burnCaptions && $tributeText !== '',
                    'cinematic_polish' => $cinematicPolish,
                ];
                $tier1 = $this->dispatchTier1Job($activeProvider, $basePortraitJpeg, $videoPrompt, $audioAbsPath, $audioUrl, $tier1Options);
                if ($tier1 !== null) {
                    $hasOutputAudio = ($audioUrl !== null) || ($musicBed !== 'none');
                    $providerLabel = (string)($tier1['provider_label'] ?? $caps['label']);
                    $ins = $pdo->prepare(
                        'INSERT INTO family_living_motion_jobs
                         (job_id, user_id, fam_code, cache_key, provider, motion_preset, status, external_job_id, video_url, poster_url, audio_url, keyframes_json, meta_json)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([
                        $jobId,
                        $userId,
                        $famCode,
                        $cacheKey,
                        $activeProvider,
                        $preset,
                        $tier1['status'],
                        $tier1['external_job_id'] ?? null,
                        $tier1['video_url'] ?? null,
                        $f0Url,
                        $audioUrl,
                        json_encode([$f0Url], JSON_UNESCAPED_SLASHES),
                        json_encode([
                            'provider_label'  => $providerLabel,
                            'label'           => $presetMeta['label'],
                            'custom_prompt'   => $customPrompt,
                            'has_audio'       => $hasOutputAudio,
                            'music_bed'       => $musicBed,
                            'restore_vintage' => $restoreVintage,
                            'output_format'   => $outputFormat,
                            'group_photo'     => $groupPhoto,
                            'aspect_ratio'    => $aspectRatioLabel,
                            'width'           => $outW,
                            'height'          => $outH,
                        ], JSON_UNESCAPED_SLASHES),
                    ]);

                    return [
                        'success'          => true,
                        'job_id'           => $jobId,
                        'status'           => $tier1['status'],
                        'provider'         => $activeProvider,
                        'provider_label'   => $providerLabel,
                        'motion_preset'    => $preset,
                        'label'            => $presetMeta['label'],
                        'video_url'        => $tier1['video_url'] ?? null,
                        'poster_url'       => $f0Url,
                        'audio_url'        => $audioUrl,
                        'has_audio'        => $hasOutputAudio,
                        'music_bed'        => $musicBed,
                        'output_format'    => $outputFormat,
                        'group_photo'      => $groupPhoto,
                        'aspect_ratio'     => $aspectRatioLabel,
                        'width'            => $outW,
                        'height'           => $outH,
                        'keyframes_reused' => false,
                        'keyframes'        => [$f0Url],
                        'ffmpeg_compiled'  => false,
                        'cached'           => false,
                    ];
                }
                // Fall through gracefully to Tier 2 if Tier 1 dispatch failed
                $activeProvider = 'gemini_neural_motion';
                $cacheKey = hash('sha256', implode('|', [
                    self::CHOREO_CACHE_VERSION,
                    sha1($sourceJpeg),
                    $activeProvider,
                    $preset,
                    $customPrompt,
                    $tributeText,
                    $voiceName,
                    $audioHash,
                    $restoreVintage ? 'r1' : 'r0',
                    $cinematicPolish ? 'c1' : 'c0',
                    ($burnCaptions && $tributeText !== '') ? 'b1' : 'b0',
                    $musicBed,
                    $outputFormat,
                    $groupPhoto ? 'g1' : 'g0',
                    $faceBoxesHash,
                ]));
                $caps['label'] = self::resolveFfmpegBinary() !== null
                    ? 'ATG Neural Keyframes + Optical-Flow MP4'
                    : 'ATG Neural Keyframes + WebGL2 Delaunay Morph';

                // Check Tier 2 DB cache first so offline sidecar fallback doesn't waste Gemini API calls
                $fbCacheStmt = $pdo->prepare(
                    'SELECT * FROM family_living_motion_jobs WHERE user_id = ? AND fam_code = ? AND cache_key = ? AND status = ? ORDER BY id DESC LIMIT 1'
                );
                $fbCacheStmt->execute([$userId, $famCode, $cacheKey, 'completed']);
                $fbCachedRow = $fbCacheStmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($fbCachedRow) && $this->jobAssetsExist($fbCachedRow) && (!empty($fbCachedRow['video_url']) || self::resolveFfmpegBinary() === null)) {
                    @unlink($f0Abs);
                    if ($audioAbsPath !== null && is_file($audioAbsPath)) {
                        @unlink($audioAbsPath);
                    }
                    $formatted = $this->formatJobResponse($fbCachedRow, true);
                    $formatted['cached'] = true;
                    return $formatted;
                }

                if ($enqueueTier2) {
                    return $this->enqueueLocalTier2Job(
                        $pdo,
                        $userId,
                        $famCode,
                        $jobId,
                        $cacheKey,
                        $preset,
                        $presetMeta['label'],
                        $f0Url,
                        $audioUrl,
                        [
                            'provider_label'   => $caps['label'],
                            'label'            => $presetMeta['label'],
                            'custom_prompt'    => $customPrompt,
                            'tribute_text'     => $tributeText,
                            'voice_name'       => $voiceName,
                            'kf_cache_key'     => $kfCacheKey,
                            'has_audio'        => ($audioUrl !== null) || ($tributeText !== '') || ($musicBed !== 'none'),
                            'music_bed'        => $musicBed,
                            'restore_vintage'  => $restoreVintage,
                            'needs_restore'    => false,
                            'cinematic_polish' => $cinematicPolish,
                            'burn_captions'    => $burnCaptions && $tributeText !== '',
                            'output_format'    => $outputFormat,
                            'group_photo'      => $groupPhoto,
                            'face_boxes'       => $faceBoxes,
                            'aspect_ratio'     => $aspectRatioLabel,
                            'width'            => $outW,
                            'height'           => $outH,
                            'source_width'     => $sourceW,
                            'source_height'    => $sourceH,
                            'source_f0_rel'    => $f0Url,
                            'source_audio_rel' => $audioUrl,
                            'queue_state'      => 'queued',
                            'queued_at'        => time(),
                        ],
                        $payload
                    );
                }

                // Reuse existing Tier 2 neural keyframes if available (e.g. Portrait -> 9:16 Story while sidecar is offline)
                $fbReused = $this->findReusableKeyframes($pdo, $userId, $famCode, $preset, $kfCacheKey);
                if (is_array($fbReused) && count($fbReused) >= 2) {
                    $keyframesReused = true;
                    foreach ($fbReused as $slotIdx => $srcAbs) {
                        $slotName = $prefix . '_f' . $slotIdx . '.jpg';
                        $slotAbs = $storageDir . '/' . $slotName;
                        if (@copy($srcAbs, $slotAbs)) {
                            $keyframeUrls[] = '/public/uploads/heirloom-videos/' . $slotName;
                            $keyframeAbsPaths[] = $slotAbs;
                            if ($slotIdx > 0) {
                                $neuralCount++;
                            }
                        }
                    }
                }
            }

            if (empty($keyframeAbsPaths)) {
            // Tier 2 / Tier 3: Generate sequential keyframes (use Voronoi + elliptical Gaussian Per-Face Tile pipeline for ALL 2-5 person groups & close-up couples)
            $generatedBytesList = null;
            if (
                $tilesEligible
                && in_array($preset, array_merge(self::GROUP_ACTION_PRESETS, ['group_celebration', 'warm_embrace', 'warm_smile', 'joyful_laugh', 'loving_blessing', 'loving_gaze', 'celebrate_kiss', 'vintage_heirloom']), true)
            ) {
                $tileOut = $this->generateGroupFaceTileKeyframes($basePortraitJpeg, $faceBoxes, $preset, $customPrompt, $sourceW, $sourceH, $forceLocal);
                if (count($tileOut['frames']) >= 2) {
                    $generatedBytesList = $tileOut['frames'];
                    $faceTilesUsed = $tileOut['face_tiles_used'];
                    $usedFaceBoxes = $tileOut['face_boxes_used'];
                    $staggerOffsets = $tileOut['stagger_offsets_sec'];
                }
            }

            if ($generatedBytesList === null) {
                $framePrompts = $presetMeta['frame_prompts'];
                if ($isMultiPerson && !self::isGroupPreset($preset)) {
                    foreach ($framePrompts as $i => $fp) {
                        $framePrompts[$i] = 'Multi-person family photograph — keep EVERY visible person (both left and right) outer head contour, hat brim, hair outline, neck, and shoulders 100% pixel-locked to the exact same position (ZERO leaning or sideways head shift), while animating EVERY serious or closed-mouth person into a clear, unmistakable warm genuine smile with softened happy eyes (NEVER remove, crop, or freeze any individual), keeping micro-expressions natural, NO heavy head turns, and 100% intact background: ' . $fp;
                    }
                }
                if ($customPrompt !== '') {
                    foreach ($framePrompts as $i => $fp) {
                        $framePrompts[$i] = $fp . ' User direction: ' . $customPrompt . '.';
                    }
                }

                $generatedBytesList = $forceLocal
                    ? array_fill(0, count($framePrompts), null)
                    : $this->generateKeyframesParallel($basePortraitJpeg, $framePrompts, $isMultiPerson, $sourceW, $sourceH);
            }

            $keyframeUrls = [$f0Url];
            $keyframeAbsPaths = [$f0Abs];
            $neuralCount = 0;

            foreach ($generatedBytesList as $idx => $kfBytes) {
                if (is_string($kfBytes) && $kfBytes !== '') {
                    if ($faceTilesUsed === 0 && !GroupFaceTileCompositor::isCoherentKeyframe($basePortraitJpeg, $kfBytes, $faceBoxes)) {
                        continue;
                    }
                    if ($faceTilesUsed === 0 && count($faceBoxes) >= 2 && $preset !== 'talk_tribute') {
                        $stabMulti = GroupFaceTileCompositor::stabiliseMultiFaceKeyframe($basePortraitJpeg, $kfBytes, $faceBoxes);
                        if (is_string($stabMulti) && $stabMulti !== '') {
                            $kfBytes = $stabMulti;
                        }
                    }
                    if ($preset === 'talk_tribute' && !$groupPhoto && count($faceBoxes) >= 1) {
                        $stabilised = GroupFaceTileCompositor::stabiliseSpeakingKeyframe($basePortraitJpeg, $kfBytes, $faceBoxes[0]);
                        if (is_string($stabilised) && $stabilised !== '') {
                            $kfBytes = $stabilised;
                        }
                    }
                    $neuralCount++;
                    $kfName = $prefix . '_f' . ($idx + 1) . '.jpg';
                    $kfAbs = $storageDir . '/' . $kfName;
                    file_put_contents($kfAbs, $kfBytes);
                    $keyframeUrls[] = '/public/uploads/heirloom-videos/' . $kfName;
                    $keyframeAbsPaths[] = $kfAbs;
                }
            }

            if (count($keyframeAbsPaths) < 2) {
                $hasVoiceForLocal = ($audioAbsPath !== null && is_file($audioAbsPath) && filesize($audioAbsPath) > 0) || $tributeText !== '';
                $localSingle = $this->generateSingleFaceLocalKeyframes($basePortraitJpeg, $usedFaceBoxes, $preset, $sourceW, $sourceH, $hasVoiceForLocal);
                if (count($localSingle['frames']) >= 2) {
                    foreach ($localSingle['frames'] as $lIdx => $lBytes) {
                        $kfName = $prefix . '_f' . ($lIdx + 1) . '.jpg';
                        $kfAbs = $storageDir . '/' . $kfName;
                        if (@file_put_contents($kfAbs, $lBytes) !== false) {
                            $keyframeUrls[] = '/public/uploads/heirloom-videos/' . $kfName;
                            $keyframeAbsPaths[] = $kfAbs;
                        }
                    }
                    if ($localSingle['face_boxes_used'] !== [] && $usedFaceBoxes === []) {
                        $usedFaceBoxes = $localSingle['face_boxes_used'];
                    }
                    $faceTilesUsed = max($faceTilesUsed, 1);
                }
            }
            }
        }

        $f0Url = $keyframeUrls[0] ?? ('/public/uploads/heirloom-videos/' . $prefix . '_f0.jpg');

        // Analyze voice audio once at 30 fps to drive both FFmpeg concat speech-sync and client WebGL2 lip-sync
        $visemeAnalysis = null;
        $visemeTimeline = null;
        if ($audioAbsPath !== null && is_file($audioAbsPath) && filesize($audioAbsPath) > 0) {
            $probedDur = $this->probeAudioDurationSec($audioAbsPath);
            $targetDurForVis = ($probedDur !== null && $probedDur > 0.1)
                ? max(2.5, min(30.0, round($probedDur + 0.6, 2)))
                : null;
            $visemeAnalysis = $this->analyzeAudioVisemeTimeline($audioAbsPath, $targetDurForVis, PcmVisemeAnalyzer::DEFAULT_FPS);
            if ($visemeAnalysis !== null) {
                $visemeTimeline = PcmVisemeAnalyzer::toCompactClientTimeline($visemeAnalysis);
            }
        }

        // Compile optical-flow / viseme-synced MP4 (with cinema zoom, ambient music ducking, burned captions, group pan & 9:16 WhatsApp Story canvas)
        $videoUrl = null;
        $ffmpegCompiled = false;
        if (count($keyframeAbsPaths) >= 2 && self::resolveFfmpegBinary() !== null) {
            $mp4Name = $prefix . '.mp4';
            $mp4Abs = $storageDir . '/' . $mp4Name;
            $compileOpts = [
                'cinematic_polish'     => $cinematicPolish,
                'music_bed'            => $musicBed,
                'caption_text'         => $tributeText,
                'burn_captions'        => $burnCaptions,
                'output_format'        => $outputFormat,
                'group_photo'          => $groupPhoto,
                'face_boxes'           => $usedFaceBoxes,
                'viseme_analysis'      => $visemeAnalysis,
                'restore_before_frame' => $restoreBeforeAbs,
            ];
            if ($this->compileOpticalFlowMp4($keyframeAbsPaths, $audioAbsPath, $mp4Abs, $preset, $compileOpts)) {
                $ffmpegCompiled = true;
                $videoUrl = $this->maybeUploadToR2($mp4Abs, 'heirloom-videos/' . $mp4Name) ?? ('/public/uploads/heirloom-videos/' . $mp4Name);
            }
        }
        if ($restoreBeforeAbs !== null && is_file($restoreBeforeAbs)) {
            @unlink($restoreBeforeAbs);
        }

        $hasOutputAudio = ($audioUrl !== null) || ($musicBed !== 'none');

        $meta = [
            'provider_label'      => (!$forceLocal && $neuralCount > 0)
                ? $caps['label']
                : ($faceTilesUsed >= 2
                    ? 'ATG Voronoi Per-Face Tile Motion'
                    : ($ffmpegCompiled ? 'Sovereign In-House Motion + H.264 MP4' : 'Sovereign Local Face-Mesh Morph')),
            'label'               => $presetMeta['label'],
            'neural_frames'       => $neuralCount,
            'ffmpeg_compiled'     => $ffmpegCompiled,
            'custom_prompt'       => $customPrompt,
            'tribute_text'        => $tributeText,
            'kf_cache_key'        => $kfCacheKey,
            'keyframes_reused'    => $keyframesReused,
            'has_audio'           => $hasOutputAudio,
            'music_bed'           => $musicBed,
            'restore_vintage'     => $restoreVintage,
            'cinematic_polish'    => $cinematicPolish,
            'burn_captions'       => $burnCaptions && $tributeText !== '',
            'output_format'       => $outputFormat,
            'group_photo'         => $groupPhoto,
            'face_tiles_used'     => $faceTilesUsed,
            'face_boxes_used'     => $usedFaceBoxes,
            'stagger_offsets_sec' => $staggerOffsets,
            'pre_zoompan_frames'  => $keyframeUrls,
            'aspect_ratio'        => $aspectRatioLabel,
            'width'               => $outW,
            'height'              => $outH,
            'viseme_timeline'     => $visemeTimeline,
        ];

        $effectiveProvider = (!$forceLocal && $neuralCount > 0) ? 'gemini_neural_motion' : 'deterministic_local';

        $ins = $pdo->prepare(
            'INSERT INTO family_living_motion_jobs
             (job_id, user_id, fam_code, cache_key, provider, motion_preset, status, progress_percent, progress_label, video_url, poster_url, audio_url, keyframes_json, meta_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $jobId,
            $userId,
            $famCode,
            $cacheKey,
            $effectiveProvider,
            $preset,
            'completed',
            100,
            'Living Video ready!',
            $videoUrl,
            $f0Url,
            $audioUrl,
            json_encode($keyframeUrls, JSON_UNESCAPED_SLASHES),
            json_encode($meta, JSON_UNESCAPED_SLASHES),
        ]);

        return [
            'success'             => true,
            'job_id'              => $jobId,
            'status'              => 'completed',
            'progress_percent'    => 100,
            'progress_label'      => 'Living Video ready!',
            'provider'            => $effectiveProvider,
            'provider_label'      => $meta['provider_label'],
            'motion_preset'       => $preset,
            'label'               => $presetMeta['label'],
            'video_url'           => $videoUrl,
            'poster_url'          => $f0Url,
            'audio_url'           => $audioUrl,
            'has_audio'           => $hasOutputAudio,
            'music_bed'           => $musicBed,
            'output_format'       => $outputFormat,
            'group_photo'         => $groupPhoto,
            'face_tiles_used'     => $faceTilesUsed,
            'face_boxes_used'     => $usedFaceBoxes,
            'stagger_offsets_sec' => $staggerOffsets,
            'aspect_ratio'        => $aspectRatioLabel,
            'width'               => $outW,
            'height'              => $outH,
            'keyframes_reused'    => $keyframesReused,
            'keyframes'           => $keyframeUrls,
            'pre_zoompan_frames'  => $keyframeUrls,
            'viseme_timeline'     => $visemeTimeline,
            'neural_frames'       => $neuralCount,
            'ffmpeg_compiled'     => $ffmpegCompiled,
            'cached'              => false,
        ];
    }

    /**
     * Start or serve a cached Multi-Photo Memory Reel ("Memory Reel (2-5 Photos)") generation job.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function startMemoryReelGeneration(PDO $pdo, string $userId, string $famCode, array $payload): array
    {
        $this->ensureSchema($pdo);

        $rawSources = $payload['image_sources'] ?? [];
        if (!is_array($rawSources)) {
            throw new InvalidArgumentException('Please select between 2 and 5 photos to create a Memory Reel.');
        }

        $cleanSources = [];
        foreach ($rawSources as $srcItem) {
            if (is_string($srcItem) && trim($srcItem) !== '') {
                $cleanSources[] = trim($srcItem);
            }
        }
        $photoCount = count($cleanSources);
        if ($photoCount < self::MEMORY_REEL_MIN_PHOTOS || $photoCount > self::MEMORY_REEL_MAX_PHOTOS) {
            throw new InvalidArgumentException('Please select between 2 and 5 photos to create a Memory Reel.');
        }

        $outputFormat = self::sanitiseOutputFormat((string)($payload['output_format'] ?? 'portrait'));
        $tributeText = trim(strip_tags((string)($payload['tribute_text'] ?? '')));
        $tributeText = mb_substr(preg_replace('/\s+/', ' ', $tributeText) ?? '', 0, 500);
        $voiceName = self::sanitiseVoice((string)($payload['voice_name'] ?? 'Kore'));
        $audioBase64 = trim((string)($payload['audio_base64'] ?? ''));
        $forceLocal = (bool)($payload['force_local'] ?? false);
        $burnCaptions = array_key_exists('burn_captions', $payload) ? (bool)$payload['burn_captions'] : ($tributeText !== '');
        $musicBed = self::sanitiseMusicBed((string)($payload['music_bed'] ?? 'none'));

        $srcW = FamilyPortraitSynthesisService::TARGET_WIDTH;
        $srcH = FamilyPortraitSynthesisService::TARGET_HEIGHT;
        $outW = ($outputFormat === 'story_9_16') ? self::OUTPUT_FORMATS['story_9_16']['width'] : $srcW;
        $outH = ($outputFormat === 'story_9_16') ? self::OUTPUT_FORMATS['story_9_16']['height'] : $srcH;
        $aspectRatioLabel = ($outputFormat === 'story_9_16') ? '9:16' : self::OUTPUT_FORMATS['portrait']['aspect'];

        /** @var list<string> $normJpegs */
        $normJpegs = [];
        /** @var list<string> $photoHashes */
        $photoHashes = [];
        foreach ($cleanSources as $src) {
            $rawBytes = $this->loadAndPrepareRawImageBytes($src);
            $normJpeg = $this->normaliseImageToDimensions($rawBytes, $srcW, $srcH);
            $normJpegs[] = $normJpeg;
            $photoHashes[] = sha1($normJpeg);
        }

        $uploadedAudio = $this->decodeOptionalAudio($audioBase64);
        $audioHash = $uploadedAudio !== null ? sha1($uploadedAudio['bytes']) : '';

        $cacheKey = hash('sha256', implode('|', [
            self::MEMORY_REEL_CACHE_VERSION,
            implode(',', $photoHashes),
            $outputFormat,
            $tributeText,
            $voiceName,
            $audioHash,
            $musicBed,
            ($burnCaptions && $tributeText !== '') ? 'b1' : 'b0',
            $forceLocal ? 'l1' : 'l0',
        ]));

        $ffmpegReady = self::resolveFfmpegBinary() !== null;
        $cacheStmt = $pdo->prepare(
            'SELECT * FROM family_living_motion_jobs WHERE user_id = ? AND fam_code = ? AND cache_key = ? AND status = ? ORDER BY id DESC LIMIT 1'
        );
        $cacheStmt->execute([$userId, $famCode, $cacheKey, 'completed']);
        $cachedRow = $cacheStmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($cachedRow) && $this->jobAssetsExist($cachedRow) && (!$ffmpegReady || !empty($cachedRow['video_url']))) {
            $formatted = $this->formatJobResponse($cachedRow, true);
            $formatted['cached'] = true;
            return $formatted;
        }

        $jobId = 'lm_' . bin2hex(random_bytes(12));
        $storageDir = $this->ensureStorageDirectory();

        /** @var list<string> $frameUrls */
        $frameUrls = [];
        /** @var list<string> $frameAbsPaths */
        $frameAbsPaths = [];
        foreach ($normJpegs as $idx => $jpegBytes) {
            $slotName = $jobId . '_f' . $idx . '.jpg';
            $slotAbs = $storageDir . '/' . $slotName;
            file_put_contents($slotAbs, $jpegBytes);
            $frameUrls[] = '/public/uploads/heirloom-videos/' . $slotName;
            $frameAbsPaths[] = $slotAbs;
        }
        $f0Url = $frameUrls[0];

        $enqueueTier2 = $this->shouldEnqueueTier2($payload, $forceLocal);

        $audioUrl = null;
        $audioAbsPath = null;
        if ($uploadedAudio !== null) {
            $rawExt = $uploadedAudio['ext'];
            $rawAudAbs = $storageDir . '/' . $jobId . '_voice_raw.' . $rawExt;
            $masterName = $jobId . '_voice.wav';
            $masterAbs = $storageDir . '/' . $masterName;
            file_put_contents($rawAudAbs, $uploadedAudio['bytes']);
            if (!$forceLocal && $this->masterUserVoiceToWav($rawAudAbs, $masterAbs) !== null) {
                @unlink($rawAudAbs);
                $audioAbsPath = $masterAbs;
                $audioUrl = '/public/uploads/heirloom-videos/' . $masterName;
            } else {
                $audName = $jobId . '_voice.' . $rawExt;
                $audioAbsPath = $storageDir . '/' . $audName;
                if (!@rename($rawAudAbs, $audioAbsPath)) {
                    file_put_contents($audioAbsPath, $uploadedAudio['bytes']);
                    @unlink($rawAudAbs);
                }
                $audioUrl = '/public/uploads/heirloom-videos/' . $audName;
            }
        } elseif ($tributeText !== '' && !$forceLocal && !$enqueueTier2) {
            $wavBytes = $this->synthesiseGeminiTts($tributeText, $voiceName);
            if ($wavBytes !== null) {
                $audName = $jobId . '_tts.wav';
                $audioAbsPath = $storageDir . '/' . $audName;
                file_put_contents($audioAbsPath, $wavBytes);
                $audioUrl = '/public/uploads/heirloom-videos/' . $audName;
            }
        }

        if ($enqueueTier2) {
            $queued = $this->enqueueLocalTier2Job(
                $pdo,
                $userId,
                $famCode,
                $jobId,
                $cacheKey,
                'memory_reel',
                'Memory Reel',
                $f0Url,
                $audioUrl,
                [
                    'mode'            => 'memory_reel',
                    'provider_label'  => 'ATG Memory Reel Engine (Ken Burns + Smooth Fade)',
                    'label'           => 'Memory Reel',
                    'tribute_text'    => $tributeText,
                    'voice_name'      => $voiceName,
                    'has_audio'       => ($audioUrl !== null) || ($tributeText !== '') || ($musicBed !== 'none'),
                    'music_bed'       => $musicBed,
                    'burn_captions'   => $burnCaptions && $tributeText !== '',
                    'output_format'   => $outputFormat,
                    'group_photo'     => false,
                    'aspect_ratio'    => $aspectRatioLabel,
                    'width'           => $outW,
                    'height'          => $outH,
                    'photo_count'     => $photoCount,
                    'reel_frame_urls' => $frameUrls,
                    'queue_state'     => 'queued',
                    'queued_at'       => time(),
                ],
                $payload
            );
            $queued['mode'] = 'memory_reel';
            $queued['photo_count'] = $photoCount;
            $queued['keyframes'] = $frameUrls;
            return $queued;
        }

        $videoUrl = null;
        $ffmpegCompiled = false;
        if (!$forceLocal && self::resolveFfmpegBinary() !== null) {
            $mp4Name = $jobId . '.mp4';
            $mp4Abs = $storageDir . '/' . $mp4Name;
            $compileOpts = [
                'music_bed'     => $musicBed,
                'caption_text'  => $tributeText,
                'burn_captions' => $burnCaptions && $tributeText !== '',
                'output_format' => $outputFormat,
            ];
            if ($this->compileMemoryReelMp4($frameAbsPaths, $audioAbsPath, $mp4Abs, $compileOpts)) {
                $ffmpegCompiled = true;
                $videoUrl = $this->maybeUploadToR2($mp4Abs, 'heirloom-videos/' . $mp4Name) ?? ('/public/uploads/heirloom-videos/' . $mp4Name);
            }
        }

        $hasOutputAudio = ($audioUrl !== null) || ($musicBed !== 'none');
        $provider = $ffmpegCompiled ? 'memory_reel_ffmpeg' : 'deterministic_local';
        $providerLabel = $ffmpegCompiled
            ? 'ATG Memory Reel Engine (Ken Burns + Smooth Fade MP4)'
            : 'Memory Reel Preview';

        $meta = [
            'mode'             => 'memory_reel',
            'provider_label'   => $providerLabel,
            'label'            => 'Memory Reel',
            'neural_frames'    => 0,
            'ffmpeg_compiled'  => $ffmpegCompiled,
            'keyframes_reused' => false,
            'face_tiles_used'  => 0,
            'has_audio'        => $hasOutputAudio,
            'music_bed'        => $musicBed,
            'burn_captions'    => $burnCaptions && $tributeText !== '',
            'output_format'    => $outputFormat,
            'group_photo'      => false,
            'aspect_ratio'     => $aspectRatioLabel,
            'width'            => $outW,
            'height'           => $outH,
            'photo_count'      => $photoCount,
            'reel_frame_urls'  => $frameUrls,
        ];

        $ins = $pdo->prepare(
            'INSERT INTO family_living_motion_jobs
             (job_id, user_id, fam_code, cache_key, provider, motion_preset, status, progress_percent, progress_label, video_url, poster_url, audio_url, keyframes_json, meta_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $jobId,
            $userId,
            $famCode,
            $cacheKey,
            $provider,
            'memory_reel',
            'completed',
            100,
            'Memory Reel ready!',
            $videoUrl,
            $f0Url,
            $audioUrl,
            json_encode($frameUrls, JSON_UNESCAPED_SLASHES),
            json_encode($meta, JSON_UNESCAPED_SLASHES),
        ]);

        return [
            'success'          => true,
            'job_id'           => $jobId,
            'status'           => 'completed',
            'progress_percent' => 100,
            'progress_label'   => 'Memory Reel ready!',
            'mode'             => 'memory_reel',
            'provider'         => $provider,
            'provider_label'   => $providerLabel,
            'motion_preset'    => 'memory_reel',
            'label'            => 'Memory Reel',
            'video_url'        => $videoUrl,
            'poster_url'       => $f0Url,
            'audio_url'        => $audioUrl,
            'has_audio'        => $hasOutputAudio,
            'music_bed'        => $musicBed,
            'output_format'    => $outputFormat,
            'group_photo'      => false,
            'face_tiles_used'  => 0,
            'aspect_ratio'     => $aspectRatioLabel,
            'width'            => $outW,
            'height'           => $outH,
            'keyframes_reused' => false,
            'keyframes'        => $frameUrls,
            'photo_count'      => $photoCount,
            'viseme_timeline'  => null,
            'neural_frames'    => 0,
            'ffmpeg_compiled'  => $ffmpegCompiled,
            'cached'           => false,
        ];
    }

    /**
     * Poll a Living Motion job strictly scoped to user_id and fam_code (anti-IDOR).
     *
     * @return array<string, mixed>|null
     */
    public function getJobStatus(PDO $pdo, string $userId, string $famCode, string $jobId): ?array
    {
        $this->ensureSchema($pdo);
        $cleanJobId = trim($jobId);
        if ($cleanJobId === '' || preg_match('/^[a-zA-Z0-9_\-]+$/', $cleanJobId) !== 1) {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT * FROM family_living_motion_jobs WHERE job_id = ? AND user_id = ? AND fam_code = ? LIMIT 1'
        );
        $stmt->execute([$cleanJobId, $userId, $famCode]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        if (($row['status'] ?? '') === 'processing' && !empty($row['external_job_id'])) {
            $ext = (string)$row['external_job_id'];
            if (str_starts_with($ext, self::LOCAL_QUEUE_PREFIX)) {
                $meta = json_decode((string)($row['meta_json'] ?? '{}'), true);
                if (!is_array($meta)) {
                    $meta = [];
                }
                $queuedAtRaw = $meta['queued_at'] ?? null;
                $queuedAt = is_numeric($queuedAtRaw)
                    ? (int)$queuedAtRaw
                    : (int)(strtotime((string)($row['created_at'] ?? '')) ?: time());
                $age = time() - $queuedAt;

                if ($age > self::STALE_LOCAL_JOB_SECONDS) {
                    $errMsg = 'Background video render timed out. Please try again.';
                    $upd = $pdo->prepare(
                        'UPDATE family_living_motion_jobs SET status = ?, error_message = ?, external_job_id = NULL WHERE job_id = ? AND user_id = ? AND fam_code = ? AND status = ?'
                    );
                    $upd->execute(['failed', $errMsg, $cleanJobId, $userId, $famCode, 'processing']);
                    $row['status'] = 'failed';
                    $row['error_message'] = $errMsg;
                    $row['external_job_id'] = null;
                } elseif (
                    $age >= 15
                    && empty($meta['worker_respawned'])
                    && strtolower(self::readEnv('LIVING_MOTION_WORKER_MODE')) !== 'daemon_only'
                    && strtolower(self::readEnv('APP_ENV')) !== 'testing'
                ) {
                    $meta['worker_respawned'] = time();
                    $updMeta = $pdo->prepare(
                        'UPDATE family_living_motion_jobs SET meta_json = ? WHERE job_id = ? AND user_id = ? AND fam_code = ? AND external_job_id = ?'
                    );
                    $updMeta->execute([
                        json_encode($meta, JSON_UNESCAPED_SLASHES),
                        $cleanJobId,
                        $userId,
                        $famCode,
                        $ext,
                    ]);
                    if ($updMeta->rowCount() > 0) {
                        $row['meta_json'] = json_encode($meta, JSON_UNESCAPED_SLASHES);
                        $this->dispatchLocalWorkerProcess($cleanJobId, []);
                    }
                }
                return $this->formatJobResponse($row, false);
            }
            if (str_starts_with($ext, self::LOCAL_RUNNING_PREFIX)) {
                $staleTs = $this->extractRunningTimestamp($ext);
                if ($staleTs !== null && (time() - $staleTs) > self::STALE_LOCAL_JOB_SECONDS) {
                    $errMsg = 'Background video render timed out. Please try again.';
                    $upd = $pdo->prepare(
                        'UPDATE family_living_motion_jobs SET status = ?, error_message = ?, external_job_id = NULL WHERE job_id = ? AND user_id = ? AND fam_code = ? AND status = ?'
                    );
                    $upd->execute(['failed', $errMsg, $cleanJobId, $userId, $famCode, 'processing']);
                    $row['status'] = 'failed';
                    $row['error_message'] = $errMsg;
                    $row['external_job_id'] = null;
                }
                return $this->formatJobResponse($row, false);
            }
            $row = $this->pollTier1AndPersist($pdo, $row);
        }

        return $this->formatJobResponse($row, false);
    }

    /**
     * Claim and process the next pending local Tier-2 queued job (CLI daemon & cron-safe).
     */
    public function claimAndProcessNextJob(PDO $pdo, ?string $workerId = null): ?string
    {
        $this->ensureSchema($pdo);
        $this->recoverStaleLocalJobs($pdo);

        $stmt = $pdo->prepare(
            'SELECT job_id FROM family_living_motion_jobs WHERE status = ? AND external_job_id LIKE ? ORDER BY id ASC LIMIT 5'
        );
        $stmt->execute(['processing', self::LOCAL_QUEUE_PREFIX . '%']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $candidateJobId = trim((string)($r['job_id'] ?? ''));
            if ($candidateJobId !== '' && $this->processQueuedJob($pdo, $candidateJobId, $workerId)) {
                return $candidateJobId;
            }
        }
        return null;
    }

    /**
     * Fail cleanly any local Tier-2 job stuck in local_running or local_queue past STALE_LOCAL_JOB_SECONDS.
     */
    public function recoverStaleLocalJobs(PDO $pdo, int $staleSeconds = self::STALE_LOCAL_JOB_SECONDS): int
    {
        $stmt = $pdo->prepare(
            'SELECT job_id, external_job_id FROM family_living_motion_jobs WHERE status = ? AND external_job_id LIKE ?'
        );
        $stmt->execute(['processing', self::LOCAL_RUNNING_PREFIX . '%']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $recovered = 0;
        $now = time();

        foreach ($rows as $r) {
            $jobId = trim((string)($r['job_id'] ?? ''));
            $ext = (string)($r['external_job_id'] ?? '');
            $ts = $this->extractRunningTimestamp($ext);
            if ($jobId !== '' && $ts !== null && ($now - $ts) > $staleSeconds) {
                $upd = $pdo->prepare(
                    'UPDATE family_living_motion_jobs SET status = ?, error_message = ?, external_job_id = NULL WHERE job_id = ? AND status = ? AND external_job_id = ?'
                );
                $upd->execute(['failed', 'Background video render timed out. Please try again.', $jobId, 'processing', $ext]);
                if ($upd->rowCount() > 0) {
                    $recovered++;
                }
            }
        }

        $qStmt = $pdo->prepare(
            'SELECT job_id, external_job_id, meta_json, created_at FROM family_living_motion_jobs WHERE status = ? AND external_job_id LIKE ?'
        );
        $qStmt->execute(['processing', self::LOCAL_QUEUE_PREFIX . '%']);
        $qRows = $qStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($qRows as $qr) {
            $jobId = trim((string)($qr['job_id'] ?? ''));
            $ext = (string)($qr['external_job_id'] ?? '');
            $meta = json_decode((string)($qr['meta_json'] ?? '{}'), true);
            $queuedAtRaw = is_array($meta) ? ($meta['queued_at'] ?? null) : null;
            $queuedAt = is_numeric($queuedAtRaw)
                ? (int)$queuedAtRaw
                : (int)(strtotime((string)($qr['created_at'] ?? '')) ?: $now);
            if ($jobId !== '' && ($now - $queuedAt) > $staleSeconds) {
                $upd = $pdo->prepare(
                    'UPDATE family_living_motion_jobs SET status = ?, error_message = ?, external_job_id = NULL WHERE job_id = ? AND status = ? AND external_job_id = ?'
                );
                $upd->execute(['failed', 'Background video render timed out. Please try again.', $jobId, 'processing', $ext]);
                if ($upd->rowCount() > 0) {
                    $recovered++;
                }
            }
        }

        return $recovered;
    }

    /**
     * Atomically claim and execute a queued Tier-2 Living Motion render job outside HTTP PHP-FPM.
     */
    public function processQueuedJob(PDO $pdo, string $jobId, ?string $workerId = null): bool
    {
        $this->ensureSchema($pdo);
        $cleanJobId = trim($jobId);
        if (preg_match('/^lm_[a-f0-9]+$/i', $cleanJobId) !== 1) {
            return false;
        }

        $workerTag = preg_replace('/[^a-zA-Z0-9_\-]/', '', $workerId ?? ('w' . (int)getmypid())) ?: 'worker';
        $runningMarker = self::LOCAL_RUNNING_PREFIX . $workerTag . ':' . time();

        $claimStmt = $pdo->prepare(
            'UPDATE family_living_motion_jobs SET external_job_id = ? WHERE job_id = ? AND status = ? AND external_job_id = ?'
        );
        $claimStmt->execute([$runningMarker, $cleanJobId, 'processing', self::LOCAL_QUEUE_PREFIX . $cleanJobId]);
        if ($claimStmt->rowCount() !== 1) {
            return false;
        }

        $rowStmt = $pdo->prepare('SELECT * FROM family_living_motion_jobs WHERE job_id = ? LIMIT 1');
        $rowStmt->execute([$cleanJobId]);
        $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return false;
        }

        try {
            $meta = json_decode((string)($row['meta_json'] ?? '{}'), true);
            if (!is_array($meta)) {
                $meta = [];
            }

            $userId = (string)$row['user_id'];
            $famCode = (string)$row['fam_code'];
            $rawPreset = (string)($row['motion_preset'] ?? 'warm_smile');
            $isMemoryReel = ($rawPreset === 'memory_reel') || (($meta['mode'] ?? '') === 'memory_reel');
            $preset = $isMemoryReel ? 'memory_reel' : self::sanitisePreset($rawPreset);
            $presetMeta = self::PRESETS[$isMemoryReel ? 'warm_smile' : $preset];
            $outputFormat = self::sanitiseOutputFormat((string)($meta['output_format'] ?? 'portrait'));
            $groupPhoto = !$isMemoryReel && (bool)($meta['group_photo'] ?? self::isGroupPreset($preset));
            $faceBoxes = $isMemoryReel ? [] : GroupFaceTileCompositor::sanitiseFaceBoxes($meta['face_boxes'] ?? []);
            $customPrompt = (string)($meta['custom_prompt'] ?? '');
            $tributeText = (string)($meta['tribute_text'] ?? '');
            $voiceName = self::sanitiseVoice((string)($meta['voice_name'] ?? 'Kore'));
            $musicBed = self::sanitiseMusicBed((string)($meta['music_bed'] ?? 'none'));
            $restoreVintage = (bool)($meta['restore_vintage'] ?? false);
            $needsRestore = (bool)($meta['needs_restore'] ?? false);
            $cinematicPolish = array_key_exists('cinematic_polish', $meta) ? (bool)$meta['cinematic_polish'] : true;
            $burnCaptions = (bool)($meta['burn_captions'] ?? ($tributeText !== ''));
            $kfCacheKey = (string)($meta['kf_cache_key'] ?? '');
            $sourceW = max(128, (int)($meta['source_width'] ?? FamilyPortraitSynthesisService::TARGET_WIDTH));
            $sourceH = max(128, (int)($meta['source_height'] ?? FamilyPortraitSynthesisService::TARGET_HEIGHT));

            $storageDir = $this->ensureStorageDirectory();
            $realStorageBase = realpath($storageDir);
            if ($realStorageBase === false) {
                throw new InvalidArgumentException('Storage directory unavailable.');
            }
            $storagePrefix = $realStorageBase . DIRECTORY_SEPARATOR;

            $f0Url = (string)($row['poster_url'] ?? $meta['source_f0_rel'] ?? ('/public/uploads/heirloom-videos/' . $cleanJobId . '_f0.jpg'));
            $f0Name = basename($f0Url);
            $f0Abs = realpath($realStorageBase . '/' . $f0Name);
            if ($f0Abs === false || !str_starts_with($f0Abs, $storagePrefix) || !is_file($f0Abs)) {
                throw new InvalidArgumentException('Source portrait frame could not be located.');
            }
            $sourceJpeg = @file_get_contents($f0Abs);
            if (!is_string($sourceJpeg) || $sourceJpeg === '') {
                throw new InvalidArgumentException('Source portrait frame is empty.');
            }

            $audioUrl = !empty($row['audio_url']) ? (string)$row['audio_url'] : null;
            $audioAbsPath = null;
            if ($audioUrl !== null && str_starts_with($audioUrl, '/public/uploads/heirloom-videos/')) {
                $candAudio = realpath($realStorageBase . '/' . basename($audioUrl));
                if ($candAudio !== false && str_starts_with($candAudio, $storagePrefix) && is_file($candAudio)) {
                    $audioAbsPath = $candAudio;
                }
            }

            if ($isMemoryReel) {
                $reelUrls = $meta['reel_frame_urls'] ?? json_decode((string)($row['keyframes_json'] ?? '[]'), true);
                if (!is_array($reelUrls)) {
                    $reelUrls = [];
                }
                $totalReel = max(1, count($reelUrls));
                $this->updateJobProgress($pdo, $cleanJobId, 15, sprintf('Preparing photos (1/%d)…', $totalReel));

                /** @var list<string> $cleanReelUrls */
                $cleanReelUrls = [];
                /** @var list<string> $reelAbsPaths */
                $reelAbsPaths = [];
                $stepIdx = 0;
                foreach ($reelUrls as $rUrl) {
                    $stepIdx++;
                    if (!is_string($rUrl) || !str_starts_with($rUrl, '/public/uploads/heirloom-videos/') || str_contains($rUrl, '..')) {
                        continue;
                    }
                    $rAbs = realpath($realStorageBase . '/' . basename($rUrl));
                    if ($rAbs !== false && str_starts_with($rAbs, $storagePrefix) && is_file($rAbs) && filesize($rAbs) > 0) {
                        $cleanReelUrls[] = '/public/uploads/heirloom-videos/' . basename($rAbs);
                        $reelAbsPaths[] = $rAbs;
                        $pct = 15 + (int)round(($stepIdx / $totalReel) * 30);
                        $this->updateJobProgress($pdo, $cleanJobId, $pct, sprintf('Preparing photos (%d/%d)…', $stepIdx, $totalReel));
                    }
                }
                if (count($reelAbsPaths) < self::MEMORY_REEL_MIN_PHOTOS) {
                    throw new InvalidArgumentException('Memory Reel photos could not be located for processing.');
                }

                $this->updateJobProgress($pdo, $cleanJobId, 60, 'Generating voice & music…');
                if ($audioAbsPath === null && $tributeText !== '') {
                    $wavBytes = $this->synthesiseGeminiTts($tributeText, $voiceName);
                    if ($wavBytes !== null) {
                        $audName = $cleanJobId . '_tts.wav';
                        $audioAbsPath = $realStorageBase . '/' . $audName;
                        file_put_contents($audioAbsPath, $wavBytes);
                        $audioUrl = '/public/uploads/heirloom-videos/' . $audName;
                    }
                }

                $this->updateJobProgress($pdo, $cleanJobId, 78, 'Stitching final reel…');
                $videoUrl = null;
                $ffmpegCompiled = false;
                if (self::resolveFfmpegBinary() !== null) {
                    $mp4Name = $cleanJobId . '.mp4';
                    $mp4Abs = $realStorageBase . '/' . $mp4Name;
                    if ($this->compileMemoryReelMp4($reelAbsPaths, $audioAbsPath, $mp4Abs, [
                        'music_bed'     => $musicBed,
                        'caption_text'  => $tributeText,
                        'burn_captions' => $burnCaptions && $tributeText !== '',
                        'output_format' => $outputFormat,
                    ])) {
                        $ffmpegCompiled = true;
                        $videoUrl = $this->maybeUploadToR2($mp4Abs, 'heirloom-videos/' . $mp4Name) ?? ('/public/uploads/heirloom-videos/' . $mp4Name);
                    }
                }

                $hasOutputAudio = ($audioUrl !== null) || ($musicBed !== 'none');
                $meta['mode'] = 'memory_reel';
                $meta['provider_label'] = $ffmpegCompiled
                    ? 'ATG Memory Reel Engine (Ken Burns + Smooth Fade MP4)'
                    : 'Memory Reel Preview';
                $meta['label'] = 'Memory Reel';
                $meta['neural_frames'] = 0;
                $meta['ffmpeg_compiled'] = $ffmpegCompiled;
                $meta['keyframes_reused'] = false;
                $meta['face_tiles_used'] = 0;
                $meta['has_audio'] = $hasOutputAudio;
                $meta['photo_count'] = count($reelAbsPaths);
                $meta['queue_state'] = 'completed';
                $meta['completed_at'] = time();

                $updReel = $pdo->prepare(
                    'UPDATE family_living_motion_jobs
                     SET status = ?, progress_percent = 100, progress_label = ?, provider = ?, video_url = ?, audio_url = ?, keyframes_json = ?, meta_json = ?, external_job_id = NULL, error_message = NULL
                     WHERE job_id = ? AND user_id = ? AND fam_code = ?'
                );
                $updReel->execute([
                    'completed',
                    'Memory Reel ready!',
                    $ffmpegCompiled ? 'memory_reel_ffmpeg' : 'deterministic_local',
                    $videoUrl,
                    $audioUrl,
                    json_encode($cleanReelUrls, JSON_UNESCAPED_SLASHES),
                    json_encode($meta, JSON_UNESCAPED_SLASHES),
                    $cleanJobId,
                    $userId,
                    $famCode,
                ]);
                return true;
            }

            $this->updateJobProgress($pdo, $cleanJobId, 15, 'Preparing portrait…');
            if ($audioAbsPath === null && $tributeText !== '') {
                $wavBytes = $this->synthesiseGeminiTts($tributeText, $voiceName);
                if ($wavBytes !== null) {
                    $audName = $cleanJobId . '_tts.wav';
                    $audioAbsPath = $realStorageBase . '/' . $audName;
                    file_put_contents($audioAbsPath, $wavBytes);
                    $audioUrl = '/public/uploads/heirloom-videos/' . $audName;
                }
            }

            $reusedSources = $kfCacheKey !== '' ? $this->findReusableKeyframes($pdo, $userId, $famCode, $preset, $kfCacheKey) : null;
            $keyframesReused = false;
            $keyframeUrls = [];
            $keyframeAbsPaths = [];
            $neuralCount = 0;
            $faceTilesUsed = 0;
            /** @var list<array{x: float, y: float, w: float, h: float}> $usedFaceBoxes */
            $usedFaceBoxes = $faceBoxes;
            /** @var list<float> $staggerOffsets */
            $staggerOffsets = [];
            $restoreBeforeAbs = null;

            if (is_array($reusedSources) && count($reusedSources) >= 2) {
                $keyframesReused = true;
                foreach ($reusedSources as $slotIdx => $srcAbs) {
                    $slotName = $cleanJobId . '_f' . $slotIdx . '.jpg';
                    $slotAbs = $realStorageBase . '/' . $slotName;
                    if (@copy($srcAbs, $slotAbs)) {
                        $keyframeUrls[] = '/public/uploads/heirloom-videos/' . $slotName;
                        $keyframeAbsPaths[] = $slotAbs;
                        if ($slotIdx > 0) {
                            $neuralCount++;
                        }
                    }
                }
            }

            if (empty($keyframeAbsPaths)) {
                $this->updateJobProgress($pdo, $cleanJobId, 38, 'Generating neural motion frames…');
                $keyframesReused = false;
                $basePortraitJpeg = $needsRestore
                    ? $this->restoreAndColourisePortrait($sourceJpeg, $groupPhoto, $sourceW, $sourceH)
                    : $sourceJpeg;
                if ($needsRestore && $basePortraitJpeg !== $sourceJpeg) {
                    $origCandidate = $realStorageBase . '/' . $cleanJobId . '_orig.jpg';
                    if (@file_put_contents($origCandidate, $sourceJpeg) !== false) {
                        $restoreBeforeAbs = $origCandidate;
                    }
                    file_put_contents($f0Abs, $basePortraitJpeg);
                }

                if (count($faceBoxes) < 2 && ($groupPhoto || $preset === 'group_celebration' || $preset === 'warm_embrace')) {
                    $detectedQueuedFaces = $this->resolveGroupFaceBoxes($basePortraitJpeg, $faceBoxes, true);
                    if (count($detectedQueuedFaces) >= 2) {
                        $faceBoxes = $detectedQueuedFaces;
                        $usedFaceBoxes = $faceBoxes;
                    }
                }

                $generatedBytesList = null;
                if (
                    ($groupPhoto || count($faceBoxes) >= 2)
                    && GroupFaceTileCompositor::canCompositeGroupFaceTiles($faceBoxes, $sourceW, $sourceH)
                    && in_array($preset, array_merge(self::GROUP_ACTION_PRESETS, ['group_celebration', 'warm_embrace', 'warm_smile', 'joyful_laugh', 'loving_blessing', 'loving_gaze', 'celebrate_kiss', 'vintage_heirloom']), true)
                ) {
                    $tileOut = $this->generateGroupFaceTileKeyframes($basePortraitJpeg, $faceBoxes, $preset, $customPrompt, $sourceW, $sourceH, false);
                    if (count($tileOut['frames']) >= 2) {
                        $generatedBytesList = $tileOut['frames'];
                        $faceTilesUsed = $tileOut['face_tiles_used'];
                        $usedFaceBoxes = $tileOut['face_boxes_used'];
                        $staggerOffsets = $tileOut['stagger_offsets_sec'];
                    }
                }

                $isMultiPersonQueued = $groupPhoto || count($faceBoxes) >= 2;
                if ($generatedBytesList === null) {
                    $framePrompts = $presetMeta['frame_prompts'];
                    if ($isMultiPersonQueued && !self::isGroupPreset($preset)) {
                        foreach ($framePrompts as $i => $fp) {
                            $framePrompts[$i] = 'Multi-person family photograph — keep EVERY visible person (both left and right) outer head contour, hat brim, hair outline, neck, and shoulders 100% pixel-locked to the exact same position (ZERO leaning or sideways head shift), while animating EVERY serious or closed-mouth person into a clear, unmistakable warm genuine smile with softened happy eyes (NEVER remove, crop, or freeze any individual), keeping micro-expressions natural, NO heavy head turns, and 100% intact background: ' . $fp;
                        }
                    }
                    if ($customPrompt !== '') {
                        foreach ($framePrompts as $i => $fp) {
                            $framePrompts[$i] = $fp . ' User direction: ' . $customPrompt . '.';
                        }
                    }

                    $generatedBytesList = $this->generateKeyframesParallel($basePortraitJpeg, $framePrompts, $isMultiPersonQueued, $sourceW, $sourceH);
                }
                $keyframeUrls = [$f0Url];
                $keyframeAbsPaths = [$f0Abs];
                $neuralCount = 0;

                foreach ($generatedBytesList as $idx => $kfBytes) {
                    if (is_string($kfBytes) && $kfBytes !== '') {
                        if ($faceTilesUsed === 0 && !GroupFaceTileCompositor::isCoherentKeyframe($basePortraitJpeg, $kfBytes, $faceBoxes)) {
                            continue;
                        }
                        if ($faceTilesUsed === 0 && count($faceBoxes) >= 2 && $preset !== 'talk_tribute') {
                            $stabMulti = GroupFaceTileCompositor::stabiliseMultiFaceKeyframe($basePortraitJpeg, $kfBytes, $faceBoxes);
                            if (is_string($stabMulti) && $stabMulti !== '') {
                                $kfBytes = $stabMulti;
                            }
                        }
                        if ($preset === 'talk_tribute' && !$groupPhoto && count($faceBoxes) >= 1) {
                            $stabilised = GroupFaceTileCompositor::stabiliseSpeakingKeyframe($basePortraitJpeg, $kfBytes, $faceBoxes[0]);
                            if (is_string($stabilised) && $stabilised !== '') {
                                $kfBytes = $stabilised;
                            }
                        }
                        $neuralCount++;
                        $kfName = $cleanJobId . '_f' . ($idx + 1) . '.jpg';
                        $kfAbs = $realStorageBase . '/' . $kfName;
                        file_put_contents($kfAbs, $kfBytes);
                        $keyframeUrls[] = '/public/uploads/heirloom-videos/' . $kfName;
                        $keyframeAbsPaths[] = $kfAbs;
                    }
                }

                if (count($keyframeAbsPaths) < 2) {
                    $hasVoiceForLocal = ($audioAbsPath !== null && is_file($audioAbsPath) && filesize($audioAbsPath) > 0) || $tributeText !== '';
                    $localSingle = $this->generateSingleFaceLocalKeyframes($basePortraitJpeg, $usedFaceBoxes, $preset, $sourceW, $sourceH, $hasVoiceForLocal);
                    if (count($localSingle['frames']) >= 2) {
                        foreach ($localSingle['frames'] as $lIdx => $lBytes) {
                            $kfName = $cleanJobId . '_f' . ($lIdx + 1) . '.jpg';
                            $kfAbs = $realStorageBase . '/' . $kfName;
                            if (@file_put_contents($kfAbs, $lBytes) !== false) {
                                $keyframeUrls[] = '/public/uploads/heirloom-videos/' . $kfName;
                                $keyframeAbsPaths[] = $kfAbs;
                            }
                        }
                        if ($localSingle['face_boxes_used'] !== [] && $usedFaceBoxes === []) {
                            $usedFaceBoxes = $localSingle['face_boxes_used'];
                        }
                        $faceTilesUsed = max($faceTilesUsed, 1);
                    }
                }
            }

            $visemeAnalysis = null;
            $visemeTimeline = null;
            if ($audioAbsPath !== null && is_file($audioAbsPath) && filesize($audioAbsPath) > 0) {
                $this->updateJobProgress($pdo, $cleanJobId, 65, 'Syncing voice & music…');
                $probedDur = $this->probeAudioDurationSec($audioAbsPath);
                $targetDurForVis = ($probedDur !== null && $probedDur > 0.1)
                    ? max(2.5, min(30.0, round($probedDur + 0.6, 2)))
                    : null;
                $visemeAnalysis = $this->analyzeAudioVisemeTimeline($audioAbsPath, $targetDurForVis, PcmVisemeAnalyzer::DEFAULT_FPS);
                if ($visemeAnalysis !== null) {
                    $visemeTimeline = PcmVisemeAnalyzer::toCompactClientTimeline($visemeAnalysis);
                }
            }

            $this->updateJobProgress($pdo, $cleanJobId, 82, 'Compiling final H.264 video…');
            $videoUrl = null;
            $ffmpegCompiled = false;
            if (count($keyframeAbsPaths) >= 2 && self::resolveFfmpegBinary() !== null) {
                $mp4Name = $cleanJobId . '.mp4';
                $mp4Abs = $realStorageBase . '/' . $mp4Name;
                $compileOpts = [
                    'cinematic_polish'     => $cinematicPolish,
                    'music_bed'            => $musicBed,
                    'caption_text'         => $tributeText,
                    'burn_captions'        => $burnCaptions,
                    'output_format'        => $outputFormat,
                    'group_photo'          => $groupPhoto,
                    'face_boxes'           => $usedFaceBoxes,
                    'viseme_analysis'      => $visemeAnalysis,
                    'restore_before_frame' => $restoreBeforeAbs,
                ];
                if ($this->compileOpticalFlowMp4($keyframeAbsPaths, $audioAbsPath, $mp4Abs, $preset, $compileOpts)) {
                    $ffmpegCompiled = true;
                    $videoUrl = $this->maybeUploadToR2($mp4Abs, 'heirloom-videos/' . $mp4Name) ?? ('/public/uploads/heirloom-videos/' . $mp4Name);
                }
            }
            if ($restoreBeforeAbs !== null && is_file($restoreBeforeAbs)) {
                @unlink($restoreBeforeAbs);
            }

            $hasOutputAudio = ($audioUrl !== null) || ($musicBed !== 'none');
            $finalProvider = $neuralCount > 0 ? 'gemini_neural_motion' : 'deterministic_local';
            $meta['provider_label'] = $neuralCount > 0
                ? (self::resolveFfmpegBinary() !== null ? 'ATG Neural Keyframes + Optical-Flow MP4' : 'ATG Neural Keyframes + WebGL2 Delaunay Morph')
                : ($faceTilesUsed >= 2
                    ? 'ATG Voronoi Per-Face Tile Motion'
                    : ($ffmpegCompiled ? 'Sovereign In-House Motion + H.264 MP4' : 'Sovereign Local Face-Mesh Morph'));
            $meta['neural_frames'] = $neuralCount;
            $meta['ffmpeg_compiled'] = $ffmpegCompiled;
            $meta['keyframes_reused'] = $keyframesReused;
            $meta['face_tiles_used'] = $faceTilesUsed;
            $meta['face_boxes_used'] = $usedFaceBoxes;
            $meta['stagger_offsets_sec'] = $staggerOffsets;
            $meta['pre_zoompan_frames'] = $keyframeUrls;
            $meta['has_audio'] = $hasOutputAudio;
            $meta['viseme_timeline'] = $visemeTimeline;
            $meta['needs_restore'] = false;
            $meta['queue_state'] = 'completed';
            $meta['completed_at'] = time();

            $upd = $pdo->prepare(
                'UPDATE family_living_motion_jobs
                 SET status = ?, progress_percent = 100, progress_label = ?, provider = ?, video_url = ?, audio_url = ?, keyframes_json = ?, meta_json = ?, external_job_id = NULL, error_message = NULL
                 WHERE job_id = ? AND user_id = ? AND fam_code = ?'
            );
            $upd->execute([
                'completed',
                'Living Video ready!',
                $finalProvider,
                $videoUrl,
                $audioUrl,
                json_encode($keyframeUrls, JSON_UNESCAPED_SLASHES),
                json_encode($meta, JSON_UNESCAPED_SLASHES),
                $cleanJobId,
                $userId,
                $famCode,
            ]);

            return true;
        } catch (Throwable $e) {
            error_log('[LivingMotionVideoService::processQueuedJob] ' . $cleanJobId . ': ' . $e->getMessage());
            $failUpd = $pdo->prepare(
                'UPDATE family_living_motion_jobs SET status = ?, error_message = ?, external_job_id = NULL WHERE job_id = ?'
            );
            $failUpd->execute(['failed', 'Unable to compile Living Motion video. Please try again.', $cleanJobId]);
            return false;
        }
    }

    /**
     * Decide whether Tier-2 generation should be queued to the background worker instead of running inline.
     *
     * @param array<string, mixed> $payload
     */
    private function shouldEnqueueTier2(array $payload, bool $forceLocal): bool
    {
        if ($forceLocal || !empty($payload['sync'])) {
            return false;
        }
        if (array_key_exists('async_queue', $payload)) {
            return (bool)$payload['async_queue'];
        }
        if ($this->httpTransport !== null) {
            return false;
        }
        $workerMode = strtolower(self::readEnv('LIVING_MOTION_WORKER_MODE'));
        if ($workerMode !== 'daemon_only' && !self::canSpawnDetachedWorker()) {
            return false;
        }
        $envFlag = strtolower(self::readEnv('LIVING_MOTION_ASYNC_QUEUE'));
        if (in_array($envFlag, ['0', 'false', 'off', 'no'], true)) {
            return false;
        }
        if (in_array($envFlag, ['1', 'true', 'on', 'yes'], true)) {
            return true;
        }
        return PHP_SAPI !== 'cli' && strtolower(self::readEnv('APP_ENV')) !== 'testing';
    }

    private static function canSpawnDetachedWorker(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', strtolower((string)ini_get('disable_functions'))));
        if (in_array('exec', $disabled, true)) {
            return false;
        }
        $workerScript = dirname(__DIR__, 2) . '/scripts/living_motion_worker.php';
        return is_file($workerScript);
    }

    /**
     * Persist a queued Tier-2 job row and spawn a detached CLI worker when allowed.
     *
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function enqueueLocalTier2Job(
        PDO $pdo,
        string $userId,
        string $famCode,
        string $jobId,
        string $cacheKey,
        string $preset,
        string $presetLabel,
        string $f0Url,
        ?string $audioUrl,
        array $meta,
        array $payload
    ): array {
        $initialProgressLabel = $preset === 'memory_reel' ? 'Queued Memory Reel…' : 'Queued Living Motion render…';
        $ins = $pdo->prepare(
            'INSERT INTO family_living_motion_jobs
             (job_id, user_id, fam_code, cache_key, provider, motion_preset, status, progress_percent, progress_label, external_job_id, video_url, poster_url, audio_url, keyframes_json, meta_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?)'
        );
        $ins->execute([
            $jobId,
            $userId,
            $famCode,
            $cacheKey,
            'gemini_neural_motion',
            $preset,
            'processing',
            10,
            $initialProgressLabel,
            self::LOCAL_QUEUE_PREFIX . $jobId,
            $f0Url,
            $audioUrl,
            json_encode([$f0Url], JSON_UNESCAPED_SLASHES),
            json_encode($meta, JSON_UNESCAPED_SLASHES),
        ]);

        $this->dispatchLocalWorkerProcess($jobId, $payload);

        return [
            'success'          => true,
            'job_id'           => $jobId,
            'status'           => 'processing',
            'queue_state'      => 'queued',
            'progress_percent' => 10,
            'progress_label'   => $initialProgressLabel,
            'provider'         => 'gemini_neural_motion',
            'provider_label'   => (string)($meta['provider_label'] ?? 'ATG Neural Keyframes + Optical-Flow MP4'),
            'motion_preset'    => $preset,
            'label'            => $presetLabel,
            'video_url'        => null,
            'poster_url'       => $f0Url,
            'audio_url'        => $audioUrl,
            'has_audio'        => (bool)($meta['has_audio'] ?? false),
            'music_bed'        => (string)($meta['music_bed'] ?? 'none'),
            'output_format'    => (string)($meta['output_format'] ?? 'portrait'),
            'group_photo'      => (bool)($meta['group_photo'] ?? false),
            'aspect_ratio'     => (string)($meta['aspect_ratio'] ?? '8:9'),
            'width'            => (int)($meta['width'] ?? FamilyPortraitSynthesisService::TARGET_WIDTH),
            'height'           => (int)($meta['height'] ?? FamilyPortraitSynthesisService::TARGET_HEIGHT),
            'keyframes_reused' => false,
            'keyframes'        => [$f0Url],
            'neural_frames'    => 0,
            'ffmpeg_compiled'  => false,
            'cached'           => false,
        ];
    }

    /**
     * Spawn detached scripts/living_motion_worker.php so FFmpeg compilation runs outside PHP-FPM.
     *
     * @param array<string, mixed> $payload
     */
    private function dispatchLocalWorkerProcess(string $jobId, array $payload): void
    {
        if (!empty($payload['skip_worker_spawn'])) {
            return;
        }
        $workerMode = strtolower(self::readEnv('LIVING_MOTION_WORKER_MODE'));
        if ($workerMode === 'daemon_only') {
            return;
        }
        if (strtolower(self::readEnv('APP_ENV')) === 'testing' && empty($payload['allow_worker_spawn'])) {
            return;
        }
        if (!function_exists('exec') || preg_match('/^lm_[a-f0-9]+$/i', $jobId) !== 1) {
            return;
        }
        $workerScript = realpath(dirname(__DIR__, 2) . '/scripts/living_motion_worker.php');
        if ($workerScript === false || !is_file($workerScript)) {
            return;
        }
        $phpCli = self::resolvePhpCliBinary();
        $cmd = sprintf(
            '%s %s --job=%s > /dev/null 2>&1 &',
            escapeshellarg($phpCli),
            escapeshellarg($workerScript),
            escapeshellarg($jobId)
        );
        @exec($cmd);
    }

    private function extractRunningTimestamp(string $externalJobId): ?int
    {
        if (!str_starts_with($externalJobId, self::LOCAL_RUNNING_PREFIX)) {
            return null;
        }
        $pos = strrpos($externalJobId, ':');
        if ($pos === false) {
            return null;
        }
        $tsStr = substr($externalJobId, $pos + 1);
        return ctype_digit($tsStr) ? (int)$tsStr : null;
    }

    private static function resolvePhpCliBinary(): string
    {
        if (PHP_SAPI === 'cli' && is_executable(PHP_BINARY)) {
            return PHP_BINARY;
        }

        $candidates = [];
        if (defined('PHP_BINDIR')) {
            $candidates[] = rtrim(PHP_BINDIR, '/') . '/php';
        }
        if (defined('PHP_BINARY')) {
            $binDir = dirname(PHP_BINARY);
            $candidates[] = $binDir . '/php';
            $candidates[] = dirname($binDir) . '/bin/php';
        }

        $verMajorMinor = PHP_MAJOR_VERSION . PHP_MINOR_VERSION;
        $verDot = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        array_push(
            $candidates,
            '/opt/alt/php' . $verMajorMinor . '/usr/bin/php',
            '/opt/cpanel/ea-php' . $verMajorMinor . '/root/usr/bin/php',
            '/usr/local/lsws/lsphp' . $verMajorMinor . '/bin/php',
            '/opt/homebrew/bin/php',
            '/opt/homebrew/opt/php@' . $verDot . '/bin/php',
            '/usr/local/bin/php',
            '/usr/bin/php'
        );

        foreach (array_unique($candidates) as $candidate) {
            if (!is_file($candidate) || !is_executable($candidate)) {
                continue;
            }
            $base = strtolower(basename($candidate));
            if ($base === 'php' || str_starts_with($base, 'php8') || str_starts_with($base, 'ea-php') || str_starts_with($base, 'alt-php')) {
                return $candidate;
            }
        }
        return 'php';
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatJobResponse(array $row, bool $cached): array
    {
        $keyframes = json_decode((string)($row['keyframes_json'] ?? '[]'), true);
        $meta = json_decode((string)($row['meta_json'] ?? '{}'), true);
        if (!is_array($meta)) {
            $meta = [];
        }
        $preset = (string)($row['motion_preset'] ?? 'warm_smile');
        $isMemoryReel = ($preset === 'memory_reel') || (($meta['mode'] ?? '') === 'memory_reel');
        $presetLabel = $isMemoryReel
            ? 'Memory Reel'
            : (self::PRESETS[$preset]['label'] ?? self::PRESETS['warm_smile']['label']);

        $statusStr = (string)$row['status'];
        $defaultPct = $statusStr === 'completed' ? 100 : ($statusStr === 'failed' ? 0 : 10);
        $defaultProgLabel = $statusStr === 'completed'
            ? ($isMemoryReel ? 'Memory Reel ready!' : 'Living Video ready!')
            : ($statusStr === 'failed' ? 'Generation failed' : 'Processing…');
        $rawPct = $row['progress_percent'] ?? null;
        $progressPct = is_numeric($rawPct) ? max(0, min(100, (int)$rawPct)) : $defaultPct;
        $progressLabel = is_string($row['progress_label'] ?? null) && trim((string)$row['progress_label']) !== ''
            ? (string)$row['progress_label']
            : $defaultProgLabel;

        return [
            'success'          => $statusStr !== 'failed',
            'job_id'           => (string)$row['job_id'],
            'status'           => $statusStr,
            'progress_percent' => $progressPct,
            'progress_label'   => $progressLabel,
            'mode'             => (string)($meta['mode'] ?? ($isMemoryReel ? 'memory_reel' : 'single')),
            'provider'         => (string)$row['provider'],
            'provider_label'   => (string)($meta['provider_label'] ?? $row['provider']),
            'motion_preset'    => $preset,
            'label'            => (string)($meta['label'] ?? $presetLabel),
            'video_url'        => $row['video_url'] ?: null,
            'poster_url'       => $row['poster_url'] ?: null,
            'audio_url'        => $row['audio_url'] ?: null,
            'has_audio'        => (bool)($meta['has_audio'] ?? !empty($row['audio_url'])),
            'music_bed'        => (string)($meta['music_bed'] ?? 'none'),
            'output_format'    => (string)($meta['output_format'] ?? 'portrait'),
            'group_photo'         => !$isMemoryReel && (bool)($meta['group_photo'] ?? self::isGroupPreset($preset)),
            'face_tiles_used'     => (int)($meta['face_tiles_used'] ?? 0),
            'face_boxes_used'     => is_array($meta['face_boxes_used'] ?? null) ? $meta['face_boxes_used'] : (is_array($meta['face_boxes'] ?? null) ? $meta['face_boxes'] : []),
            'stagger_offsets_sec' => is_array($meta['stagger_offsets_sec'] ?? null) ? $meta['stagger_offsets_sec'] : [],
            'aspect_ratio'        => (string)($meta['aspect_ratio'] ?? '8:9'),
            'width'               => (int)($meta['width'] ?? FamilyPortraitSynthesisService::TARGET_WIDTH),
            'height'              => (int)($meta['height'] ?? FamilyPortraitSynthesisService::TARGET_HEIGHT),
            'keyframes_reused'    => (bool)($meta['keyframes_reused'] ?? false),
            'keyframes'           => is_array($keyframes) ? $keyframes : [],
            'pre_zoompan_frames'  => is_array($meta['pre_zoompan_frames'] ?? null) ? $meta['pre_zoompan_frames'] : (is_array($keyframes) ? $keyframes : []),
            'photo_count'      => (int)($meta['photo_count'] ?? (is_array($keyframes) ? count($keyframes) : 0)),
            'viseme_timeline'  => is_array($meta['viseme_timeline'] ?? null) ? $meta['viseme_timeline'] : null,
            'neural_frames'    => (int)($meta['neural_frames'] ?? 0),
            'ffmpeg_compiled'  => (bool)($meta['ffmpeg_compiled'] ?? false),
            'queue_state'      => (string)($meta['queue_state'] ?? ''),
            'error'            => $row['error_message'] ?: null,
            'cached'           => $cached,
        ];
    }

    /**
     * Find reusable verified keyframe files from an earlier completed job for the same user, family & photo.
     *
     * @return list<string>|null Absolute paths [F0, F1, ...] on disk
     */
    private function findReusableKeyframes(PDO $pdo, string $userId, string $famCode, string $preset, string $kfCacheKey): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT keyframes_json, meta_json
             FROM family_living_motion_jobs
             WHERE user_id = ? AND fam_code = ? AND motion_preset = ? AND status = ?
             ORDER BY id DESC
             LIMIT 25'
        );
        $stmt->execute([$userId, $famCode, $preset, 'completed']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return null;
        }

        $root = dirname(__DIR__, 2);
        $expectedBase = realpath($root . '/' . self::STORAGE_SUBDIR);
        if ($expectedBase === false) {
            return null;
        }

        foreach ($rows as $row) {
            $meta = json_decode((string)($row['meta_json'] ?? '{}'), true);
            if (!is_array($meta) || ($meta['kf_cache_key'] ?? '') !== $kfCacheKey || (int)($meta['neural_frames'] ?? 0) <= 0) {
                continue;
            }
            $kfs = json_decode((string)($row['keyframes_json'] ?? '[]'), true);
            if (!is_array($kfs) || count($kfs) < 2) {
                continue;
            }
            $absList = [];
            $valid = true;
            foreach ($kfs as $kfUrl) {
                if (!is_string($kfUrl) || !str_starts_with($kfUrl, '/public/uploads/heirloom-videos/') || str_contains($kfUrl, '..')) {
                    $valid = false;
                    break;
                }
                $real = realpath($root . $kfUrl);
                if ($real === false || !str_starts_with($real, $expectedBase . DIRECTORY_SEPARATOR) || !is_file($real) || filesize($real) < 256) {
                    $valid = false;
                    break;
                }
                $absList[] = $real;
            }
            if ($valid && count($absList) >= 2) {
                return $absList;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function jobAssetsExist(array $row): bool
    {
        $root = dirname(__DIR__, 2);
        $videoUrl = (string)($row['video_url'] ?? '');
        if ($videoUrl !== '' && str_starts_with($videoUrl, '/public/uploads/')) {
            if (!is_file($root . $videoUrl)) {
                return false;
            }
        }
        $keyframes = json_decode((string)($row['keyframes_json'] ?? '[]'), true);
        if (!is_array($keyframes) || empty($keyframes)) {
            return false;
        }
        foreach ($keyframes as $kf) {
            if (is_string($kf) && str_starts_with($kf, '/public/uploads/') && !is_file($root . $kf)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Dispatch to Tier 1 Cloud I2V provider or self-hosted GPU sidecar when configured.
     *
     * @param array<string, mixed> $options
     * @return array{status: string, external_job_id?: string, video_url?: string, provider_label?: string}|null
     */
    private function dispatchTier1Job(
        string $provider,
        string $jpegBytes,
        string $prompt,
        ?string $audioAbsPath,
        ?string $audioUrl,
        array $options = []
    ): ?array {
        $dataUri = 'data:image/jpeg;base64,' . base64_encode($jpegBytes);
        $outputFormat = self::sanitiseOutputFormat((string)($options['output_format'] ?? 'portrait'));
        $groupPhoto = (bool)($options['group_photo'] ?? false);
        $jobId = (string)($options['job_id'] ?? ('lm_' . bin2hex(random_bytes(8))));

        if ($provider === 'fal_kling') {
            $falKey = self::readEnv('FAL_KEY');
            if ($falKey === '' || !self::isCloudVideoEnabled('LIVING_MOTION_USE_FAL_VIDEO')) {
                return null;
            }
            $useAudio = $audioAbsPath !== null && is_file($audioAbsPath);
            $defaultFalModel = 'fal-ai/kling-video/v2.1/standard/image-to-video';
            $envFalModel = trim(self::readEnv('FAL_VIDEO_MODEL'));
            $falModel = ($envFalModel !== '' && preg_match('#^[a-z0-9][a-z0-9._/-]{2,120}$#i', $envFalModel) === 1 && !str_contains($envFalModel, '..'))
                ? ltrim($envFalModel, '/')
                : $defaultFalModel;
            $endpoint = $useAudio
                ? 'https://queue.fal.run/fal-ai/bytedance/omnihuman'
                : 'https://queue.fal.run/' . $falModel;
            $falAspect = $outputFormat === 'story_9_16' ? '9:16' : ($groupPhoto ? '16:9' : '3:4');
            $body = $useAudio
                ? [
                    'image_url' => $dataUri,
                    'audio_url' => 'data:audio/wav;base64,' . base64_encode((string)file_get_contents($audioAbsPath)),
                ]
                : [
                    'prompt'       => $prompt,
                    'image_url'    => $dataUri,
                    'duration'     => '5',
                    'aspect_ratio' => $falAspect,
                ];
            $res = $this->httpPostJson($endpoint, ['Authorization: Key ' . $falKey], (string)json_encode($body), 20);
            $decoded = json_decode($res['body'], true);
            if ($res['code'] >= 200 && $res['code'] < 300 && !empty($decoded['status_url'])) {
                return [
                    'status'          => 'processing',
                    'external_job_id' => 'fal:' . (string)$decoded['status_url'],
                ];
            }
        } elseif ($provider === 'veo') {
            $veoKey = self::readEnv('VEO_API_KEY');
            if ($veoKey === '') {
                return null;
            }
            $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/veo-3.1-fast-generate-preview:predictLongRunning';
            $veoAspect = ($outputFormat === 'story_9_16') ? '9:16' : ($groupPhoto ? '16:9' : '9:16');
            $body = [
                'instances' => [
                    [
                        'prompt' => $prompt,
                        'image'  => [
                            'bytesBase64Encoded' => base64_encode($jpegBytes),
                            'mimeType'           => 'image/jpeg',
                        ],
                    ],
                ],
                'parameters' => [
                    'sampleCount'     => 1,
                    'aspectRatio'     => $veoAspect,
                    'durationSeconds' => 5,
                ],
            ];
            $res = $this->httpPostJson($endpoint, ['x-goog-api-key: ' . $veoKey], (string)json_encode($body), 20);
            $decoded = json_decode($res['body'], true);
            if ($res['code'] >= 200 && $res['code'] < 300 && !empty($decoded['name'])) {
                return [
                    'status'          => 'processing',
                    'external_job_id' => 'veo:' . (string)$decoded['name'],
                ];
            }
        } elseif ($provider === 'replicate') {
            $repKey = self::readEnv('REPLICATE_API_TOKEN');
            if ($repKey === '' || !self::isCloudVideoEnabled('LIVING_MOTION_USE_REPLICATE_VIDEO')) {
                return null;
            }
            $endpoint = 'https://api.replicate.com/v1/models/kwaivgi/kling-v2.1/predictions';
            $body = [
                'input' => [
                    'prompt'       => $prompt,
                    'start_image'  => $dataUri,
                    'duration'     => 5,
                    'aspect_ratio' => $outputFormat === 'story_9_16' ? '9:16' : ($groupPhoto ? '16:9' : '3:4'),
                ],
            ];
            $res = $this->httpPostJson($endpoint, ['Authorization: Bearer ' . $repKey], (string)json_encode($body), 20);
            $decoded = json_decode($res['body'], true);
            if ($res['code'] >= 200 && $res['code'] < 300 && !empty($decoded['urls']['get'])) {
                return [
                    'status'          => 'processing',
                    'external_job_id' => 'replicate:' . (string)$decoded['urls']['get'],
                ];
            }
        } elseif ($provider === 'sidecar') {
            $sidecarUrl = self::readEnv('ATG_VIDEO_SIDECAR_URL');
            if (!self::isValidSidecarBaseUrl($sidecarUrl)) {
                return null;
            }

            $audioDataUri = null;
            if ($audioAbsPath !== null && is_file($audioAbsPath) && filesize($audioAbsPath) > 0 && filesize($audioAbsPath) <= self::MAX_AUDIO_BYTES) {
                $audioRaw = @file_get_contents($audioAbsPath);
                if (is_string($audioRaw) && $audioRaw !== '') {
                    $ext = strtolower(pathinfo($audioAbsPath, PATHINFO_EXTENSION));
                    $aMime = match ($ext) {
                        'mp3'   => 'audio/mpeg',
                        'webm'  => 'audio/webm',
                        'ogg'   => 'audio/ogg',
                        'm4a'   => 'audio/mp4',
                        default => 'audio/wav',
                    };
                    $audioDataUri = 'data:' . $aMime . ';base64,' . base64_encode($audioRaw);
                }
            }

            $sidecarDur = 5.0;
            if ($audioAbsPath !== null && is_file($audioAbsPath)) {
                $probedAudioDur = $this->probeAudioDurationSec($audioAbsPath);
                if ($probedAudioDur !== null && $probedAudioDur > 0.5) {
                    $sidecarDur = max(4.0, min(30.0, round($probedAudioDur, 2)));
                }
            }

            $bodyArr = [
                'job_id'           => $jobId,
                'image_data_uri'   => $dataUri,
                'prompt'           => $prompt,
                'motion_preset'    => (string)($options['motion_preset'] ?? 'warm_smile'),
                'group_photo'      => $groupPhoto,
                'output_format'    => $outputFormat,
                'aspect_ratio'     => (string)($options['aspect_ratio'] ?? ($outputFormat === 'story_9_16' ? '9:16' : '8:9')),
                'duration_sec'     => $sidecarDur,
                'audio_url'        => $audioUrl,
                'audio_base64'     => $audioDataUri,
                'tribute_text'     => (string)($options['tribute_text'] ?? ''),
                'music_bed'        => (string)($options['music_bed'] ?? 'none'),
                'burn_captions'    => (bool)($options['burn_captions'] ?? false),
                'cinematic_polish' => (bool)($options['cinematic_polish'] ?? true),
            ];
            $jsonBody = (string)json_encode($bodyArr, JSON_UNESCAPED_SLASHES);
            $headers = $this->buildSidecarAuthHeaders($jsonBody);
            $timeout = max(5, min(120, (int)(self::readEnv('ATG_VIDEO_SIDECAR_TIMEOUT') ?: 30)));

            $res = $this->httpPostJson(rtrim($sidecarUrl, '/') . '/api/image-to-video', $headers, $jsonBody, $timeout);
            $decoded = json_decode($res['body'], true);
            if ($res['code'] < 200 || $res['code'] >= 300 || !is_array($decoded)) {
                return null;
            }

            $sidecarLabel = !empty($decoded['backend'])
                ? ('ATG Sovereign GPU Sidecar (' . trim(strip_tags((string)$decoded['backend'])) . ')')
                : 'ATG Sovereign GPU Sidecar';

            // 1. Synchronous inline base64 MP4 response (zero outbound download hop)
            if (!empty($decoded['video_base64']) && is_string($decoded['video_base64'])) {
                $rawB64 = preg_replace('#^data:video/[a-z0-9.+-]+;base64,#i', '', trim($decoded['video_base64'])) ?? '';
                $videoBytes = base64_decode($rawB64, true);
                if (is_string($videoBytes)) {
                    $localUrl = $this->storeValidatedVideoBytes($videoBytes, $jobId);
                    if ($localUrl !== null) {
                        return [
                            'status'         => 'completed',
                            'video_url'      => $localUrl,
                            'provider_label' => $sidecarLabel,
                        ];
                    }
                }
            }

            // 2. Synchronous completed video_url (origin-pinned to ATG_VIDEO_SIDECAR_URL)
            if (!empty($decoded['video_url']) && is_string($decoded['video_url'])) {
                $localUrl = $this->downloadValidatedSidecarMp4($sidecarUrl, (string)$decoded['video_url'], $jobId);
                if ($localUrl !== null) {
                    return [
                        'status'         => 'completed',
                        'video_url'      => $localUrl,
                        'provider_label' => $sidecarLabel,
                    ];
                }
            }

            // 3. Asynchronous GPU queue job (polled via GET /api/jobs/{remoteId})
            $remoteStatus = strtolower((string)($decoded['status'] ?? ''));
            $remoteJobId = trim((string)($decoded['job_id'] ?? ''));
            if (in_array($remoteStatus, ['processing', 'queued', 'pending'], true) && $remoteJobId !== '' && preg_match('/^[a-zA-Z0-9_\-]{3,96}$/', $remoteJobId) === 1) {
                return [
                    'status'          => 'processing',
                    'external_job_id' => 'sidecar:' . $remoteJobId,
                    'provider_label'  => $sidecarLabel,
                ];
            }
        }

        return null;
    }

    /**
     * Poll Tier 1 upstream job status and download validated MP4 locally on completion.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function pollTier1AndPersist(PDO $pdo, array $row): array
    {
        $ext = (string)($row['external_job_id'] ?? '');
        $jobId = (string)$row['job_id'];
        $remoteVideoUrl = null;
        $inlineVideoBytes = null;
        $isSidecarJob = false;
        $failedMessage = null;

        if (str_starts_with($ext, 'fal:')) {
            $statusUrl = substr($ext, 4);
            $falKey = self::readEnv('FAL_KEY');
            if (preg_match('#^https://queue\.fal\.run/#i', $statusUrl) === 1 && $falKey !== '') {
                $res = $this->httpGet($statusUrl, ['Authorization: Key ' . $falKey], 12);
                $d = json_decode($res['body'], true);
                if (($d['status'] ?? '') === 'COMPLETED' && !empty($d['response_url'])) {
                    $respUrl = (string)$d['response_url'];
                    if (preg_match('#^https://queue\.fal\.run/#i', $respUrl) === 1) {
                        $outRes = $this->httpGet($respUrl, ['Authorization: Key ' . $falKey], 15);
                        $outJson = json_decode($outRes['body'], true);
                        $remoteVideoUrl = $outJson['video']['url'] ?? null;
                    }
                } elseif (($d['status'] ?? '') === 'FAILED') {
                    $failedMessage = 'External video provider could not process this portrait.';
                }
            }
        } elseif (str_starts_with($ext, 'veo:')) {
            $opName = substr($ext, 4);
            $veoKey = self::readEnv('VEO_API_KEY');
            if ($veoKey !== '' && preg_match('#^[a-zA-Z0-9_\-/]+$#', $opName) === 1) {
                $opUrl = 'https://generativelanguage.googleapis.com/v1beta/' . ltrim($opName, '/');
                $res = $this->httpGet($opUrl, ['x-goog-api-key: ' . $veoKey], 12);
                $d = json_decode($res['body'], true);
                if (!empty($d['done'])) {
                    $remoteVideoUrl = $d['response']['generateVideoResponse']['generatedSamples'][0]['video']['uri'] ?? null;
                    if ($remoteVideoUrl === null) {
                        $failedMessage = 'Veo video generation did not return a playable clip.';
                    }
                }
            }
        } elseif (str_starts_with($ext, 'replicate:')) {
            $getUrl = substr($ext, 10);
            $repKey = self::readEnv('REPLICATE_API_TOKEN');
            if (preg_match('#^https://api\.replicate\.com/#i', $getUrl) === 1 && $repKey !== '') {
                $res = $this->httpGet($getUrl, ['Authorization: Bearer ' . $repKey], 12);
                $d = json_decode($res['body'], true);
                if (($d['status'] ?? '') === 'succeeded') {
                    $out = $d['output'] ?? null;
                    $remoteVideoUrl = is_array($out) ? ($out[0] ?? null) : (is_string($out) ? $out : null);
                } elseif (in_array(($d['status'] ?? ''), ['failed', 'canceled'], true)) {
                    $failedMessage = 'Replicate video job did not complete.';
                }
            }
        } elseif (str_starts_with($ext, 'sidecar:')) {
            $isSidecarJob = true;
            $remoteJobId = substr($ext, 8);
            $sidecarUrl = self::readEnv('ATG_VIDEO_SIDECAR_URL');
            if (!self::isValidSidecarBaseUrl($sidecarUrl) || preg_match('/^[a-zA-Z0-9_\-]{3,96}$/', $remoteJobId) !== 1) {
                $failedMessage = 'GPU sidecar configuration is invalid or unavailable.';
            } else {
                $pollUrl = rtrim($sidecarUrl, '/') . '/api/jobs/' . rawurlencode($remoteJobId);
                $res = $this->httpGet($pollUrl, $this->buildSidecarAuthHeaders(''), 12);
                $d = json_decode($res['body'], true);
                if ($res['code'] === 404) {
                    $failedMessage = 'GPU sidecar job expired or was not found. Please generate again.';
                } elseif ($res['code'] === 401 || $res['code'] === 403) {
                    $failedMessage = 'GPU sidecar authentication failed. Check ATG_VIDEO_SIDECAR_TOKEN.';
                } elseif ($res['code'] >= 400) {
                    $errTxt = is_array($d) ? trim(strip_tags((string)($d['error'] ?? ''))) : '';
                    $failedMessage = $errTxt !== '' ? $errTxt : ('GPU sidecar returned HTTP ' . $res['code'] . '.');
                } elseif (is_array($d)) {
                    $st = strtolower((string)($d['status'] ?? ''));
                    if ($st === 'completed') {
                        if (!empty($d['video_base64']) && is_string($d['video_base64'])) {
                            $rawB64 = preg_replace('#^data:video/[a-z0-9.+-]+;base64,#i', '', trim($d['video_base64'])) ?? '';
                            $decodedBytes = base64_decode($rawB64, true);
                            if (is_string($decodedBytes)) {
                                $inlineVideoBytes = $decodedBytes;
                            }
                        } elseif (!empty($d['video_url']) && is_string($d['video_url'])) {
                            $remoteVideoUrl = (string)$d['video_url'];
                        } else {
                            $failedMessage = 'GPU sidecar completed without returning a playable video.';
                        }
                    } elseif ($st === 'failed') {
                        $failedMessage = trim(strip_tags((string)($d['error'] ?? 'GPU sidecar render failed.')));
                    }
                }
            }
        }

        $localUrl = null;
        if ($inlineVideoBytes !== null) {
            $localUrl = $this->storeValidatedVideoBytes($inlineVideoBytes, $jobId);
            if ($localUrl === null) {
                $failedMessage = 'GPU sidecar video failed security validation.';
            }
        } elseif (is_string($remoteVideoUrl) && $remoteVideoUrl !== '') {
            if ($isSidecarJob) {
                $sidecarUrl = self::readEnv('ATG_VIDEO_SIDECAR_URL');
                $localUrl = $this->downloadValidatedSidecarMp4($sidecarUrl, $remoteVideoUrl, $jobId);
            } else {
                $allowedVideoDomains = [];
                $extraHeaders = [];
                if (str_starts_with($ext, 'veo:')) {
                    $allowedVideoDomains = ['googleapis.com'];
                    $extraHeaders = ['x-goog-api-key: ' . self::readEnv('VEO_API_KEY')];
                } elseif (str_starts_with($ext, 'fal:')) {
                    $allowedVideoDomains = ['fal.media', 'fal.ai', 'fal.run'];
                } elseif (str_starts_with($ext, 'replicate:')) {
                    $allowedVideoDomains = ['replicate.delivery', 'replicate.com'];
                }
                $localUrl = $this->downloadValidatedMp4($remoteVideoUrl, $jobId, $extraHeaders, $allowedVideoDomains);
            }

            if ($localUrl === null) {
                $failedMessage = 'Generated video failed security validation.';
            }
        }

        if ($localUrl !== null) {
            $upd = $pdo->prepare(
                'UPDATE family_living_motion_jobs SET status = ?, video_url = ? WHERE job_id = ? AND user_id = ? AND fam_code = ?'
            );
            $upd->execute(['completed', $localUrl, $jobId, (string)$row['user_id'], (string)$row['fam_code']]);
            $row['status'] = 'completed';
            $row['video_url'] = $localUrl;
            return $row;
        }

        if ($failedMessage !== null) {
            $upd = $pdo->prepare(
                'UPDATE family_living_motion_jobs SET status = ?, error_message = ? WHERE job_id = ? AND user_id = ? AND fam_code = ?'
            );
            $upd->execute(['failed', $failedMessage, $jobId, (string)$row['user_id'], (string)$row['fam_code']]);
            $row['status'] = 'failed';
            $row['error_message'] = $failedMessage;
        }

        return $row;
    }

    /**
     * Build optional Bearer + HMAC-SHA256 authentication headers for the self-hosted GPU sidecar.
     *
     * @return list<string>
     */
    private function buildSidecarAuthHeaders(string $body): array
    {
        $headers = ['Accept: application/json'];
        $token = self::readEnv('ATG_VIDEO_SIDECAR_TOKEN');
        if ($token !== '') {
            $ts = (string)time();
            $sig = hash_hmac('sha256', $ts . '.' . $body, $token);
            $headers[] = 'Authorization: Bearer ' . $token;
            $headers[] = 'X-ATG-Timestamp: ' . $ts;
            $headers[] = 'X-ATG-Signature: sha256=' . $sig;
        }
        return $headers;
    }

    /**
     * Validate MP4/WebM magic bytes & MIME type, persist locally, and upload to R2 when configured.
     */
    private function storeValidatedVideoBytes(string $bytes, string $jobId): ?string
    {
        if (strlen($bytes) < 512 || strlen($bytes) > self::MAX_VIDEO_DOWNLOAD_BYTES) {
            return null;
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string)($finfo->buffer($bytes) ?: ''));
        if (!in_array($mime, ['video/mp4', 'video/webm', 'application/octet-stream'], true)) {
            return null;
        }
        $ext = $mime === 'video/webm' ? 'webm' : 'mp4';
        if ($ext === 'mp4' && !str_contains(substr($bytes, 0, 32), 'ftyp')) {
            return null;
        }

        $dir = $this->ensureStorageDirectory();
        $fileName = $jobId . '.' . $ext;
        $absPath = $dir . '/' . $fileName;
        if (@file_put_contents($absPath, $bytes) === false) {
            return null;
        }

        $contentType = $ext === 'webm' ? 'video/webm' : 'video/mp4';
        return $this->maybeUploadToR2($absPath, 'heirloom-videos/' . $fileName, $contentType) ?? ('/public/uploads/heirloom-videos/' . $fileName);
    }

    /**
     * Origin-pinned download from the explicitly configured ATG_VIDEO_SIDECAR_URL (blocks SSRF/redirects).
     */
    private function downloadValidatedSidecarMp4(string $sidecarBaseUrl, string $videoUrl, string $jobId): ?string
    {
        if (!self::isValidSidecarBaseUrl($sidecarBaseUrl)) {
            return null;
        }
        $cleanVideo = trim($videoUrl);
        if (
            $cleanVideo === ''
            || preg_match('/[\r\n\0]/', $cleanVideo) === 1
            || str_contains($cleanVideo, '..')
            || str_starts_with($cleanVideo, '//')
        ) {
            return null;
        }

        $baseParts = parse_url($sidecarBaseUrl);
        if (!is_array($baseParts) || empty($baseParts['scheme']) || empty($baseParts['host'])) {
            return null;
        }
        $baseOrigin = strtolower((string)$baseParts['scheme']) . '://' . strtolower((string)$baseParts['host'])
            . (isset($baseParts['port']) ? (':' . (int)$baseParts['port']) : '');

        if (str_starts_with($cleanVideo, '/')) {
            $targetUrl = $baseOrigin . $cleanVideo;
        } else {
            $vidParts = parse_url($cleanVideo);
            if (!is_array($vidParts) || empty($vidParts['scheme']) || empty($vidParts['host'])) {
                return null;
            }
            $vidOrigin = strtolower((string)$vidParts['scheme']) . '://' . strtolower((string)$vidParts['host'])
                . (isset($vidParts['port']) ? (':' . (int)$vidParts['port']) : '');
            if ($vidOrigin !== $baseOrigin) {
                return null;
            }
            $targetUrl = $cleanVideo;
        }

        $headers = $this->buildSidecarAuthHeaders('');
        $transport = $this->httpTransport;
        if (is_callable($transport)) {
            $resp = $transport($targetUrl, $headers, '', 30);
            if ($resp['code'] < 200 || $resp['code'] >= 300) {
                return null;
            }
            return $this->storeValidatedVideoBytes($resp['body'], $jobId);
        }

        $ch = curl_init($targetUrl);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXFILESIZE    => self::MAX_VIDEO_DOWNLOAD_BYTES,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $bytes = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($bytes) || $code < 200 || $code >= 300) {
            return null;
        }
        return $this->storeValidatedVideoBytes($bytes, $jobId);
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, string> $allowedDomains
     */
    private function downloadValidatedMp4(string $httpsUrl, string $jobId, array $headers = [], array $allowedDomains = []): ?string
    {
        if (!self::isSafeExternalMediaUrl($httpsUrl, $allowedDomains)) {
            return null;
        }
        $ch = curl_init($httpsUrl);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXFILESIZE    => self::MAX_VIDEO_DOWNLOAD_BYTES,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $bytes = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($bytes) || $code < 200 || $code >= 300) {
            return null;
        }
        return $this->storeValidatedVideoBytes($bytes, $jobId);
    }

    private function maybeUploadToR2(string $localPath, string $objectKey, string $contentType = 'video/mp4'): ?string
    {
        if (!class_exists(R2StorageService::class) || !R2StorageService::isConfigured()) {
            return null;
        }
        try {
            $ticket = R2StorageService::generatePresignedUploadUrl($objectKey, $contentType);
            if (empty($ticket['is_cloud']) || empty($ticket['upload_url'])) {
                return null;
            }
            $bytes = @file_get_contents($localPath);
            if (!is_string($bytes) || $bytes === '') {
                return null;
            }
            $ch = curl_init((string)$ticket['upload_url']);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST  => 'PUT',
                CURLOPT_POSTFIELDS     => $bytes,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_HTTPHEADER     => ['Content-Type: ' . $contentType],
            ]);
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code >= 200 && $code < 300) {
                return (string)$ticket['public_url'];
            }
        } catch (Throwable) {
            return null;
        }
        return null;
    }

    /**
     * @return array{bytes: string, ext: string}|null
     */
    private function decodeOptionalAudio(string $dataUri): ?array
    {
        if ($dataUri === '') {
            return null;
        }
        if (preg_match('/^data:(?:audio|video)\/[a-z0-9.+-]+(?:;[a-z0-9=.,\s-]+)*;base64,([A-Za-z0-9+\/=\r\n]+)$/i', $dataUri, $m) !== 1) {
            throw new InvalidArgumentException('Voice clip must be a valid base64 audio payload.');
        }
        $bytes = base64_decode($m[1], true);
        if (!is_string($bytes) || strlen($bytes) < 64) {
            throw new InvalidArgumentException('Voice clip payload is corrupted or too short.');
        }
        if (strlen($bytes) > self::MAX_AUDIO_BYTES) {
            throw new InvalidArgumentException('Voice clip exceeds the 8 MB limit.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string)($finfo->buffer($bytes) ?: ''));
        $extMap = [
            'audio/wav'       => 'wav',
            'audio/x-wav'     => 'wav',
            'audio/mpeg'      => 'mp3',
            'audio/mp3'       => 'mp3',
            'audio/webm'      => 'webm',
            'video/webm'      => 'webm',
            'audio/ogg'       => 'ogg',
            'application/ogg' => 'ogg',
            'audio/mp4'       => 'm4a',
            'audio/x-m4a'     => 'm4a',
            'audio/aac'       => 'aac',
            'audio/x-aac'     => 'aac',
        ];
        if (!isset($extMap[$mime])) {
            // Safari MediaRecorder often writes MP4/M4A audio-only containers that finfo reports as video/mp4 or octet-stream with ftyp
            if (($mime === 'video/mp4' || $mime === 'application/octet-stream') && str_contains(substr($bytes, 0, 32), 'ftyp')) {
                return ['bytes' => $bytes, 'ext' => 'm4a'];
            }
            throw new InvalidArgumentException('Unsupported audio format. Please use WAV, MP3, WebM, OGG, or M4A.');
        }
        return ['bytes' => $bytes, 'ext' => $extMap[$mime]];
    }

    private function extractNormalisedImageFromGeminiBody(
        int $httpCode,
        string $body,
        int $targetW = FamilyPortraitSynthesisService::TARGET_WIDTH,
        int $targetH = FamilyPortraitSynthesisService::TARGET_HEIGHT
    ): ?string {
        if ($httpCode < 200 || $httpCode >= 300 || $body === '') {
            return null;
        }
        $decoded = json_decode($body, true);
        $parts = $decoded['candidates'][0]['content']['parts'] ?? null;
        if (!is_array($parts)) {
            return null;
        }
        foreach ($parts as $part) {
            if (!is_array($part)) {
                continue;
            }
            $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
            $b64 = is_array($inline) ? ($inline['data'] ?? null) : null;
            if (is_string($b64) && $b64 !== '') {
                $bytes = base64_decode($b64, true);
                if (is_string($bytes) && $bytes !== '') {
                    try {
                        if ($targetW !== FamilyPortraitSynthesisService::TARGET_WIDTH || $targetH !== FamilyPortraitSynthesisService::TARGET_HEIGHT) {
                            return $this->normaliseImageToDimensions($bytes, $targetW, $targetH);
                        }
                        return $this->portraitService->normaliseToJpeg($bytes);
                    } catch (Throwable) {
                        continue;
                    }
                }
            }
        }
        return null;
    }

    private function ensureStorageDirectory(): string
    {
        $dir = dirname(__DIR__, 2) . '/' . self::STORAGE_SUBDIR;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new InvalidArgumentException('Unable to prepare heirloom video storage directory.');
        }
        return $dir;
    }

    public static function resolveFfmpegBinary(): ?string
    {
        return LivingMotionMediaPrimitives::resolveFfmpegBinary();
    }

    public static function resolveFfprobeBinary(): ?string
    {
        return LivingMotionMediaPrimitives::resolveFfprobeBinary();
    }

    private function probeAudioDurationSec(string $audioPath): ?float
    {
        return LivingMotionMediaPrimitives::probeAudioDurationSec($audioPath);
    }

    /**
     * Studio-master user-recorded or uploaded voice audio into clean 24kHz mono WAV:
     * removes low-frequency mic rumble (<110Hz) and hiss (>7.5kHz), normalises loudness
     * via EBU R128 loudnorm, and trims leading dead silence.
     */
    public function masterUserVoiceToWav(string $audioPath, string $destWavPath): ?string
    {
        return LivingMotionMediaPrimitives::normaliseVoiceToWav($audioPath, $destWavPath, true);
    }

    private function normaliseAudioToWav(string $audioPath, string $tmpWavPath, bool $studioMaster = false): ?string
    {
        return LivingMotionMediaPrimitives::normaliseVoiceToWav($audioPath, $tmpWavPath, $studioMaster);
    }

    /**
     * Execute a binary command safely using argv array (zero shell interpolation) with timeout watchdog.
     *
     * @param list<string> $argv
     */
    private function runProcessWithTimeout(array $argv, int $timeoutSec): bool
    {
        $proc = @proc_open(
            $argv,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($proc)) {
            return false;
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $deadline = microtime(true) + $timeoutSec;
        $exitCode = -1;
        $timedOut = false;
        $stderrBuf = '';
        while (true) {
            $outChunk = @stream_get_contents($pipes[1]);
            $errChunk = @stream_get_contents($pipes[2]);
            if (is_string($errChunk) && $errChunk !== '' && strlen($stderrBuf) < 4096) {
                $stderrBuf .= substr($errChunk, 0, 4096 - strlen($stderrBuf));
            }
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $exitCode = (int)$status['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($proc, 9);
                break;
            }
            usleep(50_000);
        }

        $tailErr = @stream_get_contents($pipes[2]);
        if (is_string($tailErr) && $tailErr !== '' && strlen($stderrBuf) < 4096) {
            $stderrBuf .= substr($tailErr, 0, 4096 - strlen($stderrBuf));
        }

        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        if ($timedOut || $exitCode !== 0) {
            $bin = basename((string)($argv[0] ?? 'ffmpeg'));
            $msg = trim(preg_replace('/\s+/', ' ', $stderrBuf) ?? '');
            @error_log(sprintf(
                '[LivingMotion] %s failed (%s rc=%d): %s',
                $bin,
                $timedOut ? 'timeout' : 'exit',
                $exitCode,
                mb_substr($msg, 0, 500)
            ));
        }

        return !$timedOut && $exitCode === 0;
    }

    /**
     * @param array<int, string> $headers
     * @return array{code: int, body: string}
     */
    private function httpPostJson(string $url, array $headers, string $body, int $timeoutSec): array
    {
        $allHeaders = array_merge(['Content-Type: application/json'], $headers);
        $transport = $this->httpTransport;
        if (is_callable($transport)) {
            return $transport($url, $allHeaders, $body, $timeoutSec);
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return ['code' => 0, 'body' => ''];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER     => $allHeaders,
            CURLOPT_POSTFIELDS     => $body,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => $code, 'body' => is_string($resp) ? $resp : ''];
    }

    /**
     * @param array<int, string> $headers
     * @return array{code: int, body: string}
     */
    private function httpGet(string $url, array $headers, int $timeoutSec): array
    {
        $transport = $this->httpTransport;
        if (is_callable($transport)) {
            return $transport($url, $headers, '', $timeoutSec);
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return ['code' => 0, 'body' => ''];
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => $code, 'body' => is_string($resp) ? $resp : ''];
    }

    /**
     * Load image bytes safely (up to 10 MB for restored PNGs & camera photos) and pre-downscale
     * oversized valid images so >4 MB restored PNGs never fail FamilyPortraitSynthesisService::MAX_RAW_BYTES,
     * while preserving <64 KB / >4096px synthetic decompression-bomb rejection.
     */
    private function loadAndPrepareRawImageBytes(string $imageSource): string
    {
        $resolvedSource = $this->normaliseLocalPostPath($imageSource);
        try {
            $rawBytes = $this->portraitService->resolveSafeImageBytes($resolvedSource);
        } catch (InvalidArgumentException $e) {
            $restoreLoader = new HeritagePhotoRestoreService();
            $rawBytes = $restoreLoader->resolveSafeImageBytes($resolvedSource);
        }

        $rawBytes = HeritagePhotoRestoreService::downscaleOversizedCameraPhotoIfSafe($rawBytes);

        if (strlen($rawBytes) <= FamilyPortraitSynthesisService::MAX_RAW_BYTES) {
            return $rawBytes;
        }

        // Reject truly oversized (>10 MB) payloads without decoding pixels
        if (strlen($rawBytes) > HeritagePhotoRestoreService::MAX_RAW_BYTES) {
            return $rawBytes;
        }

        if (FamilyPortraitSynthesisService::isHeifBytes($rawBytes)) {
            $rawBytes = FamilyPortraitSynthesisService::transcodeHeicToJpegIfNeeded($rawBytes);
            if (strlen($rawBytes) <= FamilyPortraitSynthesisService::MAX_RAW_BYTES) {
                return $rawBytes;
            }
        }

        $info = @getimagesizefromstring($rawBytes);
        if (!is_array($info)) {
            return $rawBytes;
        }
        $w = (int)$info[0];
        $h = (int)$info[1];
        if ($w < FamilyPortraitSynthesisService::MIN_IMAGE_DIMENSION
            || $h < FamilyPortraitSynthesisService::MIN_IMAGE_DIMENSION
            || $w > 12000
            || $h > 12000
        ) {
            return $rawBytes;
        }

        // Large PNGs (>4096px, >=64 KB) can be safely resized out-of-process with FFmpeg first
        if ($w > FamilyPortraitSynthesisService::MAX_IMAGE_WIDTH || $h > FamilyPortraitSynthesisService::MAX_IMAGE_HEIGHT) {
            $ffBin = self::resolveFfmpegBinary();
            if ($ffBin !== null) {
                $workDir = sys_get_temp_dir() . '/fp_vds_' . bin2hex(random_bytes(6));
                if (@mkdir($workDir, 0700, true) || is_dir($workDir)) {
                    $inPath = $workDir . '/in.img';
                    $outPath = $workDir . '/out.jpg';
                    try {
                        if (@file_put_contents($inPath, $rawBytes) !== false) {
                            $ok = $this->runProcessWithTimeout([
                                $ffBin, '-y', '-v', 'error', '-threads', '1', '-filter_threads', '1',
                                '-i', $inPath, '-frames:v', '1',
                                '-vf', "scale='min(2048,iw)':'min(2048,ih)':force_original_aspect_ratio=decrease",
                                '-q:v', '2', $outPath,
                            ], 10);
                            if ($ok && is_file($outPath)) {
                                $outBytes = @file_get_contents($outPath);
                                if (is_string($outBytes) && strlen($outBytes) >= 1024 && strlen($outBytes) <= FamilyPortraitSynthesisService::MAX_RAW_BYTES) {
                                    return $outBytes;
                                }
                            }
                        }
                    } finally {
                        @unlink($inPath);
                        @unlink($outPath);
                        @rmdir($workDir);
                    }
                }
            }
            return $rawBytes;
        }

        // <= 4096x4096 and >4 MB (e.g. 2048px lossless restored PNG): safely re-encode to JPEG <= 2048px
        $src = @imagecreatefromstring($rawBytes);
        if (!$src instanceof \GdImage) {
            return $rawBytes;
        }
        $srcW = imagesx($src);
        $srcH = imagesy($src);
        $longEdge = max($srcW, $srcH);
        $targetImg = $src;
        if ($longEdge > 2048) {
            $scale = 2048 / $longEdge;
            $dstW = max(16, (int)round($srcW * $scale));
            $dstH = max(16, (int)round($srcH * $scale));
            $resized = imagecreatetruecolor($dstW, $dstH);
            if ($resized instanceof \GdImage) {
                imagecopyresampled($resized, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
                $targetImg = $resized;
            }
        }
        foreach ([92, 84, 75] as $q) {
            ob_start();
            imagejpeg($targetImg, null, $q);
            $jpegBytes = (string)ob_get_clean();
            if ($jpegBytes !== '' && strlen($jpegBytes) <= FamilyPortraitSynthesisService::MAX_RAW_BYTES) {
                unset($targetImg, $src);
                return $jpegBytes;
            }
        }
        // Final resize to 1280px max edge if extremely noisy image still exceeds 4 MB
        $curW = imagesx($targetImg);
        $curH = imagesy($targetImg);
        $curLong = max($curW, $curH);
        if ($curLong > 1280) {
            $s2 = 1280 / $curLong;
            $w2 = max(16, (int)round($curW * $s2));
            $h2 = max(16, (int)round($curH * $s2));
            $small = imagecreatetruecolor($w2, $h2);
            if ($small instanceof \GdImage) {
                imagecopyresampled($small, $targetImg, 0, 0, 0, 0, $w2, $h2, $curW, $curH);
                ob_start();
                imagejpeg($small, null, 85);
                $smallBytes = (string)ob_get_clean();
                unset($small);
                if ($smallBytes !== '' && strlen($smallBytes) <= FamilyPortraitSynthesisService::MAX_RAW_BYTES) {
                    unset($targetImg, $src);
                    return $smallBytes;
                }
            }
        }
        unset($targetImg, $src);
        return $rawBytes;
    }

    /**
     * Resolve /resources/images/post/* and allowlisted local /public/uploads/* URLs to project-relative paths.
     */
    private function normaliseLocalPostPath(string $imageSource): string
    {
        $clean = trim($imageSource);
        $root = dirname(__DIR__, 2);

        if (preg_match('#^https?://#i', $clean) === 1) {
            $host = strtolower((string)(parse_url($clean, PHP_URL_HOST) ?? ''));
            $pathPart = (string)(parse_url($clean, PHP_URL_PATH) ?? '');
            if ($host !== '' && $pathPart !== '' && in_array($host, self::getAllowlistedAppHosts(), true)) {
                $decodedUrlPath = preg_replace('#/+#', '/', str_replace('\\', '/', rawurldecode($pathPart))) ?? '';
                if ($decodedUrlPath !== '' && !str_contains($decodedUrlPath, '..') && is_file($root . $decodedUrlPath)) {
                    $clean = $decodedUrlPath;
                }
            }
        }

        $pathOnly = preg_replace('#/+#', '/', str_replace('\\', '/', rawurldecode((string)(strtok($clean, '?') ?: $clean)))) ?? '';
        if (!str_starts_with($pathOnly, '/resources/images/post/')) {
            return $clean;
        }

        $safeName = basename(rawurldecode(substr($pathOnly, strlen('/resources/images/post/'))));
        if ($safeName === '' || str_contains($safeName, '..')) {
            return $clean;
        }

        $candidates = [
            '/resources/images/post/' . $safeName,
            '/resources/images/' . $safeName,
            '/resources/images/profile/' . $safeName,
            '/public/images/' . $safeName,
            '/public/images/journals/' . $safeName,
        ];
        foreach ($candidates as $relPath) {
            if (is_file($root . $relPath)) {
                return $relPath;
            }
        }
        return $clean;
    }

    private static function resolveGeminiKey(): string
    {
        $key = self::readEnv('GEMINI_API_KEY');
        return $key !== '' ? $key : self::readEnv('GOOGLE_AI_STUDIO_API_KEY');
    }

    private static function readEnv(string $name): string
    {
        return trim((string)($_ENV[$name] ?? $_SERVER[$name] ?? getenv($name) ?: ''));
    }
}
