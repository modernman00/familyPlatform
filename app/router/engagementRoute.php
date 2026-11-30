<?php
declare(strict_types=1);

$router->map('POST', '/api/engagement/react', 'App\controller\members\EngagementController@react', 'engagement_react');
$router->map('POST', '/api/engagement/vote', 'App\controller\members\EngagementController@vote', 'engagement_vote');
$router->map('POST', '/api/poll/vote', 'App\controller\members\EngagementController@vote', 'poll_vote');
$router->map('GET', '/api/engagement/memories', 'App\controller\members\EngagementController@fetchMemories', 'engagement_memories');
$router->map('GET', '/api/memories/today', 'App\controller\members\MemoryMilestoneController@getMemoriesAndMilestones', 'memories_today');
$router->map('POST', '/api/memories/share', 'App\controller\members\MemoryMilestoneController@shareMemory', 'memories_share');
$router->map('GET|HEAD', '/member/milestones/surprise-launch', 'App\controller\members\MemoryMilestoneController@launchSurpriseCelebration', 'member_milestone_surprise_launch');
$router->map('GET|HEAD', '/member/milestones/celebration-card', 'App\controller\members\MemoryMilestoneController@celebrationCard', 'member_milestone_celebration_card');
$router->map('POST', '/api/v1/ecosystem/milestone-link-callback', 'App\controller\api\EcosystemMilestoneCallbackController@handleCallback', 'api_ecosystem_milestone_link_callback');
$router->map('GET', '/api/onboarding/state', 'App\controller\members\OnboardingController@getOnboardingState', 'onboarding_state');
$router->map('POST', '/api/onboarding/step', 'App\controller\members\OnboardingController@completeStep', 'onboarding_step');
$router->map('GET', '/api/profile/tour-preference', 'App\controller\members\OnboardingController@getProfileTourPreference', 'profile_tour_preference_get');
$router->map('POST', '/api/profile/tour-preference', 'App\controller\members\OnboardingController@saveProfileTourPreference', 'profile_tour_preference_save');
$router->map('GET', '/api/discovery/journey', 'App\controller\members\OnboardingController@getDiscoveryJourney', 'discovery_journey');
$router->map('GET', '/api/profile/widgets-summary', 'App\controller\members\ProfileWidgetsController@summary', 'profile_widgets_summary');
$router->map('POST', '/api/discovery/fast-forward', 'App\controller\members\OnboardingController@fastForwardFeature', 'discovery_fast_forward');
$router->map('POST', '/api/pwa/install-status', 'App\controller\members\OnboardingController@recordPwaInstallStatus', 'pwa_install_status');
$router->map('POST', '/api/telemetry/event', 'App\controller\members\TelemetryController@recordEvent', 'telemetry_event');
$router->map('GET', '/api/telemetry/stats', 'App\controller\members\TelemetryController@getStats', 'telemetry_stats');
$router->map('GET', '/api/recommendation/get-link', 'App\controller\members\RecommendationController@getShareLink', 'recommendation_get_link');

// Sunday Family Trivia & Guess Who Engine
$router->map('GET', '/member/trivia', 'App\controller\members\FamilyTriviaController@redirectToTriviaPost', 'member_trivia_redirect');
$router->map('GET', '/api/trivia/current', 'App\controller\members\FamilyTriviaController@getCurrentTrivia', 'trivia_current');
$router->map('POST', '/api/trivia/auto-generate', 'App\controller\members\FamilyTriviaController@autoGenerate', 'trivia_auto_generate');

// Digital Family Time Capsule Vault
$router->map('GET', '/api/capsules', 'App\controller\members\TimeCapsuleController@listCapsules', 'capsules_list');
$router->map('POST', '/api/capsules/create', 'App\controller\members\TimeCapsuleController@createCapsule', 'capsules_create');

// Two Truths & a Lie (Heritage Edition) Game Ritual
$router->map('GET', '/api/games/two-truths/active', 'App\controller\members\TwoTruthsGameController@getActive', 'games_two_truths_active');
$router->map('POST', '/api/games/two-truths/vote', 'App\controller\members\TwoTruthsGameController@vote', 'games_two_truths_vote');
$router->map('POST', '/api/games/two-truths/create', 'App\controller\members\TwoTruthsGameController@create', 'games_two_truths_create');
$router->map('POST', '/api/games/two-truths/reveal', 'App\controller\members\TwoTruthsGameController@reveal', 'games_two_truths_reveal');

// Unified Daily Family Spark Engine
$router->map('GET', '/api/sparks/active', 'App\controller\members\DailyFamilySparkController@getActive', 'sparks_active');
$router->map('POST', '/api/sparks/respond', 'App\controller\members\DailyFamilySparkController@respond', 'sparks_respond');
$router->map('POST', '/api/sparks/create', 'App\controller\members\DailyFamilySparkController@create', 'sparks_create');
$router->map('POST', '/api/sparks/reply/update', 'App\controller\members\DailyFamilySparkController@updateReply', 'sparks_reply_update');
$router->map('POST', '/api/sparks/reply/delete', 'App\controller\members\DailyFamilySparkController@deleteReply', 'sparks_reply_delete');
$router->map('GET|HEAD', '/spark/[:sparkId]/card.jpg', 'App\controller\SharePreviewController@sparkCardImage', 'spark_share_card');
$router->map('GET|HEAD', '/spark/[:sparkId]', 'App\controller\SharePreviewController@handleSparkLink', 'spark_share_view');
$router->map('POST', '/api/public/share/track', 'App\controller\SharePreviewController@trackGuestShare', 'api_public_share_track');

// In-Feed Feature Discovery Spotlight Engine
$router->map('GET', '/api/spotlights/feed', 'App\controller\members\FeatureSpotlightController@getFeedSpotlights', 'spotlights_feed');
$router->map('POST', '/api/spotlights/interact', 'App\controller\members\FeatureSpotlightController@interact', 'spotlights_interact');
$router->map('POST', '/api/spotlights/reset', 'App\controller\members\FeatureSpotlightController@reset', 'spotlights_reset');

// RFC-0019: Festivity & Celebration Greeting Cards Studio (ATG)
$router->map('GET', '/creative-studio', 'App\controller\members\FestiveCardController@hub', 'member_creative_studio');
$router->map('GET', '/member/festive-cards', 'App\controller\members\FestiveCardController@index', 'member_festive_cards');
$router->map('POST', '/api/festive-cards/create', 'App\controller\members\FestiveCardController@create', 'api_festive_cards_create');
$router->map('POST', '/api/festive-cards/post-to-feed', 'App\controller\members\FestiveCardController@postToFeed', 'api_festive_cards_post_to_feed');
$router->map('GET|HEAD', '/greetings/f/[h:token]', 'App\controller\members\FestiveCardController@publicView', 'festive_card_public_view');
// OG/link-preview image: .jpg (WhatsApp-sized) and .png (v1 links). [:token] alone can never match a dotted path.
$router->map('GET|HEAD', '/greetings/i/[h:token].[jpg|png:ext]', 'App\controller\members\FestiveCardController@renderCardImage', 'festive_card_render_image_ext');
$router->map('GET|HEAD', '/greetings/i/[h:token]', 'App\controller\members\FestiveCardController@renderCardImage', 'festive_card_render_image');
// Portrait 1080x1350 keepsake (save / share-sheet file / feed image)
$router->map('GET|HEAD', '/greetings/p/[h:token].jpg', 'App\controller\members\FestiveCardController@renderPortraitImage', 'festive_card_render_portrait');



