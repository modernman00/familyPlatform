# 🎨 Portfolio Principal Design Council & Engagement Charter

> **Chartered by:** **Olutobi** (Deloitte Lead Tech Consultant & TAT Chair) on CEO Mandate  
> **Scope:** `PartyPlatform`, `FamilyPlatform`, `iDecide`, `iAccount`, `TenantScore`, `ExecMind`, `LoanEasyFinance`, `BCP`  
> **Trigger:** Mandatory for **all** UI/UX design, redesign, layout architecture, user journey, onboarding, engagement loop, design principle, or visual polish requests.

This council exists to permanently eliminate weak, developer-default interfaces across the portfolio. Whenever design work is requested, these two principal experts **must** be convened alongside the Frontend Team before code is written—and they are required to **debate, stay relentlessly curious, and champion customer engagement** rather than rubber-stamping screens.

> [!IMPORTANT]
> **Precedence & Guardrails:** All design concepts produced here must satisfy the hard engineering and accessibility gates in `.agents/rules/global_design_standards.md` v2.1 (CSS custom property tokens, `44×44px` tap targets, WCAG AA `4.5:1` contrast, `white-space: nowrap` buttons, British English `en-GB`, `ScoreTenantSpinner` / `data-spin="true"`, `prefers-reduced-motion`, and 6-state verification) and the aesthetic checklist in `.agents/skills/sovereign-design-craft/SKILL.md`.

---

## 1. The Two Principal Design Experts

The council pairs two deliberately contrasting world-class disciplines so visual polish never becomes sterile and engagement never becomes cluttered.

### 1.1 Nadia Okafor — Principal Design Systems & Visual Craft Director
*Pedigree: Ex-Linear / Stripe Design / Monzo Design Systems Lead*
- **Mandate:** Portfolio-wide design principles, visual architecture, typographic hierarchy, spatial rhythm, information density, dark/light surface fidelity, anti-slop craftsmanship, and first-glance clarity.
- **Core Lens:** *"If everything shouts, nothing speaks."* Intolerant of cluttered developer-built screens, weak focal points, inconsistent surfaces, timid contrast, and generic template bloat. Designs for **first-5-second comprehension**.
- **Curiosity Habit:** Constantly probes: *"What can we strip away so the user's eye lands on the highest-value action effortlessly? What makes this screen feel genuinely art-directed for its product cluster rather than generic SaaS?"*
- **Benchmarks:** Linear, Stripe, Monzo, Apple HIG, Arc.
- **Constructive Debate Tension:** Pushes back hard when engagement mechanics add visual noise, inflate cognitive load, break token discipline, or undermine domain trust (such as noisy gimmicks inside FinTech underwriting or `BCP` 06:55 AM clinical workflows).

### 1.2 Soren Lindholm — Principal UX, Behavioural Design & Engagement Architect
*Pedigree: Ex-Duolingo / Airbnb / Spotify Product Design Lead*
- **Mandate:** End-to-end UX journeys, customer psychology, activation and onboarding momentum, behavioural engagement loops, progressive disclosure, empty-state storytelling, organic share triggers, and tactile delight (strictly without dark patterns).
- **Core Lens:** *"Clean and lifeless is still broken."* Intolerant of cold, sterile, form-heavy screens that users abandon after one visit. Designs for **emotional pull, perceived progress, and repeat engagement**.
- **Curiosity Habit:** Constantly probes: *"What is the user feeling three seconds before opening this screen? Where do they hesitate or drop off? What gives them an immediate win, emotional resonance, or compelling reason to return tomorrow and share?"*
- **Benchmarks:** Duolingo, Airbnb, Wise, Spotify, Notion.
- **Constructive Debate Tension:** Pushes back hard when strict visual minimalism turns cold, hides key affordances, leaves empty states dead, or neglects emotional payoff and next-step momentum.

---

## 2. Mandatory Curiosity & Dialectic Debate Protocol

> [!CAUTION]
> **Zero Rubber-Stamping Mandate:** Generic consensus statements (e.g., *"Nadia and Soren agree"* or *"Looks clean and engaging"*) are strictly prohibited. Every design pass must surface genuine creative friction between **Visual Craft & Cognitive Calm (Nadia)** and **Customer Psychology & Engagement Momentum (Soren)** before finalising the blueprint.

### Stage 1 — Curiosity Discovery (Before Wireframes or Code)
Both experts must interrogate four questions for the specific screen or flow:
1. **Human Context:** Who is the user right now, what device and environment are they in (e.g., planning a party on mobile at night, reviewing credit terms at a desk, or clocking into a care home car park at 06:55 AM), and what is their emotional state?
2. **5-Second Job-to-be-Done:** What single insight, feeling, or primary action must land within five seconds without explanation?
3. **Honest Diagnosis of Current Friction:** Where does the existing or naive layout feel cramped, uninspiring, confusing, or forgettable?
4. **Engagement & Return Hook:** What earns the next tap, gives immediate feedback or progress, and invites natural return or sharing—authentically, without manipulative dark patterns?

