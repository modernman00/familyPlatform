<footer class="public-footer">
  <div class="container">
    <div class="row">
      <div class="col-lg-3 mb-4 mb-lg-0">
        <a class="navbar-brand d-flex align-items-center mb-3" href="/">
          <img src="{{ getenv('APP_LOGO') }}" alt="Logo" style="height: 30px;" width="30" height="30" class="me-2">
          <span class="fs-5" style="font-weight: 800; letter-spacing: -0.02em;"><span style="color: #2a0a0d;">Family</span><span style="color: var(--brand-primary);">Platform</span></span>
        </a>
        <p class="text-muted pe-lg-4">The ultimate social media site for families to connect, strengthen bonds, and share memories safely.</p>
      </div>
      <div class="col-lg-2 col-md-3 mb-4 mb-md-0">
        <h2 class="footer-heading">Platform</h2>
        <a href="/why-familyplatform" class="footer-link fw-semibold" style="color: var(--brand-primary, #a31621);"><i aria-hidden="true" class="bi bi-shield-check me-1"></i>Why Us vs WhatsApp</a>
        <a href="/playbook" class="footer-link fw-semibold" style="color: var(--brand-primary, #a31621);"><i aria-hidden="true" class="bi bi-book me-1"></i>Interactive Playbook</a>
        <a href="/#pricing" class="footer-link"><i aria-hidden="true" class="bi bi-tag me-1"></i>Pricing (Free)</a>
        <a href="/blogs" class="footer-link"><i aria-hidden="true" class="bi bi-newspaper me-1 text-primary"></i>Blog &amp; Stories</a>
        <a href="/register" class="footer-link">Register</a>
        <a href="/login" class="footer-link">Log In</a>
        <a href="/aboutus" class="footer-link">About Us</a>
      </div>
      <div class="col-lg-3 col-md-3 mb-4 mb-md-0">
        <h2 class="footer-heading">Free Discovery Tools</h2>
        <a href="/kinship-calculator" class="footer-link"><i aria-hidden="true" class="bi bi-diagram-3 me-1" style="color: var(--brand-primary, #a31621);"></i>Kinship Calculator</a>
        <a href="/memory-prompts" class="footer-link"><i aria-hidden="true" class="bi bi-mic me-1" style="color: var(--brand-primary, #a31621);"></i>Oral History Studio</a>
        <a href="/prompts" class="footer-link"><i aria-hidden="true" class="bi bi-journal-text me-1" style="color: var(--brand-primary, #a31621);"></i>Family Archive Guides</a>
      </div>
      <div class="col-lg-2 col-md-3 mb-4 mb-md-0">
        <h2 class="footer-heading">Legal</h2>
        <a href="/privacy" class="footer-link">Privacy Policy</a>
        <a href="/terms" class="footer-link">Terms of Use</a>
      </div>
      <div class="col-lg-2 col-md-3">
        <h2 class="footer-heading">Support</h2>
        <a href="/contact" class="footer-link">Contact Us</a>
        <a href="/help" class="footer-link">Help Centre</a>
        <a href="mailto:general@myfamilyplatform.com" class="footer-link">general@myfamilyplatform.com</a>
      </div>
    </div>
    <div class="footer-bottom">
      @php
        $legalEntity = getenv('LEGAL_ENTITY_NAME') ?: 'FamilyPlatform';
        $companyNumber = getenv('LEGAL_COMPANY_NUMBER') ?: '';
        $registeredAddress = getenv('LEGAL_REGISTERED_ADDRESS') ?: (getenv('businessAddress') ?: 'London, United Kingdom');
      @endphp
      <p class="mb-1">&copy; 2023-{{ date('Y') }} {{ $legalEntity }}@if($companyNumber) (Company No. {{ $companyNumber }})@endif. All rights reserved.</p>
      <p class="small text-muted mb-0">{{ $registeredAddress }} &bull; Support: <a href="mailto:general@myfamilyplatform.com" class="text-decoration-none">general@myfamilyplatform.com</a></p>
    </div>
  </div>
</footer>
