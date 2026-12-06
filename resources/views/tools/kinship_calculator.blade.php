@extends('layouts.landing_layout')

@section('title', '7-Generation Kinship & Relationship Degree Calculator | FamilyPlatform')
@section('og_image', rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'https://myfamilyplatform.com'), '/') . '/public/images/og-kinship-calculator.jpg?v=1')
@section('meta_description', 'Calculate exact genealogical relationships, degrees of kinship, and consanguinity percentage across your family tree. Free visual kinship calculator by FamilyPlatform.')
@section('og_title', '7-Generation Kinship & Relationship Degree Calculator | FamilyPlatform')
@section('og_description', 'Calculate exact genealogical relationships, degrees of kinship, and consanguinity percentage across your family tree. Free visual kinship calculator by FamilyPlatform.')
@section('data-page-id', 'kinship-calculator-tool')

@section('content')
  <!-- Header Banner -->
  <header style="background: linear-gradient(135deg, #7a0e16 0%, #a31621 100%); padding: 50px 0; color: #ffffff; text-align: center;">
    <div class="container">
      <div class="badge rounded-pill px-3 py-2 mb-3 fw-bold text-uppercase" style="background: rgba(255,255,255,0.18); color: #fff; font-size: 0.8rem; letter-spacing: 0.05em;">
        🌳 Free Genealogical Intelligence Tool
      </div>
      <h1 class="display-5 fw-bold mb-2 text-white" style="color: #ffffff !important;">7-Generation Kinship &amp; Consanguinity Calculator</h1>
      <p class="fs-5 mb-0 max-w-700 mx-auto" style="color: rgba(255, 255, 255, 0.92) !important; line-height: 1.6;">
        Wondering what a "second cousin once removed" actually means? Calculate exact relationship degrees and shared ancestry paths instantly.
      </p>
    </div>
  </header>

  <main class="container py-5">
    <div class="row justify-content-center">
      <div class="col-lg-10">

        <!-- GEO Answer Capsule -->
        <section class="card border border-light-subtle shadow-sm rounded-4 mb-4 bg-white overflow-hidden" aria-labelledby="kinship-faq">
          <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-center gap-2 mb-2 text-uppercase tracking-wider fw-bold text-danger small">
              <i class="bi bi-patch-check-fill"></i> Verified Genealogy Standard
            </div>
            <h2 id="kinship-faq" class="fw-bold fs-4 text-dark mb-3">What does "second cousin once removed" mean in a family tree?</h2>
            <p class="lead text-dark mb-3" style="line-height: 1.7; font-size: 1.05rem;">
              Second cousins share great-grandparents. A second cousin once removed is the child of your second cousin or the second cousin of your parent. With one shared ancestral couple and no other shared ancestors, the expected shared DNA is 3.125% for second cousins and 1.5625% for second cousins once removed. Actual shared DNA varies.
            </p>
            <div class="row g-2 pt-2">
              <div class="col-sm-4">
                <div class="p-2 px-3 rounded-3 bg-light border small text-dark">
                  <strong class="text-dark">First cousins:</strong> Share grandparents (12.5% expected DNA)
                </div>
              </div>
              <div class="col-sm-4">
                <div class="p-2 px-3 rounded-3 bg-light border small text-dark">
                  <strong class="text-dark">Second cousins:</strong> Share great-grandparents (3.125% expected DNA)
                </div>
              </div>
              <div class="col-sm-4">
                <div class="p-2 px-3 rounded-3 bg-light border small text-dark">
                  <strong class="text-dark">Once removed:</strong> One generation apart
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- Interactive Kinship Calculator Card -->
        <div class="card border-0 shadow-sm rounded-4 mb-5 overflow-hidden bg-white">
          <div class="card-body p-4 p-md-5">
            <h2 class="fw-bold text-dark mb-4 d-flex align-items-center gap-2">
              <i class="bi bi-diagram-3 text-danger"></i> Calculate Your Relationship
            </h2>

            <div class="row g-4 mb-4">
              <!-- Common Ancestor -->
              <div class="col-md-4">
                <label for="ancestorSelect" class="form-label fw-semibold text-dark">Closest Common Ancestor</label>
                <select id="ancestorSelect" class="form-select form-select-lg border-slate-300" style="min-height: 48px;">
                  <option value="parent">Parent (Mother / Father)</option>
                  <option value="grandparent" selected>Grandparent (Grandmother / Grandfather)</option>
                  <option value="great_grandparent">Great-Grandparent</option>
                  <option value="2nd_great_grandparent">2nd Great-Grandparent</option>
                  <option value="3rd_great_grandparent">3rd Great-Grandparent</option>
                  <option value="4th_great_grandparent">4th Great-Grandparent</option>
                </select>
              </div>

              <!-- Generation of Person 1 -->
              <div class="col-md-4">
                <label for="person1Gen" class="form-label fw-semibold text-dark">Your Generational Distance</label>
                <select id="person1Gen" class="form-select form-select-lg border-slate-300" style="min-height: 48px;">
                  <option value="1">Child (1st generation down)</option>
                  <option value="2" selected>Grandchild (2nd generation down)</option>
                  <option value="3">Great-Grandchild (3rd generation down)</option>
                  <option value="4">2nd Great-Grandchild (4th generation)</option>
                  <option value="5">3rd Great-Grandchild (5th generation)</option>
                  <option value="6">4th Great-Grandchild (6th generation)</option>
                </select>
              </div>

              <!-- Generation of Person 2 -->
              <div class="col-md-4">
                <label for="person2Gen" class="form-label fw-semibold text-dark">Relative's Generational Distance</label>
                <select id="person2Gen" class="form-select form-select-lg border-slate-300" style="min-height: 48px;">
                  <option value="1">Child (1st generation down)</option>
                  <option value="2">Grandchild (2nd generation down)</option>
                  <option value="3" selected>Great-Grandchild (3rd generation down)</option>
                  <option value="4">2nd Great-Grandchild (4th generation)</option>
                  <option value="5">3rd Great-Grandchild (5th generation)</option>
                  <option value="6">4th Great-Grandchild (6th generation)</option>
                </select>
              </div>
            </div>

            <!-- Calculation Result Surface -->
            <div id="resultBox" class="p-4 p-md-5 rounded-4 border bg-light text-center">
              <div aria-live="polite" aria-atomic="true">
              <div class="badge bg-danger text-white px-3 py-1 mb-2 text-uppercase fw-bold" style="font-size: 0.75rem;">
                Relationship Output
              </div>
              <h3 id="relationshipTitle" class="display-6 fw-bold text-dark mb-2">First Cousin Once Removed</h3>
              <p id="relationshipExplanation" class="fs-5 text-secondary mb-3 max-w-600 mx-auto">
                You and this relative share common grandparents. You are a grandchild, and they are a great-grandchild (one generation apart).
              </p>
              
              <div class="d-flex justify-content-center gap-4 flex-wrap mt-4 pt-3 border-top">
                <div>
                  <div class="text-muted small text-uppercase fw-semibold">Civil Law Degree</div>
                  <div id="civilDegree" class="fs-4 fw-bold text-dark">5th Degree</div>
                </div>
                <div>
                  <div class="text-muted small text-uppercase fw-semibold">Canon Law Degree</div>
                  <div id="canonDegree" class="fs-4 fw-bold text-dark">3rd Degree</div>
                </div>
                <div>
                  <div class="text-muted small text-uppercase fw-semibold">Expected Shared DNA</div>
                  <div id="dnaShare" class="fs-4 fw-bold text-danger">~6.25%</div>
                </div>
              </div>
              </div>

              <!-- Share Calculation Bar -->
              <div class="mt-4 pt-4 border-top">
                <div class="d-flex flex-wrap justify-content-center align-items-center gap-2">
                  <button type="button" id="shareWhatsAppBtn" class="btn btn-success btn-lg px-4 py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2 shadow-sm" style="min-height: 44px; white-space: nowrap; flex-shrink: 0; background-color: #25D366; border-color: #25D366; color: #ffffff;" aria-label="Share calculation via WhatsApp">
                    <i class="bi bi-whatsapp"></i> Share on WhatsApp
                  </button>
                  <button type="button" id="shareNativeBtn" class="btn btn-danger btn-lg px-4 py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2 shadow-sm" style="min-height: 44px; white-space: nowrap; flex-shrink: 0;" aria-label="Share calculation to device">
                    <i class="bi bi-share-fill"></i> Share Calculation
                  </button>
                  <button type="button" id="copyResultBtn" class="btn btn-outline-secondary btn-lg px-4 py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2" style="min-height: 44px; white-space: nowrap; flex-shrink: 0;" aria-label="Copy calculation result and link">
                    <i class="bi bi-clipboard"></i> <span id="copyResultBtnText">Copy Link &amp; Result</span>
                  </button>
                </div>
                <div class="text-muted small mt-2">Share this exact genealogical calculation with family members.</div>
              </div>
            </div>

          </div>
        </div>

        <!-- High-Conversion Platform Bridge CTA -->
        <section class="card border-0 shadow rounded-4 text-white p-4 p-md-5 mb-5" style="background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);">
          <div class="row align-items-center">
            <div class="col-lg-8 mb-4 mb-lg-0">
              <div class="badge bg-danger text-white px-3 py-1 mb-2 text-uppercase fw-bold" style="font-size: 0.75rem;">
                🌳 7-Generation Dynasty Engine
              </div>
              <h3 class="fw-bold mb-2 text-white" style="color: #ffffff !important;">Build Your Complete Dynasty Tree on FamilyPlatform</h3>
              <p class="mb-0" style="color: rgba(255, 255, 255, 0.9) !important; line-height: 1.6;">
                Don't calculate relationships by hand. FamilyPlatform automatically calculates ego-centric kinship titles for every single relative in your living 7-generation family tree with zero node overlaps.
              </p>
            </div>
            <div class="col-lg-4 text-lg-end">
              @if(\class_exists('\Src\functionality\SignIn') && \Src\functionality\SignIn::isLoggedIn('users'))
                <a href="/organogram/{{ $_SESSION['id'] ?? '' }}?mode=canvas" class="btn btn-light btn-lg px-4 py-3 fw-bold shadow-sm" style="color: #a31621; border-radius: 12px; min-height: 44px; white-space: nowrap;">
                  Open Your Dynasty Tree <i class="bi bi-arrow-right ms-1"></i>
                </a>
              @else
                <a href="/register" class="btn btn-light btn-lg px-4 py-3 fw-bold shadow-sm" style="color: #a31621; border-radius: 12px; min-height: 44px; white-space: nowrap;">
                  Explore Dynasty Tree <i class="bi bi-arrow-right ms-1"></i>
                </a>
              @endif
            </div>
          </div>
        </section>

      </div>
    </div>
  </main>

  <!-- Interactive Kinship Logic Script -->
  <script nonce="{{ csp_nonce($nonce ?? null) }}">
    (function() {
      const TABLE = {
        // [g1, g2] relative to common ancestor
        "1,1": { title: "Siblings (Brother / Sister)", civil: 2, canon: 1, expl: "You share the exact same parents (1st generation down)." },
        "1,2": { title: "Aunt / Uncle or Niece / Nephew", civil: 3, canon: 2, expl: "One is a child of the common ancestor, and the other is a grandchild (1 generation apart)." },
        "1,3": { title: "Great-Aunt / Great-Uncle or Grandniece / Grandnephew", civil: 4, canon: 3, expl: "Two generations separation from the common ancestor." },
        "1,4": { title: "Great-Great-Aunt / Uncle", civil: 5, canon: 4, expl: "Three generations separation from the common ancestor." },
        "1,5": { title: "3rd Great-Aunt / Uncle", civil: 6, canon: 5, expl: "Four generations separation from the common ancestor." },
        
        "2,1": { title: "Aunt / Uncle or Niece / Nephew", civil: 3, canon: 2, expl: "One is a child of the common ancestor, and the other is a grandchild." },
        "2,2": { title: "First Cousins", civil: 4, canon: 2, expl: "You both share the same grandparents (2nd generation down from common ancestor)." },
        "2,3": { title: "First Cousin Once Removed", civil: 5, canon: 3, expl: "One is a grandchild and the other is a great-grandchild of the common grandparents." },
        "2,4": { title: "First Cousin Twice Removed", civil: 6, canon: 4, expl: "Two generations separation between first cousins." },
        "2,5": { title: "First Cousin Thrice Removed", civil: 7, canon: 5, expl: "Three generations separation between first cousins." },

        "3,1": { title: "Great-Aunt / Great-Uncle", civil: 4, canon: 3, expl: "Two generations separation from the common ancestor." },
        "3,2": { title: "First Cousin Once Removed", civil: 5, canon: 3, expl: "One is a grandchild and the other is a great-grandchild." },
        "3,3": { title: "Second Cousins", civil: 6, canon: 3, expl: "You both share the same great-grandparents (3rd generation down)." },
        "3,4": { title: "Second Cousin Once Removed", civil: 7, canon: 4, expl: "One is a great-grandchild and the other is a 2nd great-grandchild." },
        "3,5": { title: "Second Cousin Twice Removed", civil: 8, canon: 5, expl: "Two generations separation between second cousins." },

        "4,1": { title: "Great-Great-Aunt / Uncle", civil: 5, canon: 4, expl: "Three generations separation from the common ancestor." },
        "4,2": { title: "First Cousin Twice Removed", civil: 6, canon: 4, expl: "Two generations separation between first cousins." },
        "4,3": { title: "Second Cousin Once Removed", civil: 7, canon: 4, expl: "One is a great-grandchild and the other is a 2nd great-grandchild." },
        "4,4": { title: "Third Cousins", civil: 8, canon: 4, expl: "You both share the same 2nd great-grandparents (4th generation down)." },
        "4,5": { title: "Third Cousin Once Removed", civil: 9, canon: 5, expl: "One is a 2nd great-grandchild and the other is a 3rd great-grandchild." },

        "5,1": { title: "3rd Great-Aunt / Uncle", civil: 6, canon: 5, expl: "Four generations separation from common ancestor." },
        "5,2": { title: "First Cousin Thrice Removed", civil: 7, canon: 5, expl: "Three generations separation between first cousins." },
        "5,3": { title: "Second Cousin Twice Removed", civil: 8, canon: 5, expl: "Two generations separation between second cousins." },
        "5,4": { title: "Third Cousin Once Removed", civil: 9, canon: 5, expl: "One is a 2nd great-grandchild and the other is a 3rd great-grandchild." },
        "5,5": { title: "Fourth Cousins", civil: 10, canon: 5, expl: "You both share the same 3rd great-grandparents (5th generation down)." }
      };

      const ancestors = document.getElementById('ancestorSelect');
      const firstDistance = document.getElementById('person1Gen');
      const secondDistance = document.getElementById('person2Gen');
      const degreeOrdinals = new Intl.PluralRules('en-GB', { type: 'ordinal' });
      const degreeSuffixes = { one: 'st', two: 'nd', few: 'rd', other: 'th' };
      let currentCalculationData = null;

      function ordinal(value) {
        return `${value}${degreeSuffixes[degreeOrdinals.select(value)]}`;
      }

      function getSharePayload() {
        const title = currentCalculationData ? currentCalculationData.title : 'Genealogical Kinship';
        const dna = currentCalculationData ? currentCalculationData.dna : '';
        const expl = currentCalculationData ? currentCalculationData.expl : '';
        const shareUrl = new URL(window.location.pathname, window.location.origin);
        shareUrl.search = new URLSearchParams({ ancestor: ancestors.value, p1: firstDistance.value, p2: secondDistance.value });
        const text = `Did you know we are ${title} (${dna} expected shared DNA)? ${expl}`;
        return { title: `${title} | Kinship Calculator`, text, url: shareUrl.href };
      }

      function updateCalculation() {
        const g1 = Number(firstDistance.value);
        const g2 = Number(secondDistance.value);
        const closestDistance = Math.min(g1, g2);
        const removal = Math.abs(g1 - g2);
        ancestors.selectedIndex = closestDistance - 1;
        const ancestor = ancestors.value;
        const key = `${g1},${g2}`;

        const data = TABLE[key] || {
          title: [
            '4th Great-Aunt / Uncle or 4th Great-Niece / Nephew',
            'First Cousin Four Times Removed',
            'Second Cousin Thrice Removed',
            'Third Cousin Twice Removed',
            'Fourth Cousin Once Removed',
            'Fifth Cousins'
          ][closestDistance - 1],
          civil: g1 + g2,
          canon: Math.max(g1, g2),
          expl: removal === 0
            ? `You each descend ${g1} generations from the common ancestors.`
            : `Your generational distances from the common ancestors are ${g1} and ${g2}.`
        };
        const expectedDna = new Intl.NumberFormat('en-GB', { maximumFractionDigits: 5 });
        const dna = `~${expectedDna.format(200 / 2 ** (g1 + g2))}%`;
        currentCalculationData = { ...data, dna };

        document.getElementById('relationshipTitle').innerText = data.title;
        document.getElementById('relationshipExplanation').innerText = data.expl;
        document.getElementById('civilDegree').innerText = `${ordinal(data.civil)} Degree`;
        document.getElementById('canonDegree').innerText = `${ordinal(data.canon)} Degree`;
        document.getElementById('dnaShare').innerText = dna;

        // Persist state in URL without full page reload
        try {
          const url = new URL(window.location.href);
          url.searchParams.set('ancestor', ancestor);
          url.searchParams.set('p1', g1);
          url.searchParams.set('p2', g2);
          window.history.replaceState({ ancestor, p1: g1, p2: g2 }, '', url.toString());
        } catch (e) {
          // Graceful fallback for environments with restricted history
        }
      }

      const params = new URLSearchParams(window.location.search);
      const storedAncestor = Array.from(ancestors.options).findIndex(option => option.value === params.get('ancestor'));
      [[firstDistance, 'p1'], [secondDistance, 'p2']].forEach(([select, key]) => {
        const distance = params.get(key);
        if (Array.from(select.options).some(option => option.value === distance)) {
          select.value = distance;
        } else if (storedAncestor >= 0) {
          select.selectedIndex = storedAncestor;
        }
      });

      firstDistance.addEventListener('change', updateCalculation);
      secondDistance.addEventListener('change', updateCalculation);
      ancestors.addEventListener('change', function() {
        firstDistance.selectedIndex = ancestors.selectedIndex;
        secondDistance.selectedIndex = ancestors.selectedIndex;
        updateCalculation();
      });

      // 1-Click WhatsApp Share
      document.getElementById('shareWhatsAppBtn').addEventListener('click', function() {
        const payload = getSharePayload();
        const waUrl = `https://api.whatsapp.com/send?text=${encodeURIComponent(`${payload.text}\n\n${payload.url}`)}`;
        window.open(waUrl, '_blank');
      });

      // Native Device Share
      document.getElementById('shareNativeBtn').addEventListener('click', async function() {
        const payload = getSharePayload();
        if (navigator.share) {
          try {
            await navigator.share(payload);
            return;
          } catch (err) {
            if (err && err.name === 'AbortError') return;
          }
        }
        // Fallback to clipboard
        copyCalculationToClipboard(this);
      });

      // Copy Result & Link
      function copyCalculationToClipboard(triggerBtn) {
        const payload = getSharePayload();
        const text = `${payload.text}\n\n${payload.url}`;
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(() => {
            showCopiedFeedback(triggerBtn || document.getElementById('copyResultBtn'));
          }).catch(() => {
            promptFallback(text);
          });
        } else {
          promptFallback(text);
        }
      }

      document.getElementById('copyResultBtn').addEventListener('click', function() {
        copyCalculationToClipboard(this);
      });

      function showCopiedFeedback(btn) {
        if (!btn) return;
        const textSpan = btn.querySelector('#copyResultBtnText') || btn;
        const originalText = textSpan.innerHTML;
        textSpan.innerHTML = '<i class="bi bi-check2 text-success"></i> Copied!';
        setTimeout(() => {
          textSpan.innerHTML = originalText;
        }, 2200);
      }

      function promptFallback(text) {
        window.prompt('Copy kinship calculation and link:', text);
      }

      updateCalculation();
    })();
  </script>
@endsection

@section('extra_schema')
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "WebApplication",
      "name": "7-Generation Kinship & Consanguinity Calculator",
      "applicationCategory": "EducationalApplication",
      "operatingSystem": "All",
      "url": "https://myfamilyplatform.com/kinship-calculator",
      "description": "Calculate exact genealogical relationship titles, civil/canon law degrees of kinship, and shared DNA percentages.",
      "offers": {
        "@type": "Offer",
        "price": "0",
        "priceCurrency": "GBP"
      }
    }
  ]
}
</script>
@endsection