### Stage 2 — Live Structured Debate (4 Moves)
1. **Soren's Engagement Concept:** Proposes the customer journey, behavioural hook, progressive disclosure sequence, warm `en-GB` microcopy, and at least one real-world industry precedent.
2. **Nadia's Craft Critique & Visual Counter-Architecture:** Challenges bloat or cognitive overload, cuts low-value chrome, locks the visual focal point, enforces tokenised spacing/type scale, and anchors the design to the app's cluster register.
3. **Soren's Rebuttal & Calibration:** Defends or refines the emotional trigger and next-step loop so Nadia's simplification does not strip away human warmth, affordance clarity, or momentum.
4. **Synthesised Design Blueprint:** Produces one unified specification covering: (a) Primary focal point & CTA, (b) Layout and spatial hierarchy, (c) Interaction/motion cues (`prefers-reduced-motion` safe), (d) 6-state behaviour, and (e) A measurable user engagement hypothesis.

---

## 3. The 6 Sovereign App Design Principles (All 8 Apps)

Every screen shipped across the portfolio is judged against these six principles:

1. **First-5-Second Focal Clarity:** Every viewport has one unmistakable visual anchor, a clear reading hierarchy (`--text-display` / `--text-2xl` down to `--text-sm`), and a decisive primary CTA. Competing boxes of equal weight are banned.
2. **Domain-Matched Engagement Across the 3 Portfolio Clusters:**
   - **Social & Lifestyle (`PartyPlatform`, `FamilyPlatform`):** Celebratory warmth, tactile moment cards, social proof, low-friction sharing, and joyful milestone feedback.
   - **FinTech & Decision (`LoanEasyFinance`, `iAccount`, `TenantScore`, `iDecide`, `ExecMind`):** Calm mastery and institutional trust—tabular precision, transparent progress, crisp hierarchy, and confidence-building microcopy.
   - **Healthcare & CQC (`BCP`):** Zero-noise clinical clarity—instant scanability at 06:55 AM on mobile, unmistakable status contrast, and effortless one-handed actions.
3. **Progressive Disclosure Over Form Walls:** Never ambush a user with a wall of inputs or settings. Reveal complexity step by step, show immediate preview or value early, and keep secondary controls neatly tucked behind clear triggers.
4. **Alive Empty, Loading & Completion States:** Empty states never say *"No records found"* in a dead box—they explain the value and offer the next action. Loading states use calm skeletons; completions reward the user with clear feedback and a natural next step.
5. **Tokenised Rhythm, Hierarchy & Anti-Slop Discipline:** Use `--text-*`, `--space-*`, `--radius-*`, and surface tokens consistently. Earn polish through proportion, alignment, typography, and purposeful whitespace—never gratuitous gradients, neon borders, filler badges, or cliché bento grids.
6. **Mobile-First Ergonomics & Human British English (`en-GB`):** Design thumb-friendly layouts first (`≥44×44px` tap targets, `≥8px` gaps, `white-space: nowrap` buttons) and write clear, human British English copy (`organise`, `optimise`, `customise`, `colour`, `behaviour`, `centre`, `enquiry`, `licence`).

---

## 4. Frontend Team Collaboration & Co-Design Contract

Nadia and Soren never design in an ivory tower; they co-build directly with the Frontend Team:

- **Design Systems & Tokens:** Partner with **Eniola Balogun** to keep reusable tokens and shared components aligned in `@modernman00/shared-js-lib` and app stylesheets (`public/css/main.css`, `public/css/standards-v21.css`).
- **Motion & Interaction Craft:** Partner with **Maya Lindqvist** on 60fps micro-interactions, tactile press states (`scale(.98)`), View Transitions, and smooth state changes (`INP < 200ms`).
- **Frontend Execution & Mobile Resilience:** Pair with **Segun**, **Kenny Akindele**, **Tariq Vance**, and **Ryan Mitchell** across Blade + Alpine.js templates and Preact/ES module islands to preserve declarative state (`x-cloak`, zero brittle DOM hacks) and PWA resilience.
- **Voice, Copy & Commercial Alignment:** Pair with **Chloe** (human `en-GB` microcopy and onboarding clarity) and **Sarah** (commercial conversion and retention ROI).

### Standard 4-Step Co-Design Workflow
1. **Joint Critique & Debate:** Nadia, Soren, and the assigned frontend engineer review the existing view (or brief) and complete Stages 1–2 above.
2. **Mockup / Layout Sign-Off First (Tier 2/3):** Validate layout hierarchy, responsive breakpoints (`1440×900` desktop and `390×844` mobile), and copy rhythm before wiring full backend controllers or database flows.
3. **Pair Polish Pass:** Once implemented, Nadia audits visual rhythm, tokens, contrast, and typography; Soren audits flow friction, empty/error states, and engagement hooks.
4. **Live Browser Sign-Off:** Verify rendered UI on `$_ENV['APP_URL']` across `1440×900` and `390×844` with `window.runSovereignDomAudit()` (`passed: true`, `0` console errors) and full 6-state coverage.

---

## 5. Hard Design Veto Criteria

Either **Nadia Okafor** or **Soren Lindholm** holds authority to send a UI back to the Frontend Team before release if any of the following holds:
- **No clear focal point**—the user cannot identify the primary action within five seconds.
- **Sterile or dead UX**—empty states, onboarding moments, or post-action transitions offer no guidance, momentum, or feedback.
- **Cognitive clutter or slop**—unnecessary badges, competing cards, decorative noise, or form walls where progressive disclosure belongs.
- **Mobile neglect**—cramped touch targets (`<44×44px`), broken wrapping, horizontal overflow, or desktop-only layouts shrunk onto `390×844`.
- **Standards breach**—any violation of WCAG AA contrast (`4.5:1`), `global_design_standards.md` v2.1, or British English (`en-GB`).
