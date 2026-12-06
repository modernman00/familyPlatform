@php
$enrichedEvents = [];
foreach (($eventData ?? []) as $event) {
    $dateDiff = dateDifferenceInt(date('Y-m-d'), $event['eventDate']);
    $dateDifference = match (true) {
        $dateDiff === -1 => 'Yesterday',
        $dateDiff < 0 => abs($dateDiff) . ' days ago',
        $dateDiff === 0 => 'Today',
        $dateDiff === 1 => 'Tomorrow',
        default => 'In ' . $dateDiff . ' days',
    };

    $enrichedEvents[] = [
        'no' => $event['no'],
        'eventName' => $event['eventName'],
        'eventDate' => dateFormat($event['eventDate']),
        'eventDateRaw' => $event['eventDate'],
        'eventType' => $event['eventType'],
        'dateDifference' => $dateDifference,
    ];
}
@endphp

<section class="mobile-highlights-container d-lg-none mb-4"
         id="mobileMemoriesMilestones"
         aria-labelledby="familyHighlightsHeading"
         data-events="{{ json_encode($enrichedEvents, JSON_INVALID_UTF8_SUBSTITUTE) }}"
         x-data="mobileHighlightsTray(JSON.parse($el.dataset.events))"
         x-init="initTray()"
         x-cloak>
    <header class="fh-heading">
        <h2 id="familyHighlightsHeading">Family Highlights</h2>
        <button type="button"
                class="fh-action"
                data-bs-toggle="modal"
                data-bs-target="#allUpcomingEventsModal"
                aria-label="See all scheduled family events for the next 3 months">
            <span>See all</span><i class="bi bi-chevron-right" aria-hidden="true"></i>
        </button>
    </header>

    <p class="fh-status" role="status" x-show="loadFailed || (loaded && !hasHighlights())"
       x-text="loadFailed ? 'Memories and milestones could not load.' : 'No memories, milestones or events to show yet.'"></p>

    <div class="highlights-scroll-wrapper fh-rail" role="region" aria-label="Highlight cards" tabindex="0"
         x-show="hasHighlights() || !loaded">
        <template x-if="!loaded && !hasHighlights()">
            <div class="fh-card fh-skeleton" role="status">
                <span class="visually-hidden">Loading family highlights</span>
                <span aria-hidden="true"></span><span aria-hidden="true"></span><span aria-hidden="true"></span>
            </div>
        </template>

        <template x-if="memories.length > 0">
            <article class="fh-card" id="mobileMemoriesCard">
                <div class="fh-card-body">
                    <div class="fh-kicker">
                        <i class="bi bi-clock-history" aria-hidden="true"></i>
                        <span x-text="memories[0].years_ago_label || 'On this day'"></span>
                    </div>
                    <h3 class="fh-title">Family Chronicle</h3>
                    <template x-if="memories[0].primary_image">
                        <img :src="'/resources/images/post/' + memories[0].primary_image"
                             alt="Memory photo" class="fh-memory-photo">
                    </template>
                    <p class="fh-tribute" x-show="formatMemoryMessage(memories[0].postMessage) !== ''" x-html="formatMemoryMessage(memories[0].postMessage)"></p>
                    <p class="fh-tribute" x-text="memories[0].meaningful_prompt"></p>
                </div>
                <footer class="fh-footer">
                    <span x-text="memories[0].fullName"></span>
                    <span x-text="memories[0].formatted_date"></span>
                </footer>
            </article>
        </template>

        <template x-for="(milestone, idx) in milestones" :key="'ms-' + idx">
            <article class="fh-card"
                     :class="{ 'fh-card--anniversary': milestone.type === 'anniversary' }"
                     :id="idx === 0 ? 'mobileMilestonesCard' : null">
                <div class="fh-card-body">
                    <div class="fh-kicker">
                        <i class="bi" :class="milestone.type === 'anniversary' ? 'bi-heart' : (milestone.type === 'birthday' ? 'bi-gift' : 'bi-calendar-event')" aria-hidden="true"></i>
                        <span x-text="milestone.type === 'anniversary' ? 'Wedding anniversary' : (milestone.type === 'birthday' ? 'Birthday' : 'Family event')"></span>
                    </div>

                    <template x-if="milestone.type !== 'event'">
                        <div class="fh-portraits" aria-hidden="true">
                            <img :src="portraitUrl(milestone.type === 'anniversary' ? milestone.p1_img : (milestone.profile_img || milestone.profileImg))"
                                 alt="" x-on:error.once="$el.src = portraitUrl('')">
                            <template x-if="milestone.type === 'anniversary'">
                                <img :src="portraitUrl(milestone.p2_img, 'F')"
                                     alt="" x-on:error.once="$el.src = portraitUrl('', 'F')">
                            </template>
                        </div>
                    </template>

                    <h3 class="fh-title" x-text="milestone.full_name || milestone.title"></h3>
                    <p class="fh-detail" x-show="milestone.landmark_tag || milestone.anniversary_tag || milestone.subtitle"
                       x-text="milestone.landmark_tag || milestone.anniversary_tag || milestone.subtitle"></p>
                    <p class="fh-tribute" x-show="milestone.meaningful_message" x-text="milestone.meaningful_message"></p>
                </div>

                <template x-if="milestone.can_contribute_surprise">
                    <div class="fh-surprise">
                        <div class="fh-kicker">
                            <i class="bi bi-eye-slash-fill flex-shrink-0" aria-hidden="true"></i>
                            <span x-text="milestone.type === 'anniversary' ? 'Hidden from the couple' : ('Hidden from ' + (milestone.first_name || 'them'))"></span>
                        </div>
                        <span class="fh-detail" x-show="milestone.surprise_claimed">Shared card active</span>
                        <div class="fh-surprise-actions">
                            <a :href="milestone.sign_card_url"
                               data-spin="true"
                               class="fh-action fh-action--outlined btn-spin-on-click">
                                <i class="bi bi-envelope-heart-fill" aria-hidden="true"></i>
                                <span>Sign / Send a Card</span>
                            </a>
                            <a :href="milestone.record_video_url"
                               data-spin="true"
                               class="fh-action fh-action--outlined btn-spin-on-click">
                                <i class="bi bi-camera-video-fill" aria-hidden="true"></i>
                                <span>Record Goodwill Video</span>
                            </a>
                        </div>
                        <template x-if="milestone.is_surprise_organiser">
                            <div class="fh-surprise-actions fh-surprise-organiser">
                                <a :href="milestone.manage_cards_url"
                                   data-spin="true"
                                   class="fh-action fh-action--outlined btn-spin-on-click">
                                    <i class="bi bi-send-check-fill" aria-hidden="true"></i>
                                    <span>Manage &amp; Reveal Card</span>
                                </a>
                                <a :href="milestone.manage_videos_url"
                                   data-spin="true"
                                   class="fh-action fh-action--outlined btn-spin-on-click">
                                    <i class="bi bi-film" aria-hidden="true"></i>
                                    <span>Approve Videos &amp; Cinema</span>
                                </a>
                            </div>
                        </template>
                    </div>
                </template>

                <!-- Keep 'in xx days' placed UNDER as requested by user. -->
                <footer class="fh-footer">
                    <time :datetime="milestone.iso_date || null"
                          x-text="formatDate(milestone.iso_date, milestone.target_date)"></time>
                    <span class="fh-countdown" x-text="milestone.date_badge || milestone.days_until_label || 'Upcoming'"></span>
                </footer>
            </article>
        </template>

        <template x-for="event in events" :key="'evt-' + event.no">
            <article class="fh-card">
                <div class="fh-card-body">
                    <div class="fh-kicker">
                        <i class="bi bi-calendar-event" aria-hidden="true"></i>
                        <span x-text="event.eventType || 'Family event'"></span>
                    </div>
                    <h3 class="fh-title" x-text="event.eventName"></h3>
                    <a href="/profilePage#eventHeader" class="fh-action fh-action--outlined">
                        <span>View event</span><i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
                <footer class="fh-footer">
                    <time :datetime="event.eventDateRaw" x-text="formatDate(event.eventDateRaw, event.eventDate)"></time>
                    <span class="fh-countdown" x-text="event.dateDifference"></span>
                </footer>
            </article>
        </template>
    </div>
