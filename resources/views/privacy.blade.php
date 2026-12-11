@extends('layouts.landing_layout')

@section('title', 'Privacy Policy')
@section('data-page-id', 'privacy')

@section('content')
  <!-- Header Banner -->
  <header class="doc-center-header">
    <div class="container">
      <h1>Privacy Policy</h1>
      <p class="fs-5 text-white-50">Last updated: 9 December 2026</p>
    </div>
  </header>

  <!-- Content Container -->
  <main class="container">
    <div class="doc-center-content">
      @php
        $legalEntity = getenv('LEGAL_ENTITY_NAME') ?: 'FamilyPlatform';
        $companyNumber = getenv('LEGAL_COMPANY_NUMBER') ?: '';
        $registeredAddress = getenv('LEGAL_REGISTERED_ADDRESS') ?: 'London, United Kingdom';
      @endphp

      <p class="lead fw-bold text-dark">This Privacy Policy explains how {{ $legalEntity }} ("FamilyPlatform", "we", "us", or "our") collects, uses, stores, and protects your personal information in accordance with the UK General Data Protection Regulation (UK GDPR) and the Data Protection Act 2018.</p>

      <h2>1. Data Controller &amp; Contact</h2>
      <p>
        <strong>Operator:</strong> {{ $legalEntity }}@if($companyNumber) (Company No. {{ $companyNumber }})@endif<br>
        <strong>Location:</strong> {{ $registeredAddress }}<br>
        <strong>Data Protection &amp; Privacy Contact:</strong> <a href="mailto:data@myfamilyplatform.com">data@myfamilyplatform.com</a><br>
        <strong>General Support:</strong> <a href="mailto:general@myfamilyplatform.com">general@myfamilyplatform.com</a>
      </p>

      <hr class="my-5">

      <h2>2. Information We Collect</h2>
      <p>We only collect personal information necessary to provide your private family network:</p>
      <ul>
        <li><strong>Account &amp; Profile Details:</strong> Your name, email address, mobile number, date of birth (to enforce our 13+ independent registration rule), and family circle membership.</li>
        <li><strong>Family Tree &amp; Shared Content:</strong> Kinship relationships, posts, photos, videos, voice notes, events, and comments you choose to share within your approved family circle.</li>
        <li><strong>Technical &amp; Security Logs:</strong> IP address, browser type, session cookies, and sign-in verification logs used solely to protect your account against unauthorised access.</li>
        <li><strong>Support Correspondence:</strong> Records of enquiries you send to our support or privacy team.</li>
      </ul>

      <h2>3. How We Use Your Data &amp; Lawful Bases</h2>
      <ul>
        <li><strong>Providing the Service (Contract):</strong> Creating and maintaining your account, private family feed, family tree, and event invitations.</li>
        <li><strong>Security &amp; Fraud Prevention (Legitimate Interests / Legal Obligation):</strong> Email verification codes, rate limiting, and preventing abuse or unauthorised access.</li>
        <li><strong>Notifications (Consent / Contract):</strong> Sending essential security alerts and family activity notifications you have opted into. You can manage notification preferences anytime in Account Settings.</li>
      </ul>

      <h2>4. Zero Ad-Tracking &amp; No Third-Party Marketing</h2>
      <p>Your family&rsquo;s photos, stories, and personal details belong strictly to you. We do <strong>not</strong> sell your personal data, we do <strong>not</strong> display third-party advertisements, and we do <strong>not</strong> share your personal information with third parties for marketing purposes.</p>
      <p>We only disclose data where strictly necessary to trusted infrastructure sub-processors (such as encrypted hosting and transactional email delivery) bound by data processing agreements, or where required by UK law.</p>

      <h2>5. Profile Visibility &amp; Directory Controls</h2>
      <p>Your family tree, posts, photos, and messages are restricted to your approved family circles. You control whether other verified members can discover your profile in Explore Network using <strong>Profile Visibility</strong> (<em>Public</em>, <em>Family Only</em>, or <em>Private</em>) and the <strong>Show My Profile</strong> toggle in <strong>Account Settings &rarr; Privacy &amp; Security</strong>. Even when your profile is discoverable, your personal email address and phone number are never displayed to other members in the directory.</p>

      <h2>6. Cookies &amp; Session Storage</h2>
      <p>We use strictly necessary cookies and local storage to keep you signed in securely, protect forms against Cross-Site Request Forgery (CSRF), and remember your language or display preferences. We do not use third-party advertising or cross-site tracking cookies.</p>

      <h2>7. International Data Transfers</h2>
      <p>Where data is processed or stored outside the United Kingdom or the European Economic Area (EEA), we ensure appropriate safeguards are in place as required by the UK GDPR, including UK adequacy regulations or the UK International Data Transfer Addendum (IDTA) / Standard Contractual Clauses.</p>

      <h2>8. Data Retention</h2>
      <p>We retain your personal data only for as long as your account remains active or as required by law. If you request account deletion in Account Settings, your account enters a 30-day grace period before permanent erasure.</p>

      <h2>9. Your UK GDPR Rights</h2>
      <p>Under UK data protection law, you have the right to:</p>
      <ul>
        <li><strong>Access</strong> a copy of the personal data we hold about you (including via our in-app Data Export tool).</li>
        <li><strong>Rectification</strong> of inaccurate or incomplete personal information.</li>
        <li><strong>Erasure</strong> (&ldquo;right to be forgotten&rdquo;) of your account and personal data.</li>
        <li><strong>Restrict or Object</strong> to certain processing of your personal data.</li>
        <li><strong>Data Portability</strong> in a structured, machine-readable format.</li>
        <li><strong>Lodge a Complaint</strong> with the UK Information Commissioner&rsquo;s Office (ICO) at <a href="https://ico.org.uk" target="_blank" rel="noopener noreferrer">ico.org.uk</a> if you have concerns about how we handle your data.</li>
      </ul>
      <p>To exercise any of these rights, email <a href="mailto:data@myfamilyplatform.com">data@myfamilyplatform.com</a>.</p>

      <h2>10. Changes to This Policy</h2>
      <p>If we make material changes to this Privacy Policy, we will update the &ldquo;Last updated&rdquo; date at the top of this page and notify registered members by email or in-app notice before the changes take effect.</p>

    </div>
  </main>
@endsection
