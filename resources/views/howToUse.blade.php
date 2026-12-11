@extends('layouts.landing_layout')

@section('title', 'Living Product Guide — How to Use FamilyPlatform')
@section('og_image', rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'https://myfamilyplatform.com'), '/') . '/public/images/og-how-to-use.jpg?v=1')
@section('data-page-id', 'how-to-use')

@section('content')
  <!-- Header Banner -->
  <header class="doc-center-header" style="background: #a31621 linear-gradient(135deg, #7a0e16 0%, #a31621 100%); padding: 60px 0; color: #ffffff; text-align: center;">
    <div class="container">
      <h1 class="display-5 fw-bold mb-2">Help Centre</h1>
      <p class="fs-5 mb-0" style="color: #fff7ed;">Master your family tree, preserve oral heirlooms, and connect generations.</p>
    </div>
  </header>

  <!-- Content Container -->
  <main class="container py-5">
    <div class="row justify-content-center">
      <div class="col-lg-10">
        <nav aria-label="Help Centre resources" class="d-flex flex-wrap gap-3 mb-4">
          <a class="d-inline-flex align-items-center" style="min-height: 44px;" href="/prompts">Family Archive Guides</a>
          <a class="d-inline-flex align-items-center" style="min-height: 44px;" href="/memory-prompts">Oral History Studio</a>
          <a class="d-inline-flex align-items-center" style="min-height: 44px;" href="/contact">Contact support</a>
        </nav>

        <!-- GEO Generative Engine Optimization Answer Capsule -->
        <section class="card border border-light-subtle shadow-sm rounded-4 mb-5 overflow-hidden bg-white" aria-labelledby="geo-quick-answers-heading">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-2 mb-2 text-uppercase tracking-wider fw-bold text-danger small">
              <i class="bi bi-patch-check-fill"></i> Verified Answer Capsule
            </div>
            <h2 id="geo-quick-answers-heading" class="fw-bold fs-3 text-dark mb-3">How do you preserve family memories and build a living family tree privately?</h2>
            <p class="lead text-secondary mb-4" style="line-height: 1.7;">
              <strong>To preserve family memories privately without third-party tracking, create an isolated family sanctuary on FamilyPlatform, invite relatives using a private Family Code, and build a living 7-generation family tree with encrypted voice capsules, oral history prompts, and collaborative milestone archives.</strong>
            </p>
            <div class="row g-3">
              <div class="col-md-4">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <div class="fw-bold text-dark mb-1">1. Private Family Sanctuary</div>
                  <p class="small text-muted mb-0">Closed, invitation-only network isolated from external search crawlers and commercial advertising algorithms.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <div class="fw-bold text-dark mb-1">2. 7-Generation Dynasty Tree</div>
                  <p class="small text-muted mb-0">Ego-centric family tree connecting ancestors (-7) and descendants (+7) with zero node overlapping.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <div class="fw-bold text-dark mb-1">3. Oral Voice Capsules</div>
                  <p class="small text-muted mb-0">Guided sensory memory prompts to chronicle grandparent wisdom and childhood stories before they are lost.</p>
                </div>
              </div>
            </div>
            <div class="alert alert-light border mt-4 mb-0 d-flex flex-wrap gap-3 align-items-center justify-content-between">
              <div class="small text-secondary">
                <strong class="text-dark">Eligibility &amp; Pricing:</strong> FamilyPlatform is <strong>completely free (&pound;0 forever)</strong> with <strong>zero third-party ad tracking</strong> and configurable profile visibility (<em>Public</em>, <em>Family Only</em>, or <em>Private</em> in Account Settings, with emails and phone numbers always hidden from directory listings). You must be <strong>13 or over</strong> to register an independent account; children under 13 may only join via a parent-managed <strong>Family PIN</strong>.
              </div>
            </div>
          </div>
        </section>

        <!-- Pillar 0: Homepage Heritage & Celebration Ambient Reel -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-camera-reels-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">Family Sanctuary Atmosphere &amp; Ambient Hero Reel</h3>
                <span class="badge bg-primary" style="background: #a31621 !important;">Living Heritage Experience</span>
              </div>
            </div>

            <p class="lead text-secondary">
              The FamilyPlatform homepage welcomes relatives with a cinematic, looping ambient film capturing multi-generational family life across garden reunion dinners, grandparent-grandchild photo albums, three-generation candlelit birthday celebrations, and golden-hour autumn park walks.
            </p>

            <div class="row g-4 mt-2">
              <div class="col-md-6">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-display text-primary me-2"></i>Desktop &amp; High-Bandwidth Display</h6>
                  <p class="small text-muted mb-0">
                    On screens 768px and wider, an optimised 720p H.264 ambient video plays quietly with sound muted, framed beneath a rich midnight-crimson heritage scrim that guarantees crisp text contrast.
                  </p>
                </div>
              </div>
              <div class="col-md-6">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-phone text-success me-2"></i>Mobile &amp; Reduced Motion Fallback</h6>
                  <p class="small text-muted mb-0">
                    On mobile devices or when Reduced Motion is enabled in device settings, the video is instantly replaced with an eager-loaded still poster, and a 44px <em>Pause ambient video</em> toggle allows instant pause or resume at any time.
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Pillar 1: 7-Generation Dynasty Navigation -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-diagram-3-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">1. Navigating Your 7-Generation Dynasty Tree</h3>
                <span class="badge bg-teal text-white" style="background: #a31621;">Core Architecture</span>
              </div>
            </div>

            <p class="lead text-secondary">
              FamilyPlatform provides a panoramic, ego-centric family tree canvas rendering up to 7 generations upwards (-1 to -7) and downwards (+1 to +7) with complete collateral and spouse integration.
            </p>

            <div class="row g-4 mt-2">
              <div class="col-md-6">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-arrow-up-circle-fill text-primary me-2"></i>Upwards Ancestry (-1 to -7)</h6>
                  <p class="small text-muted mb-0">
                    Traverse from Parents (-1) through Grandparents (-2), Great-Grandparents (-3), up to 5th Great-Grandparents (-7). Both paternal and maternal unions are rendered symmetrically without node overlap.
                  </p>
                </div>
              </div>
              <div class="col-md-6">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-arrow-down-circle-fill text-success me-2"></i>Downwards Descendants (+1 to +7)</h6>
                  <p class="small text-muted mb-0">
                    Explore your Children (+1), Grandchildren (+2), Great-Grandchildren (+3), down to 5th Great-Grandchildren (+7), including all partners, spouses, and collateral sibling downlines.
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Pillar 2: Kinship Auto-Matching Resolution -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-person-check-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">2. Intelligent Kinship Auto-Matching ("Is This You?")</h3>
                <span class="badge bg-primary">New in v9.2</span>
              </div>
            </div>

            <p class="lead text-secondary">
              When a relative registers independently or readjusts their Family Code, our multi-vector entity resolution engine automatically pairs them with their position on the live tree.
            </p>

            <div class="alert alert-info border-0 rounded-3 mb-4" style="background: rgba(163,22,33, 0.08);">
              <h6 class="fw-bold text-primary mb-1"><i class="bi bi-magic me-2"></i>How the Auto-Matching Engine Works:</h6>
              <ul class="mb-0 small text-dark ps-3">
                <li><strong>Yoruba & Anglo Diminutive AI:</strong> Recognises nicknames like <em>Tunde &harr; Babatunde</em>, <em>Kemi &harr; Oluwakemi</em>, <em>Bola &harr; Adebola</em>, and <em>Dami &harr; Damilola</em>.</li>
                <li><strong>Kinship Context Prompt:</strong> Displays the exact family relation: <em>"We found Tunde Adeyemi (Brother of Kemi • Son of Kunle &amp; Folake). Is this you?"</em></li>
                <li><strong>Single-Click Grafting:</strong> If you already added children or a spouse, clicking <strong>"Yes, Connect My Account"</strong> automatically grafts your entire subtree onto the family tree without duplication.</li>
                <li><strong>Kinship Radar &amp; Customisable Discovery:</strong> Tapping the settings slider icon beside <strong>Radar Active</strong> opens your preferences modal to toggle In-Law suggestions, maternal maiden lineage signals, adjust match sensitivity (50%+, 70%+, 80%+), or pause radar discovery with instant state restoration.</li>
                <li><strong>Adversarial IDOR & Concurrency Guards:</strong> Row-level pessimistic locks (<code>FOR UPDATE</code>) and tenant isolation guarantee zero duplicate claims or cross-family access.</li>
              </ul>
            </div>
          </div>
        </div>

        <!-- Pillar 3: Living Voice Capsules -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
                <i class="bi bi-mic-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">3. Living Voice Capsules (Oral Heritage)</h3>
                <span class="badge bg-warning text-dark">Audio Preservation</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Photographs show how ancestors looked; voice capsules preserve who they were. Attach high-fidelity spoken stories directly to any family node.
            </p>

            <ol class="text-secondary ps-3 mb-4">
              <li class="mb-2">Click on any relative's card on the family tree canvas.</li>
              <li class="mb-2">Click <strong>"Record / Upload Voice Capsule"</strong> in the slide-out dossier.</li>
              <li class="mb-2">Record oral histories, lullabies, ancestral blessings, or life advice.</li>
              <li class="mb-2">Recordings are encrypted and streamable exclusively by authenticated family members.</li>
              <li class="mb-2"><strong>Honouring Deceased Ancestors:</strong> Relatives marked as deceased are respectfully distinguished with a 🕊️ In Memory banner, silver/slate ribbons, grayscale portraits, and lifespan dates across the Canvas Tree, Pedigree Outline, and Radial Fan Chart.</li>
              <li class="mb-2"><strong>Living Canvas &amp; In-Place Quick Actions:</strong> Organic curved Bézier connectors, lineage-role borders (Gold for <em>You</em>, Emerald-Indigo for direct bloodline, and Slate-Rose for in-laws), and hover/tap path illumination let you trace how any relative connects to you at a glance. Select any node to reveal <strong>+ Parent</strong>, <strong>+ Partner</strong>, and <strong>+ Child</strong> handles right on the canvas.</li>
              <li><strong>Tree-Estimated DNA, Heritage Rings &amp; DNA Lens:</strong> Every biological node displays a 10px Heritage Ring and persistent <strong>Estimated Shared DNA %</strong> badge calculated from your tree structure (via Wright's Coefficient of Relationship). Toggle <strong>DNA Lens</strong> in the toolbar to highlight biological inheritance curves and estimated DNA % directly along connecting lines, or click <strong>"Curate DNA &amp; Ethnicity Make-up"</strong> to record optional test breakdowns and haplogroups.</li>
            </ol>
          </div>
        </div>

        <!-- Pillar 4: Multi-Touch Onboarding Lifecycle -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(16, 185, 129, 0.12); color: #10b981;">
                <i class="bi bi-envelope-heart-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">4. Family Code Sharing & Lifecycle Flywheel</h3>
                <span class="badge bg-success">Automated Growth</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Every family is assigned a unique, prestigious <strong>Family Code</strong>. Sharing this code is the fastest way to assemble your dynasty.
            </p>

            <div class="row g-3">
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-teal text-white mb-2" style="background: #a31621;">Touch 1 (Day 1)</span>
                  <h6 class="fw-bold text-dark">Lineage Kickstart</h6>
                  <p class="small text-muted mb-0">Helpful tips via Email and WebPush guiding new members to add parents and siblings in under 60 seconds.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-warning text-dark mb-2">Touch 2 (Day 3)</span>
                  <h6 class="fw-bold text-dark">Voice Heirlooms</h6>
                  <p class="small text-muted mb-0">Curated interview questions to ask elders, preserving authentic oral stories before memories fade.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-primary mb-2">Touch 3 (Day 7)</span>
                  <h6 class="fw-bold text-dark">WhatsApp Flywheel &amp; Kinship Picker</h6>
                  <p class="small text-muted mb-0">Categorised <strong>Invite Others</strong> picker (<em>All</em>, <em>Close</em>, <em>Extended</em>, <em>Custom</em>) with 1-tap presets for Mum, Dad, Sister, Brother, Spouse, Son/Daughter, <strong>Uncle</strong>, <strong>Aunt</strong>, Grandparent, Cousin, Niece/Nephew, or <strong>Add your own…</strong> to personalise any title and name.</p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Pillar 4b: Birth / Maiden Family Code (RFC-0004) -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden" id="playbook-birth-family">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(184,32,44, 0.12); color: #b8202c;">
                <i class="bi bi-diagram-3-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">4b. Your Birth / Maiden Family Code</h3>
                <span class="badge" style="background:#b8202c;">Dual Lineage</span>
              </div>
            </div>
            <p class="lead text-secondary">
              Married women keep two family circles: the household they live in and the family they were born into. Your household code never changes; your birth family gets its own code.
            </p>
            <div class="row g-3">
              <div class="col-md-3">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-primary mb-2">Step 1 &middot; Settings &rarr; Family Network</span>
                  <h6 class="fw-bold text-dark">Create or link</h6>
                  <p class="small text-muted mb-0"><strong>Create</strong> a new code from your maiden name if your parents and siblings are not here yet, or <strong>link</strong> to an existing code by naming a family member who can confirm you.</p>
                </div>
              </div>
              <div class="col-md-3">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-warning text-dark mb-2">Step 2 &middot; Verification</span>
                  <h6 class="fw-bold text-dark">Only families you belong to</h6>
                  <p class="small text-muted mb-0">A code you created is yours for good. A linked code needs approval from a real member of that family, and you can unlink it any time without deleting their tree.</p>
                </div>
              </div>
              <div class="col-md-3">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-success mb-2">Step 3 &middot; Lineage Trees</span>
                  <h6 class="fw-bold text-dark">Invite with the right code</h6>
                  <p class="small text-muted mb-0">Choose <em>My Birth / Maiden Family</em> (auto-selected for Mum, Dad, Sister, Brother, Uncle, Aunt, and Grandparent). Invitations and new relatives land in your birth family tree, not your household tree.</p>
                </div>
              </div>
              <div class="col-md-3">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-info text-dark mb-2">Step 4 &middot; Post Composer</span>
                  <h6 class="fw-bold text-dark">Target audience control</h6>
                  <p class="small text-muted mb-0">Decide if your post broadcasts to <strong>All Families</strong>, <strong>Birth Family Only</strong>, or <strong>Married Family Only</strong> to keep heritage stories private.</p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Pillar 4c: Change the Family Code by Family Vote (RFC-0005) -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden" id="playbook-code-rename">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-ui-checks-grid fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">4c. Changing Your Family Code</h3>
                <span class="badge" style="background:#a31621;">Family Vote</span>
              </div>
            </div>
            <p class="lead text-secondary">
              The person who created the family code can propose a new one, but never alone: the whole family votes first. If more members vote yes than no, the code changes for everyone automatically.
            </p>
            <div class="row g-3">
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-primary mb-2">Step 1 &middot; Settings &rarr; Family Network</span>
                  <h6 class="fw-bold text-dark">Creator proposes</h6>
                  <p class="small text-muted mb-0">Type the new code (4&ndash;12 letters or numbers) and tap <em>Ask my family to vote</em>. A poll appears in the family feed and every member is notified.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-warning text-dark mb-2">Step 2 &middot; Seven days to vote</span>
                  <h6 class="fw-bold text-dark">Most of the family must agree</h6>
                  <p class="small text-muted mb-0">Each member has one vote and can change it until the vote closes. When voting ends, the change goes ahead if more members voted yes than no (and at least one member besides the creator voted), so members who never vote do not hold it back. If over half the family says yes it happens straight away; if no votes reach half the family it stops.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-success mb-2">Step 3 &middot; Automatic</span>
                  <h6 class="fw-bold text-dark">Everyone moves together</h6>
                  <p class="small text-muted mb-0">Your tree, posts, events, journals and invites move to the new code and everyone is notified. Old invite links keep working. The code can be changed once every 30 days.</p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Pillar 4d: Migrating Family Codes & Tree Preservation (RFC-0006) -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden" id="playbook-family-migration">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-arrow-left-right fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">4d. Migrating Family Codes & Tree Preservation</h3>
                <span class="badge" style="background:#a31621;">Zero Data Loss</span>
              </div>
            </div>
            <p class="lead text-secondary">
              When joining an existing family network or merging branches, your historical family tree is never lost. The system preserves access to your origin lineage and seamlessly grafts your ancestors, partners, and children into your new family tree.
            </p>
            <div class="row g-3">
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-primary mb-2">Step 1 &middot; Migration Invitation</span>
                  <h6 class="fw-bold text-dark">Join or Nudge</h6>
                  <p class="small text-muted mb-0">Accept a relative's migration nudge or request to join their family code. All previous feed posts, events, and milestone records transfer with you atomically.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-warning text-dark mb-2">Step 2 &middot; Automated Tree Grafting</span>
                  <h6 class="fw-bold text-dark">Sub-Tree Integration</h6>
                  <p class="small text-muted mb-0">The platform automatically grafts your previously built tree&mdash;parents, children, and partners&mdash;directly onto your node in the new family tree without duplicate root stubs.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-success mb-2">Step 3 &middot; Multi-Lineage Family Tree</span>
                  <h6 class="fw-bold text-dark">Switch Lineages Freely</h6>
                  <p class="small text-muted mb-0">Your origin family code remains approved in your account. You can switch between your primary family tree and origin branches anytime using the Family tree header dropdown.</p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Pillar 5: Gamified Lineage Quests & WhatsApp Flywheel -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(16, 185, 129, 0.12); color: #10b981;">
                <i class="bi bi-compass-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">5. "The Missing Link" WhatsApp Quests</h3>
                <span class="badge bg-success">Viral Acquisition</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Turn incomplete family branches into exciting family sleuthing missions. The platform scans your tree, identifies gaps (missing grandparents, unrecorded maiden names, or unclaimed cousins), and provides pre-composed WhatsApp questions.
            </p>

            <div class="p-3 rounded-3 bg-light border mb-3">
              <div class="d-flex align-items-center gap-2 mb-1">
                <i class="bi bi-whatsapp text-success fs-5"></i>
                <span class="fw-bold text-dark">1-Tap WhatsApp Collaboration</span>
              </div>
              <p class="small text-muted mb-0">
                Click <strong>"Quests"</strong> on your family tree canvas to view active missions. Tap <strong>"Ask on WhatsApp"</strong> to instantly message Uncle Tunde or Auntie Funke with an opaque, 256-bit signed claim link that pre-fills their details in 10 seconds.
              </p>
            </div>
          </div>
        </div>

        <!-- Pillar 6: Sunday Family Rituals, Superlatives & "Guess Who" -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
                <i class="bi bi-trophy-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">6. Sunday Family Rituals, Superlatives &amp; "Guess Who"</h3>
                <span class="badge bg-warning text-dark">Weekly Ritual</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Every Sunday, FamilyPlatform automatically drops a lively, authentic family poll — rotating across hilarious Family Superlatives (voting on real relatives), Relative Spotlights, cultural debates, and WhatsApp group lore. Vote in the feed, see live results, and debate with the clan in the comments!
            </p>

            <div class="p-3 rounded-3 bg-light border mb-3">
              <div class="d-flex align-items-center gap-2 mb-1">
                <i class="bi bi-bar-chart-line-fill text-primary fs-5"></i>
                <span class="fw-bold text-dark">Our Family Week in Numbers (60fps Weekly Fun Facts Reel &amp; Sunday Digest)</span>
              </div>
              <p class="small text-muted mb-0">
                Each Sunday–Saturday week, FamilyPlatform automatically curates and publishes <strong>Our Family Week in Numbers</strong> directly to your family feed, the <strong>Family Reels &amp; Stories</strong> tray, and your Sunday Family Sanctuary Digest — highlighting total moments and photos shared, the week’s Top Storyteller, your family’s Golden Hour, and the Most-Loved Moment in a 60fps animated presentation (16:9 &amp; 9:16). You can also tap <strong>✨ Fun Facts</strong> at the top of the Reels tray at any time to refresh this week’s numbers in place and jump straight to the presentation.
              </p>
            </div>

            <div class="p-3 rounded-3 bg-light border mb-3">
              <div class="d-flex align-items-center gap-2 mb-1">
                <i class="bi bi-stars text-warning fs-5"></i>
                <span class="fw-bold text-dark">Custom "Guess Who" &amp; Banter Challenges</span>
              </div>
              <p class="small text-muted mb-0">
                Any family member can also post their own throwback photo challenge or poll using the <strong>"👶 Guess Who"</strong> or <strong>"🧠 Family Lore"</strong> templates in the post composer to spark spirited multi-generational debates.
              </p>
            </div>

            <div class="p-3 rounded-3 bg-light border">
              <div class="d-flex align-items-center gap-2 mb-1">
                <i class="bi bi-stars text-danger fs-5"></i>
                <span class="fw-bold text-dark">Scenic Post Backdrops, 1-Tap In-Feed Stage Switcher &amp; Living Expressions</span>
              </div>
              <p class="small text-muted mb-0">
                Tap <strong>Backdrop (Aa)</strong> on the feed composer — or use the <strong>✨ Add Backdrop</strong> swatch bar on any of your published text posts — to frame quotes, proverbs, and family reflections over 13 animated atmospheric scenes (<strong>Starlight Bokeh</strong>, <strong>Golden Fireflies</strong>, <strong>Sunset Horizon</strong>, <strong>Enchanted Forest</strong>, <strong>Deep Ocean</strong>, <strong>Rose Velvet</strong>, <strong>Aurora Sky</strong>, <strong>Royal Noir</strong>, <strong>Solar Galaxy</strong> with orbiting planets, plus festive Xmas editions <strong>Snowfall</strong>, <strong>Cosy Hearth</strong>, <strong>Fairy Lights</strong>, and <strong>Winter Gold</strong>) or 6 <strong>3D Milestone Stages</strong> (Grand, Aurora Prism, Heirloom, Dynasty, Roundtable, and Governance), and revert to plain text anytime. Comment threads support multi-tab <strong>Standard Emojis</strong>, <strong>✨ Living 3D Emojis</strong>, <strong>🙋 Me-Stickers</strong>, and <strong>🎬 Family GIFs</strong>, automatic reply flattening with collapsible long discussions, and self-healing island isolation so every post card stays responsive.
              </p>
            </div>
          </div>
        </div>

        <!-- Pillar 6b: Family Arcade (KinZip, KinGrid, KinWord & KinPulse) -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(245, 158, 11, 0.16); color: #b45309;">
                <i class="bi bi-trophy-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">6b. Family Arcade — Daily Puzzles, Live Races &amp; Family Cup</h3>
                <span class="badge bg-danger text-white">Creative Studio &rarr; Family Arcade</span>
              </div>
            </div>
            <p class="lead text-secondary">
              Compete daily across twelve mobile-optimised puzzles — <strong>KinZip</strong> (connect numbered dots in order while filling every cell around walls), <strong>KinGrid</strong> (number deduction with inequality clues), <strong>KinWord</strong> (4&times;4 family &amp; wordplay quartets), <strong>KinPulse</strong> (3D-tilted harmonic memory sequences), <strong>Wordie</strong> (5-letter daily word deduction with an adaptive virtual keyboard), <strong>Cheeseboard</strong> (LinkedIn &ldquo;Queens&rdquo;-style territorial crown placement — clarified from traditional chess), <strong>Family Chess</strong> (classical 8&times;8 strategy against the ATG Bot or relatives with legal moves and checkmate detection), <strong>Ayò Olópon</strong> (the revered Yorùbá intellectual board of kings with 12 hollows, 48 seeds, and authentic capture rules), <strong>Minesweeper</strong> (tactical 8&times;8 gem hunting &amp; safe pathfinding), <strong>KinMaths</strong> (timed mental arithmetic sprints), <strong>KinGeo</strong> (world heritage &amp; diplomacy challenges), and <strong>KinVault Royale</strong> (hybrid tactical vault game combining 2&times; Power Shots, a 6&times;6 Coordinate Radar Grid, 5 Crown Collection Columns, a 7&times;7 Diamond Word Vault, and an interactive 60fps physics orb-drop bonus) — built with responsive boards and touch-first controls across phones, tablets, and desktops.
            </p>
            <div class="p-3 rounded-3 bg-light border">
              <div class="d-flex align-items-center gap-2 mb-1">
                <i class="bi bi-award-fill text-warning fs-5"></i>
                <span class="fw-bold text-dark">Bragging Rights, Ghost Races &amp; 3D Trophies</span>
              </div>
              <p class="small text-muted mb-0">
                Right on the Family Feed, the <strong>Daily Family Arcade</strong> banner showcases today’s featured challenge with a looping <strong>Live Play</strong> miniature board motion preview (complete with a one-tap <em>Pause / Watch Demo</em> toggle and automatic reduced-motion support). Inside any of the 12 games, an always-accessible <strong>3-Step Quick Guide</strong> sits above the board (with symbol keys like KinGrid’s bigger/smaller arrows and live duplicate feedback), and tapping <strong>Step-by-Step Demo</strong> or <strong>How to Play</strong> opens a paced walkthrough with <strong>Prev / Next</strong> controls and live narration. Then race the ATG Algorithm Bot or a relative’s ghost, climb the Weekly &amp; All-Time <strong>Family Cup</strong> league tables, earn dynamic <em>“Best of the Family”</em> crown badges on the Family Tree, Profile, and Feed, and share bespoke high-definition <strong>Game Preview &amp; Beat My Score</strong> cards (featuring live board artwork for all twelve games and your chosen difficulty) on WhatsApp, Messages, Facebook, or X — friends outside your family can play your exact puzzle straight away without signing in, and you can track their opens, plays, completions, and sign-up clicks right inside Family Arcade. Similarly, when you share a family post or Daily Spark, unregistered relatives see a rich preview behind a dismissible <strong>Guest Gate</strong> with one-tap Google, Facebook, Apple, or email sign-in — plus a <strong>Skip</strong> option to preview the card first. Enable push notifications to receive smart daily streak and family-challenge nudges (capped at one per day and automatically paused if you have already played today).
              </p>
            </div>
          </div>
        </div>

        <!-- Pillar 7: Dynamic WhatsApp Family Status Flyer -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-card-image fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">7. WhatsApp Family Status Flyer</h3>
                <span class="badge bg-primary">Social Proof &amp; Pride</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Celebrate your family dynasty with a luxury heraldic status card. Rendered 100% client-side via HTML5 Canvas, this high-resolution graphic summarizes your total connected members, generations recorded, and cities spanned.
            </p>

            <div class="p-3 rounded-3 bg-light border">
              <p class="small text-muted mb-0">
                Click <strong>"WhatsApp Flyer"</strong> on the family tree to preview your clan crest. Use <strong>"Share to WhatsApp"</strong> on mobile to pass the image directly into family group chats via the native Web Share API.
              </p>
            </div>
          </div>
        </div>

        <!-- Pillar 8: Living Heritage Time Capsule Vault -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(184,32,44, 0.12); color: #ef6b73;">
                <i class="bi bi-hourglass-split fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">8. Digital Time Capsule Vault</h3>
                <span class="badge" style="background: #ef6b73; color: #fff;">Generational Preservation</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Seal personal letters, prayers, and words of wisdom for children and grandchildren locked until future milestone dates (such as an 18th/21st birthday, graduation, or wedding).
            </p>

            <div class="p-3 rounded-3 bg-light border">
              <p class="small text-muted mb-0">
                All time capsule contents are cryptographically sealed with zero-trust server-side redaction—preserving surprises and anticipation until the exact arrival date.
              </p>
            </div>
          </div>
        </div>

        <!-- Pillar 8b: Profile Cover Photo -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-image fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">8b. Your Profile Cover Photo</h3>
                <span class="badge" style="background: #a31621; color: #fff;">Personalise</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Put a family portrait, your hometown or a favourite reunion photo behind your profile card. On your home page, tap the banner above your profile picture to add a cover.
            </p>

            <ul class="text-secondary small mb-3">
              <li>JPG, PNG, WebP or HEIC, up to 10 MB. Large photos are resized automatically.</li>
              <li>Once a cover is set, tap it to open a short menu: <strong>Change photo</strong>, <strong>Reposition</strong> or <strong>Remove</strong>.</li>
              <li><strong>Reposition</strong> lets you drag the photo (or use the arrow keys) to choose which part shows. Tap <strong>Save</strong> to keep it or <strong>Cancel</strong> to undo. It also opens straight after you upload a new cover.</li>
              <li>Cover photos also appear in your photo gallery, alongside your profile pictures.</li>
            </ul>

            <div class="p-3 rounded-3 bg-light border">
              <p class="small text-muted mb-0">
                Every cover is checked against its file type and scanned before it is saved, using the same upload safeguards as your profile picture.
              </p>
            </div>
          </div>
        </div>

        <!-- Pillar 8c: Interactive Profile Tour -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-compass-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">8c. Interactive Profile Tour</h3>
                <span class="badge" style="background: #a31621; color: #fff;">Guided Walkthrough</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Explore every feature on your home profile page with an interactive step-by-step spotlight tour—covering your cover photo, Family Codes, FamChat, Quick Actions, Post Composer, Reels, Events, and Heritage Rituals.
            </p>

            <ul class="text-secondary small mb-3">
              <li><strong>Close for now:</strong> Tap the close button (<strong>&times;</strong>), press <strong>Escape</strong>, or tap outside the card to pause the tour for your current session.</li>
              <li><strong>Permanently dismiss:</strong> Tap <strong>Don&rsquo;t show again</strong> (or finish the final step) to stop the tour from opening automatically on future visits.</li>
              <li><strong>Reopen anytime:</strong> Tap the <strong>Profile Tour</strong> button on your profile card or inside Quick Actions whenever you want a refresher.</li>
            </ul>
          </div>
        </div>

        <!-- Pillar 9: Privacy, Two-Factor Authentication (2FA) & Passkeys -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #0ea5e9;">
                <i class="bi bi-shield-lock-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">9. Privacy, Two-Factor Authentication &amp; Passkeys</h3>
                <span class="badge bg-info text-dark">Account Security</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Manage your profile, passwords, notifications, lineage settings, and privacy from one instant-save <strong>Account Settings</strong> hub &mdash; complete with quick settings search, zero-reload updates, and unsaved-change protection.
            </p>

            <div class="p-3 rounded-3 bg-light border">
              <p class="small text-muted mb-0">
                Inside <strong>Account Settings &rarr; Privacy</strong>, toggle <strong>Two-Factor Authentication (2FA)</strong> <strong>ON</strong> to require a six-character email verification code whenever you sign in with your password, or switch it <strong>OFF</strong> for direct password sign-in. You can also register <strong>FaceID / TouchID Passkeys</strong> for instant 1-tap biometric login, export or schedule deletion of your personal data, and silently <strong>Restrict Family Members</strong> to choose exactly which relatives can see your posts, comments, reels, events, journals, announcements, time capsules, and notifications. From <strong>Family Network &amp; Code</strong>, you can also link a secondary Birth / Maiden Family code, propose a family-wide vote to rename your code, or branch out solo.
              </p>
            </div>
          </div>
        </div>

        <!-- Pillar 10: Family Chronicles, Announcements & Public Blog -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-journal-richtext fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">10. Family Chronicles, Announcements &amp; Public Blog</h3>
                <span class="badge" style="background: #a31621; color: #fff;">Storytelling &amp; Insights</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Members can spark daily conversations with the <strong>Daily Family Spark</strong> card at the top of the feed (rotating quick polls, heritage questions, and archive flashbacks into one living thread, with 1-tap privacy-safe WhatsApp sharing), paste <strong>Instagram Reels, YouTube, TikTok, or Google Photos</strong> links for native portrait/landscape video playback with clean uncropped posters and real creator captions, discover hidden gems via entertaining <strong>In-Feed Feature Spotlights</strong> (playful, story-driven cards interleaved in your feed — from settling lighthearted sibling debates at the <em>Family RoundTable</em> to <em>Then &amp; Now</em> photo recreations with 1-tap WhatsApp sharing, Feed reposting, and 60fps Time-Warp Reels — with 1-tap launch, "Next Idea" shuffling, and dismiss controls), enjoy automated <strong>Family Historian</strong> timeline cards (featuring full-width 1200×1200 studio 3D birthday party cards, separate Birthday Day reveal posts for your <strong>Signed Group Greeting Card</strong> and <strong>Goodwill Video Cinema</strong> when tributes are recorded — each tagging the celebrant with 1-tap celebration buttons — heritage anniversary spotlight cards, monthly birthdays with Day &amp; Month only, weekly rotating highlights on family occupations, tree roots, anniversaries, and favourite memories, plus 1-tap <strong>🎬 Animate &amp; ✨ Share to Feed</strong> on any feed photo or card to publish a 60fps animated motion clip straight to your family stream), preserve rich family chronicles with the built-in AI Story Assistant at <strong>Family Journal</strong>, post short-form video memories in <strong>Family Reels</strong>, stay informed with friendly verified <strong>Platform Announcements</strong> on everyone's feed, and explore public heritage articles on our <a href="/blogs" class="fw-bold text-decoration-none" style="color: #7a0e16;">Public Blog</a>.
            </p>

            <div class="row g-3 mb-3">
              <div class="col-md-6">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-trash3 text-danger me-2"></i>Author Deletion Rights</h6>
                  <p class="small text-muted mb-0">
                    You have complete control over your content. You can delete your own posts, reels, and comments at any time with a single tap.
                  </p>
                </div>
              </div>
              <div class="col-md-6">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-shield-check text-primary me-2"></i>Account Holder Moderation</h6>
                  <p class="small text-muted mb-0">
                    As the creator of a post or reel, you maintain full moderation authority to remove any undesired, inappropriate, or sensitive comments left on your content.
                  </p>
                </div>
              </div>
              <div class="col-12">
                <div class="p-3 rounded-3 bg-light border">
                  <h6 class="fw-bold text-dark"><i class="bi bi-eye text-primary me-2"></i>Post &amp; Comment Views Transparency &amp; Author Viewers Roster</h6>
                  <p class="small text-muted mb-0">
                    Keep track of family engagement with live view counts on feed posts, comments, and <strong>Family Reels</strong>. As the author of a post or comment, you can tap directly on the view counter (e.g. '12 views' on your post or '3 views' on your comment) to open the interactive <strong>Author Viewers Roster</strong> modal. This reveals exactly which relatives have seen your content, complete with profile avatars, relative timestamps ('2 hours ago'), repeat view tallies, and an in-modal search filter. For relatives who are not the author, view tallies remain transparent and read-only.
                  </p>
                </div>
              </div>
              <div class="col-12">
                <div class="p-3 rounded-3 bg-light border">
                  <h6 class="fw-bold text-dark"><i class="bi bi-chat-heart text-danger me-2"></i>Reels Comments Parity &amp; Interactive Features</h6>
                  <p class="small text-muted mb-0">
                    Comments on <strong>Family Reels</strong> enjoy full functional parity with standard post comments: organise discussions into <strong>1-level threaded replies</strong>, attach vibrant animated stickers from our curated <strong>Family GIF</strong> catalogue, react with emotional emoji pickers (Like, Love, Haha, Wow, Sad, Angry), and edit your own comments inline with instant preview.
                  </p>
                </div>
              </div>
              <div class="col-12">
                <div class="p-3 rounded-3 bg-light border">
                  <h6 class="fw-bold text-dark"><i class="bi bi-emoji-smile text-warning me-2"></i>3D Avatar &amp; Emoji Studio (Creative Studio &rarr; 3D Avatar Studio)</h6>
                  <p class="small text-muted mb-0">
                    Open <strong>Creative Studio &rarr; 3D Avatar Studio</strong> (<a href="/member/emoji-studio">Emoji Studio</a>) from the top navigation bar or Creative Studio Hub to build an avatar that looks like you: a Gender Expression choice (Neutral, Feminine or Masculine) that never limits your other options, 13 skin tones, vitiligo and freckles, 5 face and eye shapes, 21 hairstyles and headwear (including hijab, dastar, gele and kufi), hair colours, facial hair, outfits and eyewear. Use the built-in <strong>🕰️ Restore Old Photo</strong> tab (or the <em>Restore Old Photo</em> button in Photo to Avatar) to clean scratches, trim print borders, de-glare, and colourise vintage portraits with the Before / After slider — then tap <strong>Use as Avatar Portrait</strong> or <strong>🎬 Now Make It Move</strong> without re-uploading. In <strong>My photo</strong> mode, your real portrait comes to life on our 60fps 2.5D Living Canvas with breathing, eye micro-blinks, spring-damped cursor/tilt parallax, Verlet reaction particle bursts, themed challenge frames (Birthday Toast, Sunday Groove, Proud Moment, Big News), unlockable aura packs, on-device <strong>Talk &amp; sing mode</strong>, and one-tap <strong>Download animation</strong> &amp; <strong>Share animation</strong> (MP4/WebM video with a public <a href="/living-avatar">Try Living Avatar</a> challenge link). In the <strong>Living Photo</strong> tab (or by tapping <strong>✨ Living Avatar</strong> directly on any photo in your post feed or photo lightbox), the <strong>ATG Photo-to-Avatar Transformation Engine</strong> automatically transforms your portrait, post photo, webcam snapshot, or existing profile picture into an OpenArt-calibre stylised avatar across six curated art styles (<em>Illustrated Comic</em>, <em>Anime Cel-Shade</em>, <em>3D Studio Render</em>, <em>Royal Oil Portrait</em>, <em>Retro Pop Art</em>, and <em>Polished Headshot</em>) while preserving your exact facial geometry, complexion undertone, hairstyle and pose. Drag the interactive <strong>Before / After split-comparison slider</strong> to inspect the transformation side by side, fine-tune Stylisation Strength, Ink Linework Crispness and Facial Detail Preservation in real time, or tap <strong>Generate Neural AI Avatar (HD)</strong> to regenerate. Use the <strong>Pop out</strong> button (or simply scroll down on mobile) to keep a floating <strong>Picture-in-Picture (PiP)</strong> preview of your Living Photo pinned on screen while adjusting styles and sliders, and tap it to expand full-screen. Tap <strong>🎬 Generate Living Video</strong> to compile a downloadable photo-to-video clip (Smile, Wave &amp; Gesture, Joyful Laugh, Gentle Nod, or Speak Tribute — using your own recorded/uploaded voice or natural AI voiceover), tap <strong>✨ Use as Profile Picture</strong> to set it directly as your Living Profile Picture (or tap any profile picture to open the viewer lightbox and select <strong>Animate Photo</strong>), tap <strong>📣 Post to Family Feed</strong> to publish your stylised Living Photo straight to the family timeline with a custom caption, or download an HD PNG. When sharing any of your posts from the family feed, tap the green share button to open the <strong>WhatsApp &amp; Social Media Share Hub</strong> with one-tap sharing to WhatsApp, Facebook, X (Twitter), LinkedIn, Telegram, Messages, Email, and Copy Link. Your 3D cartoon avatar also follows your cursor or your phone's tilt, and tapping the reaction bar (👋 😂 😮 ❤️ 🙆 💃 🫵 👏) makes it wave, laugh, point at you or clap. Turn on <strong>Talk mode</strong> and its mouth moves when you speak; the audio stays on your device. In <strong>Living Emojis</strong>, every emoji moves — including <strong>Yes, You!</strong> (a hand that jabs straight at the reader) and <strong>Applause</strong> (clapping hands). Pick a skin tone for the hand and people emojis (Hello Kin, Held With Love, Ancestral Blessing, Kinship Embrace, Yes, You!, Applause), tap one to copy it, then paste it into any post or comment — or choose it from <em>✨ 3D Family Emojis</em> in the post composer. In the feed it animates, a post that is only living emojis shows them sticker-sized, and anyone can tap one to view it in 3D / AR.
                  </p>
                  <p class="small text-muted mb-0 mt-2">
                    <strong>Living emojis in posts &amp; comments:</strong> add them from the post composer's <em>✨ 3D Family Emojis</em> tab, or from the <em>✨ Living</em> tab in any comment's emoji picker (it follows your skin-tone choice). In the feed, <strong>tap a living emoji to play it</strong> with a burst of hearts, confetti or stars; tap it again within a moment to open it in 3D / AR.
                  </p>
                  <p class="small text-muted mb-0 mt-2">
                    <strong>🙋 Me-stickers &amp; Personal Profile Timeline Parity:</strong> post <em>yourself</em> waving, laughing, dancing, clapping and more. With a profile photo, the sticker is your real photo (untouched) with hands in your own skin tone that clap, wave, point and gasp. Emoji Studio finds your face on your device and zooms the sticker in on it. Prefer a cartoon? Switch to <em>🎨 Cartoon</em> in Emoji Studio. Pick one from the <em>🙋 Me</em> tab in the post composer or any comment's emoji picker, or tap a reaction in Emoji Studio and press <em>📣 Use in a post</em> — that saves the look as your sticker avatar without changing your profile photo. Only your family can see your stickers, nobody else can post them as you, and every Me-sticker, Living 3D Emoji, Scenic Backdrop, and Rich Link Preview card renders identically across both the Family Home Feed and each member's Personal Profile timeline.
                  </p>
                </div>
              </div>
              <div class="col-12">
                <div class="p-3 rounded-3 bg-light border">
                  <h6 class="fw-bold text-dark"><i class="bi bi-shield-lock-fill text-success me-2"></i>Cryptographic Family Vault (AES-256 Field Encryption)</h6>
                  <p class="small text-muted mb-0">
                    Your personal family journals, oral memoirs, and sealed time capsules are encrypted at rest using <strong>AES-256-GCM field encryption</strong> with cryptographic Additional Authenticated Data (AAD) bound to your unique Family Code. Only authenticated members of your private family group can decrypt and read your family chronicles.
                  </p>
                </div>
              </div>
            </div>

            <div class="p-3 rounded-3 bg-light border">
              <p class="small text-muted mb-0">
                Read public insights on <a href="/blogs" class="fw-semibold">FamilyPlatform Blog</a>, or craft private member journals within your family enclave.
              </p>
            </div>
          </div>
        </div>

        <!-- Pillar 11: 3-Gear PartyPlatform Event Studio & Kinship Guest Sync -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-stars fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">11. 3-Gear PartyPlatform Event Studio &amp; Family Tree Guest Sync</h3>
                <span class="badge" style="background: #a31621; color: #fff;">Ecosystem Bridge</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Organise everything from quiet birthday reminders to 300-guest family reunions and weddings using our seamless 3-Gear integration with <strong>PartyPlatform Studio</strong>.
            </p>

            <div class="row g-3 mb-3">
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge text-white mb-2" style="background: #64748b;">Gear 1: Native Reminder</span>
                  <h6 class="fw-bold text-dark">Instant Calendar Dates</h6>
                  <p class="small text-muted mb-0">Create simple birthdays, memorials, and recurring dates in seconds with automated 7-day, 1-day, and same-day family notifications.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-warning text-dark mb-2">Gear 2: Interactive Hub</span>
                  <h6 class="fw-bold text-dark">RSVPs &amp; Celebration Cards</h6>
                  <p class="small text-muted mb-0">Switch on <strong>"Plan with PartyPlatform Studio"</strong> (or click <strong>"Enable RSVPs &amp; Party Studio"</strong> on any existing event) to unlock 1-tap RSVP tracking and digital group celebration cards right in your sidebar.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge text-white mb-2" style="background: #a31621;">Gear 3: Full Event Studio</span>
                  <h6 class="fw-bold text-dark">Smart Kinship Guest Sync</h6>
                  <p class="small text-muted mb-0">Click <strong>"Manage Studio ↗"</strong> for passwordless Single Sign-On into PartyPlatform with your Family Tree automatically pre-loaded into Guest Builder by kinship tier (Close Family, Family, and Extended Family).</p>
                </div>
              </div>
            </div>

            <div class="p-3 border rounded-3 bg-light">
              <h6 class="fw-bold text-dark mb-1"><i class="bi bi-calendar2-heart-fill me-1" style="color: #a31621;"></i> Family Commitments &amp; Targets</h6>
              <p class="small text-muted mb-0">Open <strong>Family Commitments</strong> from your sidebar to set fixed day/time targets (e.g. calling Dad twice a week on Wednesday and Sunday at 19:00) or flexible weekly/monthly quotas (e.g. walking with the kids three times a week or dinner with your spouse). Each high-legibility commitment card displays active day-of-week schedule chips, tabular period progress bars, tiered visibility badges (Private, Specific People, or Whole Family), exact-time in-app reminders, and attributed reflection check-ins synced directly with your Family Calendar.</p>
            </div>
          </div>
        </div>

        <!-- Pillar 12: The Fun Place & Judge Yommy Court of Family Harmony -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(123, 3, 252, 0.12); color: #7b03fc;">
                <i class="bi bi-hammer fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">12. The Fun Place &amp; Judge Yommy Court of Family Harmony</h3>
                <span class="badge text-white" style="background: #7b03fc;">Kinship Reconciliation</span>
              </div>
            </div>

            <p class="lead text-secondary">
              FamilyPlatform features <strong>The Fun Place; Judge Yommy</strong> &mdash; a dedicated domestic sanctuary for non-punitive, empathetic, firm, and reconciliatory dispute settlement across all generations.
            </p>

            <div class="row g-3 mb-3">
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge text-white mb-2" style="background: #7b03fc;">Direct Dispute Hearing</span>
                  <h6 class="fw-bold text-dark">Party A vs. Party B</h6>
                  <p class="small text-muted mb-0">File an issue directly against a family member regarding chores, boundaries, borrowed items, or communication. Party B receives an instant in-app and push notification to present their perspective.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-warning text-dark mb-2">🕊️ Peacemaker Mediation</span>
                  <h6 class="fw-bold text-dark">Third-Party Initiation</h6>
                  <p class="small text-muted mb-0">When family members experience tension or disagreement, any concerned relative (parent, sibling, or elder) can initiate a reconciliatory hearing as a neutral peacemaker to heal kinship friction.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-success text-white mb-2">Sealed Reconciliatory Decree</span>
                  <h6 class="fw-bold text-dark">Fair, Firm &amp; Restorative</h6>
                  <p class="small text-muted mb-0">Once statements and eyewitness testimonies are gathered, Judge Yommy seals a binding family decree with an objective Finding of Fact, a Reconciliatory Bridge, and a balanced Action Plan.</p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Section 13: Supervised Child Accounts & Turning 18 Milestone -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-balloon-heart-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">13. Supervised Child Accounts &amp; Turning 18 Graduation</h3>
                <span class="badge bg-teal text-white" style="background: #a31621;">Multi-Generational Safe Space</span>
              </div>
            </div>
            <p class="lead text-secondary">
              FamilyPlatform is a private, gated sanctuary. Children under 18 participate actively through parent-sponsored accounts, posting school milestones, drawings, and commenting on family stories within a secure, tamper-proof environment.
            </p>
            <div class="row g-4 mt-2">
              <div class="col-md-4">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-shield-lock-fill text-primary me-2"></i>1. Parent Provisioning</h6>
                  <p class="small text-muted mb-0">
                    Parents enable child access directly from their family tree node by setting a child username and a 4–8 digit PIN. No external email is required for minors under 13.
                  </p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-chat-heart-fill text-success me-2"></i>2. Gated Family Feed</h6>
                  <p class="small text-muted mb-0">
                    Children can post updates and photos, and comment on relatives' reels and posts. All uploaded media has GPS coordinates and EXIF metadata automatically stripped for privacy.
                  </p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 rounded-3 bg-light border h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-cake2-fill text-danger me-2"></i>3. The "Turning 18" Milestone</h6>
                  <p class="small text-muted mb-0">
                    On their 18th birthday, the platform automatically celebrates the young adult on the family feed, unseals childhood 18th Birthday Time Capsules, and transfers full sovereign data ownership.
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Step 12: Smart Family Alerts & Instant Push Notifications -->
        <div class="card border-0 shadow-sm mb-4 rounded-4 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center mb-3">
              <span class="badge rounded-pill text-white px-3 py-2 me-3" style="background: #a31621;">Step 12</span>
              <h2 class="h4 fw-bold mb-0 text-dark">Smart Family Alerts &amp; Bundled Notifications</h2>
            </div>
            <p class="lead text-secondary">
              Stay connected to family milestones, birthdays, and new memories without notification fatigue.
            </p>
            <div class="row g-3">
              <div class="col-md-3">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge text-white mb-2" style="background: #a31621;">1-Tap Activation</span>
                  <h6 class="fw-bold text-dark">Instant Lockscreen Alerts</h6>
                  <p class="small text-muted mb-0">Tap <strong>Enable Notifications</strong> on the prompt banner or inside Account Settings to receive real-time updates on your phone or desktop.</p>
                </div>
              </div>
              <div class="col-md-3">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge text-white mb-2" style="background: #b45309;">3D Milestone Surprises</span>
                  <h6 class="fw-bold text-dark">Secret Group Cards &amp; Video Reels</h6>
                  <p class="small text-muted mb-0">Upcoming birthdays and anniversaries appear on a 3D celebration stage showing each relative&rsquo;s full name, with <strong>Sign / Send a Card</strong> and <strong>Record Goodwill Video</strong> buttons hidden from the celebrant. Once one relative starts the standalone celebration on PartyPlatform, everyone else joins that shared card and video reel in one tap.</p>
                </div>
              </div>
              <div class="col-md-3">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge text-white mb-2" style="background: #0f766e;">3-Minute Smart Bundling</span>
                  <h6 class="fw-bold text-dark">Calm, Grouped Updates</h6>
                  <p class="small text-muted mb-0">When several relatives comment on the same family photo within minutes, alerts are automatically bundled into a single summary card so your phone does not buzz repeatedly.</p>
                </div>
              </div>
              <div class="col-md-3">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge text-white mb-2" style="background: #334155;">3-Day Gentle Reminder</span>
                  <h6 class="fw-bold text-dark">Flexible Opt-In</h6>
                  <p class="small text-muted mb-0">If you tap <strong>Not Now</strong>, the banner stays hidden for 3 days before gently reminding you, and hides permanently once your device is subscribed.</p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Step 13: Automatic Family Join Announcements -->
        <div class="card border-0 shadow-sm mb-4 rounded-4 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center mb-3">
              <span class="badge rounded-pill text-white px-3 py-2 me-3" style="background: #10b981;">Step 13</span>
              <h2 class="h4 fw-bold mb-0 text-dark">Collective Join Announcements &amp; Family Welcoming</h2>
            </div>
            <p class="lead text-secondary">
              Whenever a new relative joins your family circle using your shared Family Code, every family member is instantly notified.
            </p>
            <div class="row g-3">
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-success text-white mb-2">Pinned Bulletin</span>
                  <h6 class="fw-bold text-dark">Prominent Dashboard Announcement</h6>
                  <p class="small text-muted mb-0">A celebratory bulletin appears at the top of every co-member's feed, highlighting the new relative's name and welcoming them to the dynasty.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-primary text-white mb-2">Live Timeline</span>
                  <h6 class="fw-bold text-dark">Celebratory Feed Milestone</h6>
                  <p class="small text-muted mb-0">A welcome milestone is automatically posted to the shared family timeline, allowing relatives to comment, react, and extend warm blessings.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge text-white mb-2" style="background: #a31621;">Instant Delivery</span>
                  <h6 class="fw-bold text-dark">Push &amp; In-App Notifications</h6>
                  <p class="small text-muted mb-0">All family members who share the family code receive instant in-app bell notifications and lockscreen push alerts so nobody misses a reunion moment.</p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Pillar: 3D Futuristic & Translucent Text Stage Studio -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-stars fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">3D Futuristic &amp; Translucent Text Stage Studio</h3>
                <span class="badge text-white" style="background: #0f172a;">Live Composer + 1-Tap Retroactive Feed Converter</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Transform plain text updates into high-impact, 3D translucent glass stages, pulsing family alert triggers, or royal broadcast announcements — either while typing in the composer or retroactively on already-published posts with a single tap.
            </p>

            <div class="row g-3 mt-1">
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-success text-white mb-2">6 Curated 3D Stages</span>
                  <h6 class="fw-bold text-dark">Translucent &amp; Futuristic Archetypes</h6>
                  <p class="small text-muted mb-0">Choose between <strong>🌳 Dynasty Tree</strong>, <strong>🔮 3D Holo Glass</strong>, <strong>🚨 Alert Trigger</strong>, <strong>📣 Announcement</strong>, <strong>🌌 Aurora Prism</strong>, and <strong>🏛️ Royal Velvet</strong>.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-primary text-white mb-2">Retroactive 1-Tap Upgrade</span>
                  <h6 class="fw-bold text-dark">Convert Existing Posts in Place</h6>
                  <p class="small text-muted mb-0">Already posted a plain text note? Use the in-feed <strong>✨ Convert to 3D Stage</strong> bar right below your post to upgrade its visual stage instantaneously without deleting or reposting.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge text-white mb-2" style="background: #a31621;">Smart Action Triggers</span>
                  <h6 class="fw-bold text-dark">Interactive Dynasty Tree CTA</h6>
                  <p class="small text-muted mb-0">Posts inviting relatives to grow the family tree or add their branch automatically embed a glowing <strong>Add Your Branch to Family Tree</strong> button linking directly to the family tree.</p>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Pillar: ATG Sovereign Family Brand GIF Engine & Dynasty Synthesiser -->
        <div id="atg-gifs" class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163,22,33, 0.12); color: #a31621;">
                <i class="bi bi-filetype-gif fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">ATG Sovereign Family Brand GIF Engine &amp; Dynasty Synthesiser</h3>
                <span class="badge text-white" style="background: #a31621;">Sovereign Animated Visuals (ATG Pods 3 &amp; 4)</span>
              </div>
            </div>

            <p class="lead text-secondary">
              FamilyPlatform operates a sovereign animated GIF engine engineered natively by the Advanced Technology Group (ATG). Relatives express kinship, heritage, and milestone joy with high-impact 400&times;400 looping animations, free from third-party tracking, external API costs, or broken placeholder links.
            </p>

            <div class="row g-3 mt-1">
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-danger text-white mb-2">8 Curated Brand Invariants</span>
                  <h6 class="fw-bold text-dark">Heritage &amp; Kinship Visuals</h6>
                  <p class="small text-muted mb-0">From the glowing <strong>Heritage Tree Bloom</strong> and <strong>Kinship Pulse</strong> to <strong>Reunion Champagne Toasts</strong> and <strong>Warmest Family Hugs</strong>, official brand GIFs celebrate what makes our family unique.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge text-white mb-2" style="background: #c9a24b;">✨ Dynasty Synthesiser</span>
                  <h6 class="fw-bold text-dark">Dynamic Customised GIFs</h6>
                  <p class="small text-muted mb-0">Generate a custom animated GIF stamped with your exact family surname (e.g. <em>The Adeyemi Family</em>), custom motto, and choice of royal crimson, midnight, or emerald palettes in under a second.</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <span class="badge bg-success text-white mb-2">💎 First-Class Picker</span>
                  <h6 class="fw-bold text-dark">Feed, Comment &amp; Chat Ready</h6>
                  <p class="small text-muted mb-0">Select <strong>💎 Family Brand</strong> directly inside the feed post composer and comment box, copy direct share links, or download for WhatsApp and family chat groups.</p>
                </div>
              </div>
            </div>

            <div class="mt-4 pt-3 border-top d-flex align-items-center justify-content-between flex-wrap gap-2">
              <span class="text-muted small">Available inside feed composer, comments, and the dedicated studio.</span>
              <a href="/member/gif-studio" class="btn btn-outline-danger btn-sm font-semibold rounded-pill px-4 min-h-[44px] d-inline-flex align-items-center gap-2" style="min-height: 44px; white-space: nowrap; flex-shrink: 0;">
                <i class="bi bi-palette-fill"></i> Open Brand GIF Studio &rarr;
              </a>
            </div>
          </div>
        </div>

        <!-- Pillar: Kin Whispers & Artifact Messages (Option B - Sovereign Board Mandate) -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden" id="playbook-kin-whispers">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(184,32,44, 0.12); color: #b8202c;">
                <i class="bi bi-chat-heart-fill fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">FamChat &amp; Contextual Artifact Messaging</h3>
                <span class="badge" style="background:#b8202c;">Intergenerational Safeguarding</span>
              </div>
            </div>
            <p class="lead text-secondary">
              Direct, private kin messaging anchored directly to family heritage artifacts—cherished photographs, tree lineage nodes, and memory milestones—with 60-second voice dedications and mandatory parental oversight.
            </p>

            <!-- 4-Quadrant Architecture -->
            <div class="row g-4 mt-2">
              <div class="col-md-6">
                <div class="p-4 border rounded-3 bg-light h-100">
                  <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="badge bg-primary">Quadrant 1</span>
                    <h6 class="fw-bold text-dark mb-0">Artifact-Anchored Direct &amp; Multi-Kin Group Chats</h6>
                  </div>
                  <p class="small text-muted mb-2">
                    Unlike disposable, uncontextualised chat rooms that deteriorate into ghost towns, FamChat threads are initiated directly from family artifacts or formed into dedicated family groups: asking an elder about a 1968 wedding photo, coordinating a reunion, or sharing private blessings.
                  </p>
                  <ul class="small text-muted ps-3 mb-0">
                    <li>Anchors conversations to photos, memories, events, or lineage nodes.</li>
                    <li><strong>Multi-Kin Group Chats:</strong> Bring 2 to 50 verified connected kin together with custom group titles and live participant rosters.</li>
                    <li>Avoids the friction and awkwardness of blank-canvas chat screens.</li>
                  </ul>
                </div>
              </div>

              <div class="col-md-6">
                <div class="p-4 border rounded-3 bg-light h-100">
                  <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="badge bg-danger">Quadrant 2</span>
                    <h6 class="fw-bold text-dark mb-0">Asynchronous Voice Notes (&le; 60s)</h6>
                  </div>
                  <p class="small text-muted mb-2">
                    Elders and young family members often find typing on mobile keyboards tedious. FamChat provides a native, one-tap voice recorder for authentic, spoken blessings and storytelling.
                  </p>
                  <ul class="small text-muted ps-3 mb-0">
                    <li>Strict 60-second duration ceiling ensures messages remain concise and focused.</li>
                    <li>One-tap Send while recording automatically finalises, uploads, and delivers the voice note across WebM, MP4/AAC, Ogg, and WAV containers with byte-range streaming playback.</li>
                    <li>Stored securely in our private media vault, shielded from external scrapers.</li>
                  </ul>
                </div>
              </div>

              <div class="col-md-6">
                <div class="p-4 border rounded-3 bg-light h-100">
                  <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="badge bg-success">Quadrant 3</span>
                    <h6 class="fw-bold text-dark mb-0">UK Online Safety Act &amp; Minor Safeguarding</h6>
                  </div>
                  <p class="small text-muted mb-2">
                    Private direct messaging can introduce grooming and harassment risks. FamilyPlatform enforces rigorous child protection invariants across all direct kin communications.
                  </p>
                  <ul class="small text-muted ps-3 mb-0">
                    <li><strong>Parental Audit Trail:</strong> Any FamChat thread involving a minor under 18 automatically links the verified parent/guardian.</li>
                    <li><strong>Real-Time Alerts:</strong> Parents receive supervisory alerts whenever a new direct message is exchanged with their ward.</li>
                    <li><strong>IDOR &amp; BOLA Immunity:</strong> Unauthorised relatives or external intruders are hard-blocked with 403 Forbidden.</li>
                  </ul>
                </div>
              </div>

              <div class="col-md-6">
                <div class="p-4 border rounded-3 bg-light h-100">
                  <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="badge bg-warning text-dark">Quadrant 4</span>
                    <h6 class="fw-bold text-dark mb-0">Multi-Rail Sovereign Calling Suite &amp; WhatsApp Bridge</h6>
                  </div>
                  <p class="small text-muted mb-2">
                    Direct communication adapts to how your relatives communicate best. FamilyPlatform offers a comprehensive sovereign calling suite paired with tactile delivery feedback:
                  </p>
                  <ul class="small text-muted ps-3 mb-0">
                    <li><strong>In-App Video &amp; Voice Calling:</strong> Peer-to-peer WebRTC video and audio calls with cross-thread and cross-page incoming call detection, sequential signal queuing, and automatic camera-to-voice fallback if a camera is unavailable.</li>
                    <li><strong>Multi-Rail Fallbacks:</strong> Instant one-tap cellular (<code>tel:</code>) and WhatsApp Voice/Video call bridges.</li>
                    <li><strong>Read &amp; Seen Receipts:</strong> Live delivery badges ("✓ Delivered", "✓✓ Seen [time]", and "🛡️ Guardian Seen") give peace of mind.</li>
                    <li><strong>3D Spatial FamChat Presence &amp; Alerts:</strong> Spot FamChat immediately via the living 3D crimson-and-gold FamChat pill in the top navigation bar, the 3D spatial portal card on your profile page, the glowing 3D mobile bottom-bar orb, and the interactive 3D WebGL Heritage Cube inside the FamChat workspace. Incoming messages play a soft harmonic chime, display a bespoke crimson-and-gold FamChat banner when you are elsewhere in the app, use a two-pulse chat vibration pattern, and support in-app WebRTC voice and video calls with your kin.</li>
                    <li><strong>Family Emojis &amp; Disappearing Messages:</strong> 3D heritage emoji reactions (plus quick double-tap heart reactions), timed auto-disappearing messages, and one-click WhatsApp preview generation.</li>
                    <li><strong>Customisable Chat Backgrounds &amp; Prominent Last Seen:</strong> Personalise each conversation with curated high-contrast themes (such as <em>Instagram Vibe</em>, <em>Heritage Crimson</em>, <em>Midnight Velvet</em>, or <em>Sage Garden</em>) and see clear <em>Active now</em> or <em>Last seen</em> status pills across both the inbox and chat header.</li>
                    <li><strong>Quick-Action Floating Toolbar:</strong> Hover or tap any message to reveal comfortable, tactile Lucide action controls for quoted replies, starring important whispers, instant emoji and 3D heritage reactions, 15-minute edits, and granular delete options.</li>
                    <li><strong>Sender-Only Message Deletion:</strong> Delete your own text or voice messages permanently for everyone in the thread at any time (with an explicit confirmation prompt and instant audio purge).</li>
                  </ul>
                </div>
              </div>
            </div>

            <div class="mt-4 pt-3 border-top d-flex align-items-center justify-content-between flex-wrap gap-2">
              <span class="text-muted small">Experience thoughtful intergenerational communication anchored to our family heritage.</span>
              <a href="/kin-whispers" class="btn btn-outline-danger btn-sm font-semibold rounded-pill px-4 min-h-[44px] d-inline-flex align-items-center gap-2" style="min-height: 44px; white-space: nowrap; flex-shrink: 0;">
                <i class="bi bi-chat-heart-fill"></i> Open FamChat Workspace &rarr;
              </a>
            </div>
          </div>
        </div>

        <!-- Pillar 12: Warm Editorial Sanctuary Interface (Desktop, iPad & Mobile) -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden" id="playbook-editorial-ui">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(163, 22, 33, 0.12); color: #a31621;">
                <i class="bi bi-layout-wtf fs-4"></i>
              </div>
              <div>
                <h3 class="fw-bold mb-0 text-dark">12. Unified Navigation, Kinship Path &amp; Poster Studio</h3>
                <span class="badge" style="background: #a31621; color: #fff;">Editorial Design System</span>
              </div>
            </div>

            <p class="lead text-secondary">
              Every screen adapts across Desktop, iPad, and Mobile with warm cream surfaces, crimson accents, and crisp line icons so every generation can navigate effortlessly.
            </p>

            <div class="row g-3">
              <div class="col-md-6">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-compass me-1 text-danger"></i> Streamlined Navigation &amp; FamChat</h6>
                  <p class="small text-muted mb-0">
                    On mobile, a five-tab bottom bar provides instant access to <strong>Home, Tree, Create (+), Reels, and FamChat</strong>, while Search, Notifications, and your Account Menu live in the top bar. FamChat opens directly into your conversations with a three-pane desktop workspace (Inbox, Chat, and Shared Details).
                  </p>
                </div>
              </div>
              <div class="col-md-6">
                <div class="p-3 border rounded-3 bg-light h-100">
                  <h6 class="fw-bold text-dark"><i class="bi bi-diagram-3 me-1 text-danger"></i> Interactive Tree &amp; Relationship Path</h6>
                  <p class="small text-muted mb-0">
                    Selecting any relative on the Family Tree opens their quick card with one-tap actions to <strong>Add relative</strong>, <strong>FamChat</strong>, or view their <strong>Profile</strong>. Visiting a relative's profile displays a visual <em>"How you're related"</em> path alongside kin-only contact protection.
                  </p>
                </div>
              </div>
              <div class="col-md-12 mt-3">
                <div class="p-3 border rounded-3 bg-light">
                  <h6 class="fw-bold text-dark"><i class="bi bi-at me-1 text-danger"></i> Respectful Kinship Titles on @Mentions &amp; Post Tags</h6>
                  <p class="small text-muted mb-0">
                    Type <strong>@First Last</strong> in any post, comment, Family Reel, or Daily Family Spark reply and FamilyPlatform automatically displays the respectful elder title matching <em>each reader's own relationship</em> on the Family Tree — so a grandchild sees <strong>@Grandpa Babatunde Adeyemi</strong>, a son or daughter sees <strong>@Dad Babatunde Adeyemi</strong>, a niece or nephew sees <strong>@Uncle Babatunde Adeyemi</strong>, and peers or spouses see <strong>@Babatunde Adeyemi</strong>. Tap any mention chip to visit that relative's profile, or switch between <em>Respectful Kinship Titles</em> and <em>Full Names Only</em> anytime in <strong>Account Settings &rarr; Preferences</strong>.
                  </p>
                </div>
              </div>
              <div class="col-md-12 mt-3">
                <div class="p-3 border rounded-3 bg-light">
                  <h6 class="fw-bold text-dark"><i class="bi bi-send-fill me-1 text-success"></i> Family Post Sharing, Author Controls &amp; Instant Web Push Alerts</h6>
                  <p class="small text-muted mb-0">
                    Any authorised family member can share a relative's post via WhatsApp, Messages, social apps, or repost it directly to the family feed. Whenever a relative shares your post, you automatically receive an instant <strong>Web Push and in-app notification</strong> letting you know who shared it. Prefer to keep a particular memory private? Authors can toggle <em>Allow family members to share this post</em> on or off when composing a post, or lock/unlock sharing at any time from the post's <strong>&vellip;</strong> menu or Share Portal.
                  </p>
                </div>
              </div>
              <div class="col-md-12 mt-3">
                <div class="p-3 border rounded-3 bg-light">
                  <h6 class="fw-bold text-dark"><i class="bi bi-phone-fill me-1 text-danger"></i> Mobile Gallery Direct Photo Sharing (Android &amp; Apple iOS)</h6>
                  <p class="small text-muted mb-2">
                    Share memories directly from your phone's camera roll without manual file browsing:
                  </p>
                  <ul class="small text-muted mb-0 ps-3">
                    <li class="mb-1"><strong>One-Tap App Installation:</strong> When browsing on a phone or desktop without the app installed, an <em>Install FamilyPlatform</em> prompt appears across member pages and the Homepage (or via the account menu). Once installed, the prompt hides automatically and syncs your device status.</li>
                    <li class="mb-1"><strong>"We Miss You" Family Check-Ins:</strong> If you haven't signed in for 14+ days, FamilyPlatform sends a gentle 1-click magic sign-in email (with a 30-day cooldown and instant unsubscribe) so you can catch up with your relatives without remembering a password.</li>
                    <li class="mb-1"><strong>Android (Google Photos &amp; Samsung Gallery):</strong> Install FamilyPlatform to your home screen via Chrome. In your phone's photo gallery, tap <em>Share &rarr; FamilyPlatform</em> to launch the composer with your photo pre-loaded.</li>
                    <li><strong>Apple iPhone (Apple Photos):</strong> Open the composer on FamilyPlatform, tap the <em>Phone Share</em> icon to install the 1-tap iPhone Shortcut, or simply tap <em>Copy</em> on any picture in Apple Photos and tap the blue <em>Clipboard icon</em> in the composer dock to attach it instantly!</li>
                  </ul>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- 4-Quadrant Video Studio, Living Heirloom & In-Feed Interactive Showcase Guides -->
        <section class="my-5" aria-label="4-Quadrant Video Studio Guide">
            <div class="card bg-dark text-light border-secondary rounded-4 p-4 mb-4">
                <h2 class="h4 text-warning mb-2">How to Use the 4-Quadrant Family Video Studio</h2>
                <p class="small text-secondary mb-3">Organise, edit, and polish cherished family films right in your browser with zero external subscriptions.</p>
                <ul class="small mb-0">
                    <li><strong>Top-Left Asset Dock:</strong> Pick Media, Audio, Text, Stickers, Captions, Charts &amp; PiP frames, or AI Narrator Avatars.</li>
                    <li><strong>Centre 60fps Player:</strong> Drag the golden handles on any clip to move, scale, or rotate it, and switch between 16:9, 9:16, or 1:1.</li>
                    <li><strong>Right-Hand Inspector:</strong> Adjust Transform, Remove Background, Masks, Skin Retouch, Bezier Speed Curves, Colour LUTs, and Keyframe Diamonds (&lt;&gt;).</li>
                    <li><strong>Bottom Multi-Track Timeline:</strong> Split, Ripple Delete, Freeze Frame, Reverse, Mirror, Crop, and toggle Magnetic Snapping or per-track Lock/Hide/Mute.</li>
                    <li><strong>1-Click Magic Recipes:</strong> Open <em>? How to Use</em> inside the studio for instant presets like <em>Polish Talking Head</em>, <em>Animate Old Photo</em>, and <em>Party Reel</em>.</li>
                </ul>
            </div>
            <div class="card bg-dark text-light border-secondary rounded-4 p-4 mb-4" id="playbook-living-heirloom">
                <h2 class="h4 text-warning mb-2">Living Heirloom, Age Progression &amp; Ancestral Reverse Computation</h2>
                <p class="small text-secondary mb-3">Available from <strong>Creative Studio &rarr; Heirloom AI</strong> in the top navigation bar and Creative Studio Hub (<code>/family/living-heirloom</code>):</p>
                <ul class="small mb-0">
                    <li><strong>Living Motion Photo-to-Video, Group Photos &amp; 9:16 WhatsApp Stories (Feed, Gallery &amp; Studio):</strong> Tap <em>Animate</em> on any photo in the Family Post Feed, open <em>Animate (Video)</em> in the Photo Gallery, or visit Heirloom AI / 3D Avatar Studio to turn solo portraits or whole family <em>Group Photos</em> (2–5 relatives detected and animated individually with locked head coordinates and steady backgrounds) into genuine MP4 videos where loved ones and ancestors <em>Warm Smile</em>, <em>Speak Tribute</em> (with real silence-aware lip-sync and studio-normalised audio from AI voiceover or <em>Record My Voice</em> / <em>Upload Voice</em>), <em>Wave &amp; Gesture</em>, <em>Joyful Laugh</em>, offer a <em>Gentle Nod</em>, share a <em>Warm Lean-In</em>, <em>Send Love / Celebrate</em>, hold a <em>Loving Gaze</em>, or animate a <em>Vintage Portrait</em> cleanly without distorting scanned paper textures. Export straight to vertical <em>9:16 WhatsApp Story</em> format (iOS/Android-safe H.264 Main L3.1 with blurred ambient backdrop and bottom-safe captions), enjoy ~2-second frame reuse on voice re-takes, and layer optional Music Moods (<em>Warm Piano</em>, <em>Joyful Celebration</em>, or <em>Nostalgic Acoustic</em> with smooth 0.8s fade-in/out and automatic voice ducking).</li>
                    <li><strong>Restore Old Photo (Heritage Archival Repair &amp; Natural Colourisation):</strong> Open <em>Restore Old Photo</em> directly inside <strong>Create Post</strong> (<em>Share a Moment &rarr; Restore Photo</em> or the magic wand tool), inside <strong>3D Avatar Studio</strong> (the built-in <em>Restore Old Photo</em> tab), or in <strong>Heritage &amp; Portrait Studio</strong> (<code>/family/living-heirloom?mode=restore</code>) to repair vintage or damaged family prints. Enable <em>Auto-Frame &amp; De-Glare</em> to trim table or picture-frame borders and soften flash glare on phone snapshots of physical photos, remove scratches, creases and water stains while keeping authentic facial likeness intact, and toggle between <em>Restore Natural Colour</em> (default ON for lifelike skin tones and fabrics) or <em>Keep Classic B&amp;W</em> (true neutral archival monochrome). Drag the interactive <em>Before / After</em> slider from 0% to 100% to inspect the restoration, attach it directly as a post photo or Avatar portrait, tap <em>Save Restored Photo to Gallery</em> to keep it permanently, or tap <em>Now Make It Move</em> to send the high-resolution restored portrait straight into Living Motion (automatically choosing <em>Group Photo Alive</em> for 2+ faces or <em>Vintage Portrait</em> for solo portraits) with zero re-uploading.</li>
                    <li><strong>Memory Reel (2–5 Photos):</strong> Switch to <em>Memory Reel (2–5 Photos)</em> in Heritage &amp; Portrait Studio (<code>/family/living-heirloom?mode=memory_reel</code>) to choose and reorder 2 to 5 photos from your Family Gallery or device, add an optional AI or normalised own-voice tribute plus a Music Mood (or zero-voiceover music reel), and stitch them asynchronously with live step-by-step progress into a cohesive 12–20s H.264 MP4 reel.</li>
                    <li><strong>Future Age Progression (+10 / +20 / +30 / +40 Years):</strong> Forecast how you or a relative will look decades from now while preserving facial bone structure and identity.</li>
                    <li><strong>Ancestral Reverse Computation &amp; Calibration:</strong> Run <em>Tree Calibration</em> to test prediction closeness against your photographed relatives, then synthesise a calibrated portrait of any unphotographed grandparent, great-grandparent, or great-great-grandparent in your Family Tree.</li>
                </ul>
            </div>
            <div class="card bg-dark text-light border-secondary rounded-4 p-4" id="playbook-feed-interactive-showcase">
                <h2 class="h4 text-warning mb-2">Playable In-Feed Games &amp; Live App Functionality Spotlights</h2>
                <p class="small text-secondary mb-3">Organised across your Family Feed (<code>/profilePage</code>) so relatives can create, watch, browse registries, and play without vertical clutter:</p>
                <ul class="small mb-0">
                    <li><strong>Family Reels Under Share a Moment:</strong> The horizontal <em>Family Reels &amp; Stories Tray</em> sits directly beneath the <em>Share a Moment</em> composer so video memories follow your post creation bar naturally.</li>
                    <li><strong>Daily Family Arcade Horizontal Game Slider (All 12 Games):</strong> Slide horizontally through all 12 Family Arcade games (<em>KinZip</em>, <em>KinGrid</em>, <em>KinWord</em>, <em>KinPulse</em>, <em>Wordie</em>, <em>Cheeseboard</em>, <em>Family Chess</em>, <em>Ayò Olópon</em>, <em>Minesweeper</em>, <em>KinMaths</em>, <em>KinGeo</em>, and <em>KinVault Royale</em>) or tap the quick-switch game pills and <em>Try Live Move</em> inside the Daily Family Arcade banner.</li>
                    <li><strong>Right-Column Pinned Registry Horizontal Slider:</strong> Active <em>Pinned Family Gift Wishlists</em> live in the right sidebar inside a horizontal sliding frame so you can swipe through wishlists and gift items at any time.</li>
                    <li><strong>6 Live Interactive App Function Sandboxes:</strong> Test-drive <em>Respectful Kinship @Mentions</em> across reader perspectives, inspect <em>7-Generation Dynasty Tree</em> bonds, verify the <em>Secret Milestone Group Card</em> celebrant shield, switch <em>Living Heirloom AI</em> modes, vote in <em>Family RoundTable</em> polls, and queue <em>Director Mode</em> story beats live.</li>
                </ul>
            </div>
        </section>

        <!-- Back to Family Tree CTA -->
        <div class="text-center mt-5">
          <a href="/organogram" class="btn btn-lg fw-bold px-5 py-3 text-white shadow-sm" style="background: linear-gradient(135deg, #a31621 0%, #7a0e16 100%); border-radius: 50px;">
            <i class="bi bi-diagram-3-fill me-2"></i>Explore Your Family Tree
          </a>
        </div>

      </div>
    </div>
  </main>