</section>

<style>
.mobile-highlights-container {
    --fh-surface: var(--card-bg, #fff);
    --fh-celebration: #fcf1eb;
    --fh-line: #d6cfc9;
    --fh-ink: #29232a;
    --fh-muted: #5c505b;
    --fh-accent: #8a3247;
    --fh-chip: #f0e5e8;
}
:is(body.dark-mode, body.dark-theme, html.dark, html.dark-mode, [data-bs-theme="dark"]) .mobile-highlights-container {
    --fh-surface: #181d25;
    --fh-celebration: #25202b;
    --fh-line: #51454f;
    --fh-ink: #fff7f5;
    --fh-muted: #dacbd2;
    --fh-accent: #ffc4b6;
    --fh-chip: #3e303c;
}
.fh-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    column-gap: var(--space-3);
    margin-block-end: var(--space-2);
}
.mobile-highlights-container .fh-heading h2 {
    margin: 0;
    color: var(--fh-ink);
    font-size: var(--text-lg);
    font-weight: 750;
    letter-spacing: -.025em;
    overflow-wrap: anywhere;
}
.fh-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: var(--space-2);
    min-height: var(--tap-min);
    min-width: var(--tap-min);
    padding: 0 var(--space-2);
    border: 1px solid transparent;
    border-radius: var(--radius-md);
    background: transparent;
    color: var(--fh-accent);
    font-size: var(--text-sm);
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
}
.fh-action--outlined {
    align-self: flex-start;
    padding-inline: var(--space-3);
    border-color: var(--fh-line);
}
.fh-action:focus-visible, .fh-rail:focus-visible {
    outline: 2px solid var(--fh-accent);
    outline-offset: -2px;
}
.fh-action:active { transform: scale(.98); }
@media (hover: hover) {
    .fh-action:hover {
        background: var(--fh-chip);
        color: var(--fh-accent);
    }
}
.fh-rail {
    display: grid;
    grid-auto-flow: column;
    grid-auto-columns: clamp(min(100%, 16rem), 88%, 22rem);
    gap: var(--space-3);
    overflow-x: auto;
    padding-block: var(--space-1) var(--space-2);
    scroll-snap-type: x mandatory;
    scrollbar-width: thin;
}
.fh-card {
    display: flex;
    flex-direction: column;
    align-self: start;
    min-width: 0;
    gap: var(--space-4);
    padding: var(--space-4);
    background: var(--fh-surface);
    border: 1px solid var(--fh-line);
    border-radius: var(--radius-lg);
    color: var(--fh-ink);
    scroll-snap-align: start;
    overflow-wrap: anywhere;
}
.fh-card--anniversary { background: var(--fh-celebration); }
.fh-card-body {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
}
.fh-kicker {
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    color: var(--fh-accent);
    font-size: var(--text-xs);
    font-weight: 750;
    letter-spacing: .04em;
}
.fh-portraits {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1);
    margin-block: var(--space-1);
}
.fh-memory-photo {
    width: 100%;
    aspect-ratio: 16 / 9;
    object-fit: cover;
    border-radius: var(--radius-md);
}
.fh-portraits img {
    width: calc(var(--space-8) * 2);
    height: calc(var(--space-8) * 2);
    border: 1px solid var(--fh-line);
    border-radius: 50%;
    object-fit: cover;
    background: var(--fh-chip);
}
.mobile-highlights-container .fh-title {
    margin: 0;
    color: var(--fh-ink);
    font-size: var(--text-lg);
    font-weight: 750;
    line-height: 1.15;
    letter-spacing: -.025em;
}
.mobile-highlights-container .fh-card--anniversary .fh-title {
    font-size: var(--text-2xl);
    text-wrap: balance;
}
.mobile-highlights-container :is(.fh-detail, .fh-tribute, .fh-status) {
    margin: 0;
    color: var(--fh-muted);
    font-size: var(--text-sm);
    line-height: 1.5;
}
.mobile-highlights-container .fh-detail {
    color: var(--fh-accent);
    font-weight: 700;
}
.fh-surprise, .fh-surprise-actions {
    display: grid;
    gap: var(--space-2);
}
.fh-surprise-actions {
    overflow-x: auto;
    padding: 2px;
}
.fh-surprise-organiser {
    border-top: 1px solid var(--fh-line);
    padding-top: var(--space-2);
}
.fh-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: var(--space-2);
    padding-top: var(--space-3);
    border-top: 1px solid var(--fh-line);
    color: var(--fh-muted);
    font-size: var(--text-xs);
    font-weight: 650;
}
.fh-countdown {
    padding: var(--space-1) var(--space-2);
    border-radius: var(--radius-md);
    background: var(--fh-chip);
    color: var(--fh-accent);
}
.fh-skeleton {
    min-height: 13rem;
    justify-content: center;
}
.fh-skeleton [aria-hidden] {
    width: 82%;
    height: var(--space-3);
    border-radius: var(--radius-md);
    background: var(--fh-chip);
}
.fh-skeleton [aria-hidden]:nth-child(2) { width: 42%; }
.fh-skeleton [aria-hidden]:last-child { width: 62%; }
</style>

