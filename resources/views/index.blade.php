@extends('layouts.landing_layout')

@section('title', 'FamilyPlatform | Private Family Social Network & Living Heritage Tree')
@section('meta_description', 'The private, secure social platform built exclusively for families. Preserve precious memories, build interactive family trees, and stay connected with relatives.')
@section('data-page-id', 'home')
@section('legacy_icons', 'off')

@section('preload_lcp')
  <link rel="preload" as="image" href="/public/media/family-hero-mobile.jpg" type="image/jpeg" fetchpriority="high">
@endsection

@section('content')
  <style>
    .hero-section.family-video-hero {
      position: relative;
      overflow: hidden;
      background-color: #12080c;
      color: #ffffff;
      padding: 6rem 0 4.5rem;
      min-height: 82vh;
      display: flex;
      align-items: center;
    }
    .family-video-hero .hero-bg-layer {
      position: absolute;
      inset: 0;
      z-index: 1;
      overflow: hidden;
      background-color: #12080c;
    }
    .family-video-hero .hero-bg-video {
      display: none;
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
      object-position: center;
      opacity: 0.64;
      filter: saturate(1.15) brightness(0.92) contrast(1.05);
    }
    .family-video-hero .hero-bg-mobile-img {
      display: block;
      width: 100%;
      height: 100%;
      object-fit: cover;
      object-position: center;
      opacity: 0.56;
      filter: saturate(1.12) brightness(0.9) contrast(1.04);
    }
    @media (min-width: 768px) {
      .family-video-hero .hero-bg-video {
        display: block;
      }
    }
    @media (prefers-reduced-motion: reduce) {
      .family-video-hero .hero-bg-video {
        display: none !important;
      }
      .family-video-hero .hero-bg-mobile-img {
        display: block !important;
      }
      .family-video-hero .hero-video-toggle-btn {
        display: none !important;
      }
    }
    .family-video-hero .hero-bg-scrim {
      position: absolute;
      inset: 0;
      z-index: 2;
      background: radial-gradient(circle at 35% 30%, rgba(18, 8, 12, 0.35) 0%, rgba(18, 8, 12, 0.62) 60%, rgba(18, 8, 12, 0.88) 100%),
                  linear-gradient(180deg, rgba(18, 8, 12, 0.42) 0%, rgba(18, 8, 12, 0.68) 65%, rgba(18, 8, 12, 0.92) 100%);
      pointer-events: none;
    }
    .family-video-hero .hero-foreground {
      position: relative;
      z-index: 5;
    }
    .family-video-hero .hero-privacy-pill {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      background: rgba(255, 247, 237, 0.14);
      color: #fde68a;
      border: 1px solid rgba(253, 230, 138, 0.38);
      font-size: 0.8rem;
      letter-spacing: 0.05em;
      backdrop-filter: blur(8px);
      -webkit-backdrop-filter: blur(8px);
    }
    .family-video-hero .hero-title {
      color: #ffffff !important;
      text-shadow: 0 2px 20px rgba(0, 0, 0, 0.82);
    }
    .family-video-hero .hero-title span {
      color: #fde68a !important;
      text-shadow: 0 2px 18px rgba(0, 0, 0, 0.78);
    }
    .family-video-hero .hero-subtitle {
      color: #f1f5f9 !important;
      text-shadow: 0 1px 14px rgba(0, 0, 0, 0.82);
    }
    .family-video-hero .btn-hero-login {
      background-color: rgba(255, 255, 255, 0.14);
      color: #ffffff !important;
      border: 1.5px solid rgba(255, 255, 255, 0.48);
      border-radius: 12px;
      padding: 0.5rem 1.25rem;
      font-weight: 600;
      min-height: 48px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      white-space: nowrap;
      flex-shrink: 0;
      backdrop-filter: blur(8px);
      -webkit-backdrop-filter: blur(8px);
      transition: all 0.18s ease;
    }
    .family-video-hero .btn-hero-login:hover {
      background-color: rgba(255, 255, 255, 0.24);
      border-color: #ffffff;
      color: #ffffff !important;
      transform: translateY(-1px);
    }
    .family-video-hero .hero-trust-row {
      color: #f1f5f9 !important;
      text-shadow: 0 1px 8px rgba(0, 0, 0, 0.75);
    }
    .family-video-hero .hero-video-toggle-btn {
      position: absolute;
      top: 1.25rem;
      right: 1.5rem;
      left: auto !important;
      width: auto !important;
      max-width: fit-content !important;
      z-index: 15;
      min-height: 44px;
      min-width: 44px;
      padding: 0.45rem 1rem;
      border-radius: 9999px;
      background: rgba(18, 8, 12, 0.78);
      border: 1px solid rgba(255, 255, 255, 0.26);
      color: #f8fafc;
      font-size: 0.78rem;
      font-weight: 600;
      display: none;
      align-items: center;
      justify-content: center;
      gap: 0.45rem;
      white-space: nowrap;
      flex-shrink: 0;
      backdrop-filter: blur(10px);
      -webkit-backdrop-filter: blur(10px);
      cursor: pointer;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.45);
      transition: transform 0.15s ease, background-color 0.2s ease, border-color 0.2s ease;
    }
    @media (min-width: 768px) {
      .family-video-hero .hero-video-toggle-btn {
        display: inline-flex;
      }
    }
    .family-video-hero .hero-video-toggle-btn:hover {
      background: rgba(34, 14, 20, 0.92);
      border-color: rgba(253, 230, 138, 0.6);
    }
    .family-video-hero .hero-video-toggle-btn:active {
      transform: scale(0.98);
    }
    .family-video-hero .hero-video-toggle-btn:focus-visible {
      outline: 2px solid #fde68a;
      outline-offset: 2px;
    }
  </style>

  <!-- Hero Section -->
  <section class="hero-section family-video-hero" data-surface="dark" x-data="{
    videoPlaying: false,
    videoStarted: false,
    videoFailed: false,
    async toggleHeroVideo() {
      const video = this.$refs.familyHeroVideo;
      if (!video.paused) {
        video.pause();
        return;
      }
      this.videoFailed = false;
      if (!video.getAttribute('src')) video.src = '/public/media/family-hero.mp4';
      try {
        await video.play();
        this.videoStarted = true;
      } catch (error) {
        this.videoFailed = error.name !== 'AbortError';
        if (this.videoFailed) video.removeAttribute('src');
      }
    }
  }">
    <div class="hero-bg-layer" aria-hidden="true">
      <img class="hero-bg-mobile-img" src="/public/media/family-hero-mobile.jpg" alt="" loading="eager" decoding="async">
      <video x-ref="familyHeroVideo" id="familyHeroVideo" class="hero-bg-video" x-cloak x-show="videoStarted"
             @play="videoPlaying = true" @pause="videoPlaying = false" muted loop playsinline preload="none"></video>
      <div class="hero-bg-scrim"></div>
    </div>

    <button type="button"
            class="hero-video-toggle-btn"
            id="familyHeroVideoToggleBtn"
            x-cloak
            @click="toggleHeroVideo()"
            aria-controls="familyHeroVideo">
      <span x-text="videoPlaying ? 'Pause ambient video' : 'Play ambient video'">Play ambient video</span>
    </button>
    <span class="visually-hidden" role="status" x-text="videoFailed ? 'The ambient video could not play. You can try again.' : ''"></span>

    <div class="container hero-foreground">
      <div class="row align-items-center">
        <div class="col-lg-8 col-xl-7">
          <div class="badge rounded-pill px-3 py-2 mb-3 fw-bold text-uppercase tracking-wider hero-privacy-pill">
            🛡️ Private Family Network
          </div>
          <h1 class="hero-title">Private Family Social Network &amp; <br><span>Living Heritage Tree.</span></h1>
          <p class="hero-subtitle">Connect generations, preserve precious memories, and celebrate life milestones in a secure, private haven designed exclusively for your family.</p>
          <div class="d-flex gap-3 flex-column flex-sm-row">