@endsection

@section('extra_schema')
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "HowTo",
      "name": "How to Build a Private Family Tree and Chronicle Oral Memories",
      "description": "Step-by-step instructions for creating a secure, 7-generation living family tree and preserving sensory audio memories across generations.",
      "totalTime": "PT10M",
      "step": [
        {
          "@type": "HowToStep",
          "name": "Create Your Private Family Network",
          "text": "Register your family sanctuary and generate a unique Family Code to share with trusted relatives.",
          "url": "https://myfamilyplatform.com/how-to-use#family-code"
        },
        {
          "@type": "HowToStep",
          "name": "Build the 7-Generation Family Tree",
          "text": "Navigate up to 7 generations of ancestors (-1 to -7) and descendants (+1 to +7) on an ego-centric canvas with automatic collateral matching.",
          "url": "https://myfamilyplatform.com/how-to-use#tree"
        },
        {
          "@type": "HowToStep",
          "name": "Record Living Voice Capsules",
          "text": "Use guided sensory prompts to record grandparent stories, childhood memories, and family recipes directly into the private memory vault.",
          "url": "https://myfamilyplatform.com/how-to-use#memories"
        },
        {
          "@type": "HowToStep",
          "name": "Coordinate Milestones & Reunions",
          "text": "Manage RSVPs, dietary needs, and shared family photo albums within an ad-free family feed.",
          "url": "https://myfamilyplatform.com/how-to-use#events"
        }
      ]
    },
    {
      "@type": "FAQPage",
      "mainEntity": [
        {
          "@type": "Question",
          "name": "What is the 7-Generation Dynasty Tree in FamilyPlatform?",
          "acceptedAnswer": {
            "@type": "Answer",
            "text": "The 7-Generation Dynasty Tree is an interactive, ego-centric family tree that displays 7 generations upwards (parents to 5th great-grandparents) and 7 generations downwards (children to 5th great-grandchildren) with automatic kinship calculation and collateral branch mapping."
          }
        },
        {
          "@type": "Question",
          "name": "How does FamilyPlatform protect oral history and voice recordings?",
          "acceptedAnswer": {
            "@type": "Answer",
            "text": "Voice recordings and oral heirlooms are saved in an encrypted private vault. They are never indexed by external search bots, commercial data brokers, or AI training scrapers."
          }
        },
        {
          "@type": "Question",
          "name": "How do Supervised Child Accounts work on FamilyPlatform?",
          "acceptedAnswer": {
            "@type": "Answer",
            "text": "Parents provision child accounts using a username and 4–8 digit PIN with no external email required for minors under 13. When the child turns 18, full sovereign data ownership is automatically transitioned to them."
          }
        },
        {
          "@type": "Question",
          "name": "How do relatives join our family tree without seeing other families?",
          "acceptedAnswer": {
            "@type": "Answer",
            "text": "Each family operates in a cryptographically isolated tenant. Relatives join using your unique Family Code or invite token, granting them access exclusively to your family tree and private feed."
          }
        },
        {
          "@type": "Question",
          "name": "What happens when someone joins our family with our Family Code?",
          "acceptedAnswer": {
            "@type": "Answer",
            "text": "An automatic celebration announcement is broadcast to all existing members with that Family Code. A pinned bulletin appears on every member dashboard, a welcome milestone is published to the shared feed, and in-app notifications and push alerts are delivered to all co-members."
          }
        }
      ]
    }
  ]
}
</script>
@endsection