<script nonce="{{ csp_nonce($nonce ?? null) }}">
if (typeof window.mobileHighlightsTray !== 'function') {
    window.mobileHighlightsTray = function(initialEvents) {
        return {
            events: initialEvents || [],
            memories: [],
            milestones: [],
            loaded: false,
            loadFailed: false,
            initTray() {
                fetch('/api/memories/today')
                    .then(response => {
                        if (!response.ok) throw new Error('Could not load family highlights');
                        return response.json();
                    })
                    .then(res => {
                        if (res.status !== 'success' || !res.data) throw new Error('Family highlights unavailable');
                        this.memories = res.data.memories || [];
                        this.milestones = res.data.milestones || [];
                    })
                    .catch(() => { this.loadFailed = true; })
                    .finally(() => { this.loaded = true; });
            },
            portraitUrl(image, fallback = 'M') {
                const folder = '/resources/images/profile/';
                if (!image) return folder + 'avatar' + fallback + '.png';
                return image.startsWith('http') || image.startsWith('/') ? image : folder + image;
            },
            formatDate(iso, fallback) {
                if (!iso) return fallback;
                const date = new Date(iso + 'T00:00:00Z');
                if (Number.isNaN(date.getTime())) return fallback;
                return new Intl.DateTimeFormat('en-GB', {
                    day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC'
                }).format(date);
            },
            formatMemoryMessage(raw) {
                const text = String(raw || '')
                    .replace(/\[style:[a-z0-9_]+\]\s*/gi, '')
                    .replace(/(?:\/resources\/(?:videos|images|audio|profile)|\/public\/uploads)\/[^\s"'<>]+/gi, '')
                    .replace(/\bpost_vid_[a-zA-Z0-9_\-.]+\.(?:mp4|webm|ogg|mov|m4v|m3u8)(?:\?[^\s"'<>#]*)?(?:#t=[0-9.,]+)?(?=\s|$)/gi, '')
                    .trim();
                if (!text) return '';
                const esc = (s) => String(s)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
                const cfg = window.ATG_LIVING_EMOJIS;
                let knownIds = null;
                if (cfg && Array.isArray(cfg.catalog) && cfg.catalog.length > 0) {
                    knownIds = new Set();
                    const toneable = new Set(cfg.toneable || []);
                    cfg.catalog.forEach((e) => {
                        knownIds.add(e.id);
                        if (toneable.has(e.id)) {
                            (cfg.tones || []).forEach((t) => knownIds.add(e.id.replace(/_3d$/, '_' + t + '_3d')));
                        }
                    });
                }
                const titleFor = (id) => {
                    const base = id.replace(/_(medium_light|medium_dark|light|medium|dark)_3d$/i, '_3d');
                    if (cfg && Array.isArray(cfg.catalog)) {
                        const hit = cfg.catalog.find((e) => e.id === base || e.id === id);
                        if (hit && hit.title) return esc(hit.title);
                    }
                    return esc(base.replace(/_3d$/i, '').split('_').filter(Boolean).map((w) => w.charAt(0).toUpperCase() + w.slice(1)).join(' ') || id);
                };
                return esc(text)
                    .replace(/:me_(hello|laugh|wow|love|nod|dance|point|clap)@([A-Za-z0-9_-]{1,64}):/gi, (_, reaction, uid) => {
                        const r = String(reaction).toLowerCase();
                        return '<img src="/api/emoji/avatar-sticker/' + encodeURIComponent(uid) + '/' + encodeURIComponent(r) + '?v=live2" alt="Avatar sticker: ' + esc(r) + '" width="24" height="24" class="atg-3d-emoji" style="vertical-align:middle;margin:0 2px;">';
                    })
                    .replace(/:([a-z0-9_]+_3d):/gi, (full, rawId) => {
                        const id = String(rawId).toLowerCase();
                        if (knownIds && !knownIds.has(id)) return full;
                        return '<img src="/public/img/emoji/' + id + '.svg?v=20261107a" onerror="if(!this.dataset.fb){this.dataset.fb=\'1\';this.src=\'/img/emoji/' + id + '.svg?v=20261107a\';}" alt="' + titleFor(id) + '" width="20" height="20" class="atg-3d-emoji" style="vertical-align:middle;margin:0 2px;">';
                    });
            },
            hasHighlights() {
                return (this.memories && this.memories.length > 0) ||
                       (this.milestones && this.milestones.length > 0) ||
                       (this.events && this.events.length > 0);
            }
        };
    };
}
</script>