@if(\class_exists('\Src\functionality\SignIn') && \Src\functionality\SignIn::isLoggedIn('users'))
            <a href="/profilePage" class="btn btn-brand btn-lg shadow-sm" style="min-height: 48px;">Go to Family Dashboard</a>
@else
            <a href="/register" class="btn btn-brand btn-lg shadow-sm" style="min-height: 48px;">Create Family Network</a>
            <a href="/login" class="btn btn-hero-login btn-lg">Log In</a>
@endif
          </div>
          <div class="d-flex align-items-center gap-4 mt-4 pt-2 small hero-trust-row flex-wrap">
            <div class="d-flex align-items-center gap-1">
              <i class="bi bi-shield-check text-success"></i> Private Family Spaces
            </div>
            <div class="d-flex align-items-center gap-1">
              <i class="bi bi-heart-pulse-fill text-warning"></i> Milestone Memories
            </div>
            <div class="d-flex align-items-center gap-1">
              <i class="bi bi-diagram-3-fill text-info"></i> Living Family Tree
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Features Section -->
  <section class="features-section">
    <div class="container">
      <div class="row text-center mb-5">
        <div class="col-12">
          <h2 class="fw-bold fs-1" style="color: #0f172a;">Everything your family needs</h2>
          <p class="fs-5 mt-2" style="color: #475569;">Built from the ground up to keep your family connected, no matter the distance.</p>
        </div>
      </div>
      
      <div class="row g-4">
        <div class="col-md-4">
          <div class="feature-card">
            <div class="feature-icon">
              <!-- SVG icon for Network -->
              <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
            </div>
            <h3 class="feature-title">Private Family Trees</h3>
            <p class="text-muted">Visualise your family history with dynamic family trees. See exactly how everyone is connected across generations.</p>
          </div>
        </div>
        <div class="col-md-4">
          <div class="feature-card">
            <div class="feature-icon">
              <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
            </div>
            <h3 class="feature-title">Secure Photo Sharing</h3>
            <p class="text-muted">Upload and share your most precious memories in a space where only your approved family members can see them.</p>
          </div>
        </div>
        <div class="col-md-4">
          <div class="feature-card">
            <div class="feature-icon">
              <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
            </div>
            <h3 class="feature-title">Family Privacy</h3>
            <p class="text-muted">Choose what you share with relatives. Read our <a href="/privacy">Privacy Policy</a> to learn how we handle your information.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Free Interactive Tools Section ("Engineering as Marketing") -->
  <section class="py-5 bg-slate-50" data-surface="light" style="background-color: #f8fafc; border-top: 1px solid #e2e8f0;">
    <div class="container py-4">
      <div class="text-center max-w-700 mx-auto mb-5">
        <div class="badge rounded-pill px-3 py-2 mb-2 fw-bold text-uppercase" style="background: rgba(163,22,33,0.1); color: var(--brand-primary, #a31621); font-size: 0.8rem; letter-spacing: 0.05em;">
          🛠️ Free Generational Discovery Tools
        </div>
        <h2 class="display-6 fw-bold mb-3 text-dark" style="color: #0f172a;">Interactive Heritage Utilities</h2>
        <p class="text-secondary fs-5 mb-0" style="color: #475569; line-height: 1.6;">
          Explore our free, instant genealogical intelligence engines. No registration or app download required.
        </p>
      </div>

      <div class="row g-4">
        <!-- Tool 1: Kinship Calculator -->
        <div class="col-md-4">
          <div class="card h-100 border border-slate-200 rounded-4 shadow-sm hover:shadow-md transition-all bg-white" style="border-radius: 1.25rem;">
            <div class="card-body p-4 d-flex flex-column justify-content-between">
              <div>
                <div class="w-12 h-12 rounded-3 bg-danger bg-opacity-10 text-danger d-inline-flex align-items-center justify-content-center mb-3" style="width: 48px; height: 48px; font-size: 1.5rem;">
                  🌳
                </div>
                <h3 class="h5 fw-bold text-dark mb-2">Kinship &amp; Consanguinity Calculator</h3>
                <p class="text-secondary small mb-4" style="line-height: 1.6;">
                  Instantly compute exact relationships: discover what "second cousin once removed" actually means with shared ancestor paths and genetic overlap percentages.
                </p>
              </div>
              <div>
                <a href="/kinship-calculator" class="btn btn-outline-danger w-100 rounded-pill py-2.5 fw-semibold d-inline-flex align-items-center justify-content-center gap-2" style="min-height: 44px;">
                  <span>Calculate Relationship</span>
                  <span aria-hidden="true">→</span>
                </a>
              </div>
            </div>
          </div>
        </div>

        <!-- Tool 2: Oral History Prompt Studio -->
        <div class="col-md-4">
          <div class="card h-100 border border-slate-200 rounded-4 shadow-sm hover:shadow-md transition-all bg-white" style="border-radius: 1.25rem;">
            <div class="card-body p-4 d-flex flex-column justify-content-between">
              <div>
                <div class="w-12 h-12 rounded-3 bg-warning bg-opacity-10 text-warning d-inline-flex align-items-center justify-content-center mb-3" style="width: 48px; height: 48px; font-size: 1.5rem;">
                  🎙️
                </div>
                <h3 class="h5 fw-bold text-dark mb-2">Oral History Prompt Studio</h3>
                <p class="text-secondary small mb-4" style="line-height: 1.6;">
                  Curated sensory interview questions designed to gently unlock memories from grandparents, veterans, and elders before family lore is lost forever.
                </p>
              </div>
              <div>
                <a href="/memory-prompts" class="btn btn-outline-danger w-100 rounded-pill py-2.5 fw-semibold d-inline-flex align-items-center justify-content-center gap-2" style="min-height: 44px;">
                  <span>Generate Prompts</span>
                  <span aria-hidden="true">→</span>
                </a>
              </div>
            </div>
          </div>
        </div>

        <!-- Tool 3: Generational Archive Guides -->
        <div class="col-md-4">
          <div class="card h-100 border border-slate-200 rounded-4 shadow-sm hover:shadow-md transition-all bg-white" style="border-radius: 1.25rem;">
            <div class="card-body p-4 d-flex flex-column justify-content-between">
              <div>
                <div class="w-12 h-12 rounded-3 bg-primary bg-opacity-10 text-primary d-inline-flex align-items-center justify-content-center mb-3" style="width: 48px; height: 48px; font-size: 1.5rem;">
                  📖
                </div>
                <h3 class="h5 fw-bold text-dark mb-2">Family Archive Guides</h3>
                <p class="text-secondary small mb-4" style="line-height: 1.6;">
                  Thematic blueprints for preserving handwritten family recipes, chronicling military duty memories, and mapping ancestral migration journeys.
                </p>
              </div>
              <div>
                <a href="/prompts" class="btn btn-outline-danger w-100 rounded-pill py-2.5 fw-semibold d-inline-flex align-items-center justify-content-center gap-2" style="min-height: 44px;">
                  <span>Explore Guides Hub</span>
                  <span aria-hidden="true">→</span>
                </a>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- From Our Blog Section -->
  <section class="blog-preview-section py-5" style="background-color: #ffffff; border-top: 1px solid #f1f5f9;">
    <div class="container py-4">
      <div class="d-flex justify-content-between align-items-end mb-4 flex-wrap gap-3">
        <div>
          <div class="badge rounded-pill px-3 py-2 mb-2 fw-bold text-uppercase tracking-wider" style="background: rgba(163,22,33, 0.12); color: #8a1019; font-size: 0.8rem; letter-spacing: 0.05em;">
            📰 Family Stories &amp; Heritage
          </div>
          <h2 class="fw-bold fs-1 mb-1" style="color: #0f172a;">From Our Blog</h2>
          <p class="mb-0" style="color: #475569;">Insights on keeping generations connected, preserving memories, and private family bonding.</p>
        </div>
        <div>
          <a href="/blogs" class="btn btn-outline-primary rounded-pill px-4 py-2 fw-semibold" style="color: var(--brand-secondary, #7a0e16); border-color: rgba(122,14,22,0.3);">
            Explore All Articles <span aria-hidden="true">→</span>
          </a>
        </div>
      </div>

      <div class="row g-4">
        @if(!empty($latestBlogs) && count($latestBlogs) > 0)
          @foreach($latestBlogs as $blog)
            @php
              $postSlug = $blog['slug'] ?? $blog['id'];
              $postUrl = '/blog/' . htmlspecialchars((string)$postSlug, ENT_QUOTES, 'UTF-8');
              $homeAppBase = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''), '/');
              $coverImage = \App\model\BlogData::resolveCoverImageUrl($blog, $homeAppBase);
              $rawExcerpt = !empty($blog['summary']) ? $blog['summary'] : strip_tags($blog['content'] ?? '');
              $excerpt = function_exists('mb_substr') ? mb_substr(trim($rawExcerpt), 0, 110) : substr(trim($rawExcerpt), 0, 110);
            @endphp
            <div class="col-12 col-md-4">
              <div class="card h-100 border-0 shadow-sm rounded-4 overflow-hidden" style="transition: transform 0.2s ease, box-shadow 0.2s ease; border: 1px solid rgba(0,0,0,0.06);">
                <a href="{{ $postUrl }}">
                  <img src="{{ $coverImage }}" class="card-img-top" loading="lazy" decoding="async" alt="{{ htmlspecialchars((string)$blog['title'], ENT_QUOTES, 'UTF-8') }}" style="height: 200px; object-fit: cover;">
                </a>
                <div class="card-body p-4 d-flex flex-column">
                  <span class="badge mb-2 align-self-start" style="background: rgba(163,22,33,0.12); color: #8a1019; font-size: 0.75rem;">
                    {{ !empty($blog['created_at']) ? date('M j, Y', strtotime((string)$blog['created_at'])) : 'Heritage' }}
                  </span>
                  <h3 class="card-title fw-bold fs-5 mb-2">
                    <a href="{{ $postUrl }}" class="text-dark text-decoration-none hover-primary">
                      {{ htmlspecialchars((string)$blog['title'], ENT_QUOTES, 'UTF-8') }}
                    </a>
                  </h3>
                  <p class="card-text text-muted small flex-grow-1">
                    {{ $excerpt }}{{ strlen($rawExcerpt) > 110 ? '...' : '' }}
                  </p>
                  <a href="{{ $postUrl }}" class="fw-semibold small text-decoration-none mt-2" style="color: var(--brand-primary, #a31621);">
                    Read Article <span aria-hidden="true">→</span>
                  </a>
                </div>
              </div>
            </div>
          @endforeach
        @else
          <div class="col-12 col-md-4">
            <div class="card h-100 border-0 shadow-sm rounded-4 overflow-hidden" style="border: 1px solid rgba(0,0,0,0.06);">
              <a href="/blogs">
                <img src="https://images.unsplash.com/photo-1511895426328-dc8714191300?auto=format&fit=crop&w=800&q=80" class="card-img-top" loading="lazy" decoding="async" alt="Preserving Memories" style="height: 200px; object-fit: cover;">
              </a>
              <div class="card-body p-4 d-flex flex-column">
                <span class="badge mb-2 align-self-start" style="background: rgba(163,22,33,0.12); color: #8a1019; font-size: 0.75rem;">Heritage</span>
                <h3 class="card-title fw-bold fs-5 mb-2">
                  <a href="/blogs" class="text-dark text-decoration-none">Preserving Oral Traditions Across Generations</a>
                </h3>
                <p class="card-text text-muted small flex-grow-1">How private audio journals help children record and remember their grandparents' voices.</p>
                <a href="/blogs" class="fw-semibold small text-decoration-none mt-2" style="color: var(--brand-primary, #a31621);">
                  Explore Blog <span aria-hidden="true">→</span>
                </a>
              </div>
            </div>
          </div>
          <div class="col-12 col-md-4">
            <div class="card h-100 border-0 shadow-sm rounded-4 overflow-hidden" style="border: 1px solid rgba(0,0,0,0.06);">
              <a href="/blogs">
                <img src="https://images.unsplash.com/photo-1542037104857-ffbb0b9155fb?auto=format&fit=crop&w=800&q=80" class="card-img-top" loading="lazy" decoding="async" alt="Digital Privacy" style="height: 200px; object-fit: cover;">
              </a>
              <div class="card-body p-4 d-flex flex-column">
                <span class="badge mb-2 align-self-start" style="background: rgba(163,22,33,0.12); color: #8a1019; font-size: 0.75rem;">Privacy</span>
                <h3 class="card-title fw-bold fs-5 mb-2">
                  <a href="/blogs" class="text-dark text-decoration-none">Why Your Family Photos Need an Encrypted Haven</a>
                </h3>
                <p class="card-text text-muted small flex-grow-1">Moving away from algorithm-driven social feeds to an intimate, private family sanctuary.</p>
                <a href="/blogs" class="fw-semibold small text-decoration-none mt-2" style="color: var(--brand-primary, #a31621);">
                  Explore Blog <span aria-hidden="true">→</span>
                </a>
              </div>
            </div>
          </div>
          <div class="col-12 col-md-4">
            <div class="card h-100 border-0 shadow-sm rounded-4 overflow-hidden" style="border: 1px solid rgba(0,0,0,0.06);">
              <a href="/blogs">
                <img src="https://images.unsplash.com/photo-1509198397868-475647b2a1e5?auto=format&fit=crop&w=800&q=80" class="card-img-top" loading="lazy" decoding="async" alt="Milestones" style="height: 200px; object-fit: cover;">
              </a>
              <div class="card-body p-4 d-flex flex-column">
                <span class="badge mb-2 align-self-start" style="background: rgba(163,22,33,0.12); color: #8a1019; font-size: 0.75rem;">Milestones</span>
                <h3 class="card-title fw-bold fs-5 mb-2">
                  <a href="/blogs" class="text-dark text-decoration-none">Chronicles &amp; Announcements for Extended Kin</a>
                </h3>
                <p class="card-text text-muted small flex-grow-1">Keep uncles, aunts, cousins, and distant relatives in the loop on birthdays and weddings.</p>
                <a href="/blogs" class="fw-semibold small text-decoration-none mt-2" style="color: var(--brand-primary, #a31621);">
                  Explore Blog <span aria-hidden="true">→</span>
                </a>
              </div>
            </div>
          </div>
        @endif
      </div>
    </div>
  </section>

  <!-- Pricing Section -->
  <section id="pricing" class="py-5 bg-white" style="border-top: 1px solid #e2e8f0;">
    <div class="container py-4" style="max-width: 860px;">
      <div class="text-center mb-4">
        <div class="badge rounded-pill px-3 py-2 mb-2 fw-bold text-uppercase tracking-wider" style="background: rgba(163, 22, 33, 0.1); color: #a31621; font-size: 0.8rem;">
          Simple, Transparent Pricing
        </div>
        <h2 class="fw-bold fs-1" style="color: #0f172a;">Completely Free for Families</h2>
        <p class="fs-5 mt-2" style="color: #475569;">No subscriptions, no per-member charges, and zero third-party advertising.</p>
      </div>
      <div class="card border shadow-sm rounded-4 p-4 p-md-5 text-center" style="border-color: #e2e8f0 !important; background: #f8fafc;">
        <div class="display-5 fw-bold mb-2" style="color: #a31621;">&pound;0 <span class="fs-5 fw-normal text-secondary">/ forever</span></div>
        <p class="text-secondary mb-4">Create your private family tree, invite relatives across generations, share photos and stories, and plan reunions at no cost.</p>
        <div class="d-flex flex-wrap justify-content-center gap-3">
          <span class="badge bg-white text-dark border px-3 py-2 rounded-pill"><i class="bi bi-check-circle-fill text-success me-1"></i>Configurable Privacy Controls</span>
          <span class="badge bg-white text-dark border px-3 py-2 rounded-pill"><i class="bi bi-check-circle-fill text-success me-1"></i>Unlimited Family Members</span>
          <span class="badge bg-white text-dark border px-3 py-2 rounded-pill"><i class="bi bi-check-circle-fill text-success me-1"></i>Zero Ad-Tracking</span>
        </div>
      </div>
    </div>
  </section>

  <!-- FAQ Section -->
  <section class="py-5" style="background-color: #f8fafc; border-top: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0;">
    <div class="container py-4" style="max-width: 860px;">
      <div class="text-center mb-5">
        <div class="badge rounded-pill px-3 py-2 mb-2 fw-bold text-uppercase tracking-wider" style="background: rgba(16, 185, 129, 0.12); color: #065f46; font-size: 0.8rem;">
          Frequently Asked Questions
        </div>
        <h2 class="fw-bold fs-1" style="color: #0f172a;">Everything You Need to Know</h2>
        <p class="fs-5 mt-2" style="color: #475569;">Clear, straightforward answers about privacy, family coordination, and features.</p>
      </div>

      <div class="d-flex flex-column gap-3" itemscope itemtype="https://schema.org/FAQPage">
        <details class="p-4 rounded-3 border bg-white shadow-sm" style="border-color: #e2e8f0;" itemscope itemprop="mainEntity" itemtype="https://schema.org/Question">
          <summary class="fw-bold fs-5 text-dark cursor-pointer d-flex justify-content-between align-items-center" style="min-height: 44px; list-style: none;">
            <span itemprop="name">How does FamilyPlatform keep our family coordination private?</span>
            <span class="text-muted ms-3 fs-6" aria-hidden="true">▼</span>
          </summary>
          <div class="mt-3 text-secondary lh-lg" itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer">
            <div itemprop="text">FamilyPlatform gives relatives a private space to share photos, memories and plans. See our Privacy Policy for how we handle your information.</div>
          </div>
        </details>

        <details class="p-4 rounded-3 border bg-white shadow-sm" style="border-color: #e2e8f0;" itemscope itemprop="mainEntity" itemtype="https://schema.org/Question">
          <summary class="fw-bold fs-5 text-dark cursor-pointer d-flex justify-content-between align-items-center" style="min-height: 44px; list-style: none;">
            <span itemprop="name">Can grandparents and kids use FamilyPlatform easily?</span>
            <span class="text-muted ms-3 fs-6" aria-hidden="true">▼</span>
          </summary>
          <div class="mt-3 text-secondary lh-lg" itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer">
            <div itemprop="text">Absolutely. The interface features large high-contrast touch targets, one-tap voice notes, and simplified senior-friendly views so everyone from age 7 to 85 stays connected without technological friction.</div>
          </div>
        </details>

        <details class="p-4 rounded-3 border bg-white shadow-sm" style="border-color: #e2e8f0;" itemscope itemprop="mainEntity" itemtype="https://schema.org/Question">
          <summary class="fw-bold fs-5 text-dark cursor-pointer d-flex justify-content-between align-items-center" style="min-height: 44px; list-style: none;">
            <span itemprop="name">Can I add family events to Google Calendar or Apple Calendar?</span>
            <span class="text-muted ms-3 fs-6" aria-hidden="true">▼</span>
          </summary>
          <div class="mt-3 text-secondary lh-lg" itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer">
            <div itemprop="text">Use the Google Calendar link or download an .ics file for Apple Calendar. If an event changes in FamilyPlatform, update your external calendar separately.</div>
          </div>
        </details>

        <details class="p-4 rounded-3 border bg-white shadow-sm" style="border-color: #e2e8f0;" itemscope itemprop="mainEntity" itemtype="https://schema.org/Question">
          <summary class="fw-bold fs-5 text-dark cursor-pointer d-flex justify-content-between align-items-center" style="min-height: 44px; list-style: none;">
            <span itemprop="name">How much does FamilyPlatform cost?</span>
            <span class="text-muted ms-3 fs-6" aria-hidden="true">▼</span>
          </summary>
          <div class="mt-3 text-secondary lh-lg" itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer">
            <div itemprop="text">FamilyPlatform is completely free for families. There are no subscription fees and no third-party advertisements.</div>
          </div>
        </details>

        <details class="p-4 rounded-3 border bg-white shadow-sm" style="border-color: #e2e8f0;" itemscope itemprop="mainEntity" itemtype="https://schema.org/Question">
          <summary class="fw-bold fs-5 text-dark cursor-pointer d-flex justify-content-between align-items-center" style="min-height: 44px; list-style: none;">
            <span itemprop="name">What is the minimum age to use FamilyPlatform?</span>
            <span class="text-muted ms-3 fs-6" aria-hidden="true">▼</span>
          </summary>
          <div class="mt-3 text-secondary lh-lg" itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer">
            <div itemprop="text">You must be 13 or over to register an independent account. Children under 13 can only join via a supervised Family PIN account created by a parent or guardian.</div>
          </div>
        </details>

        <details class="p-4 rounded-3 border bg-white shadow-sm" style="border-color: #e2e8f0;" itemscope itemprop="mainEntity" itemtype="https://schema.org/Question">
          <summary class="fw-bold fs-5 text-dark cursor-pointer d-flex justify-content-between align-items-center" style="min-height: 44px; list-style: none;">
            <span itemprop="name">How quickly can we set up our family tree?</span>
            <span class="text-muted ms-3 fs-6" aria-hidden="true">▼</span>
          </summary>
          <div class="mt-3 text-secondary lh-lg" itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer">
            <div itemprop="text">You can create your private family space, generate your unique Family Code, invite members, share photos, and start building your living heritage tree in minutes.</div>
          </div>
        </details>
      </div>
    </div>
  </section>

  <!-- CTA Section -->
  <section class="py-5" style="background-color: var(--brand-secondary, #7a0e16); color: #ffffff;" data-surface="dark">
    <div class="container text-center py-5">
      <h2 class="fw-bold mb-3 text-white" style="color: #ffffff !important;">Ready to bring your family closer?</h2>
      <p class="fs-5 mb-4 text-white-50" style="color: rgba(255, 255, 255, 0.85) !important;">Join thousands of families who have already made the switch to a better network.</p>
      <a href="/register" class="btn btn-light btn-lg px-4 px-md-5 fw-bold shadow-sm" style="color: var(--brand-secondary, #7a0e16); border-radius: 12px;">Get Started</a>
    </div>
  </section>
@endsection

@section('extra_schema')
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "FAQPage",
  "mainEntity": [
    {
      "@type": "Question",
      "name": "How does FamilyPlatform keep our family coordination private?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "FamilyPlatform gives relatives a private space to share photos, memories and plans. See our Privacy Policy for how we handle your information."
      }
    },
    {
      "@type": "Question",
      "name": "Can grandparents and kids use FamilyPlatform easily?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "Absolutely. The interface features large high-contrast touch targets, one-tap voice notes, and simplified senior-friendly views so everyone from age 7 to 85 stays connected without technological friction."
      }
    },
    {
      "@type": "Question",
      "name": "Can I add family events to Google Calendar or Apple Calendar?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "Use the Google Calendar link or download an .ics file for Apple Calendar. If an event changes in FamilyPlatform, update your external calendar separately."
      }
    },
    {
      "@type": "Question",
      "name": "How quickly can we set up our family tree?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "You can create your private family space, generate your unique Family Code, invite members, share photos, and start building your living heritage tree in minutes."
      }
    }
  ]
}
</script>
@endsection

