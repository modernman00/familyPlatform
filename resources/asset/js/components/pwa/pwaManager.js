/**
 * FamilyPlatform PWA Manager
 * World-Class Progressive Web App Engine:
 * - In-app installation banner (Android/Chrome/Edge)
 * - iOS Safari animated 'Add to Home Screen' visual tutorial
 * - Service worker lifecycle & seamless update notification
 * - Real-time Online/Offline connection HUD
 * - Native Badging API integration
 */

'use strict';

import OfflineSyncManager from './offlineSync';
import { triggerHaptic } from './haptics';

class PWAManager {
  constructor() {
    this.deferredPrompt = null;
    this.isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
    this.isStandalone = this.detectStandalone();
    if (this.isStandalone) {
      this.safeStorageSet('localStorage', 'fp_pwa_installed', 'true');
    }
    this.offlineSync = new OfflineSyncManager();
    window.offlineSync = this.offlineSync;
    window.triggerHaptic = triggerHaptic;
    // Auto-synchronize Web Push subscriptions whenever permission is granted
    this.init();
  }

  safeStorageGet(type, key) {
    try {
      const store = type === 'sessionStorage' ? window.sessionStorage : window.localStorage;
      return store ? store.getItem(key) : null;
    } catch (_) {
      return null;
    }
  }

  safeStorageSet(type, key, value) {
    try {
      const store = type === 'sessionStorage' ? window.sessionStorage : window.localStorage;
      if (store) store.setItem(key, value);
    } catch (_) {}
  }

  safeStorageRemove(type, key) {
    try {
      const store = type === 'sessionStorage' ? window.sessionStorage : window.localStorage;
      if (store) store.removeItem(key);
    } catch (_) {}
  }

  detectStandalone() {
    try {
      const mq = (q) => typeof window.matchMedia === 'function' && window.matchMedia(q).matches;
      const isDisplayStandalone = mq('(display-mode: standalone)') || mq('(display-mode: minimal-ui)') || mq('(display-mode: window-controls-overlay)');
      const isIOSStandalone = Boolean(window.navigator && window.navigator.standalone === true);
      const isAndroidApp = typeof document.referrer === 'string' && document.referrer.startsWith('android-app://');
      const isPwaQuery = typeof window.location.search === 'string' && new URLSearchParams(window.location.search).get('source') === 'pwa';
      return isDisplayStandalone || isIOSStandalone || isAndroidApp || isPwaQuery;
    } catch (_) {
      return false;
    }
  }

  isInstalled() {
    this.isStandalone = this.detectStandalone();
    if (this.isStandalone) return true;
    return this.safeStorageGet('localStorage', 'fp_pwa_installed') === 'true';
  }

  init() {
    this.registerServiceWorker();
    this.setupInstallPrompt();
    this.setupIOSPrompt();
    this.setupNetworkHUD();
    this.setupLogoutCachePurge();
    this.setupBottomNav();
    this.setupHaptics();
    this.setupPushAutoSync();
    if (this.isInstalled()) {
      this.syncInstallStatusToServer();
    }
  }

  /**
   * Read active CSRF token from cookie or meta tag
   */
  getCsrfToken() {
    try {
      const fromCookie = (document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/) || [])[1];
      if (fromCookie) return decodeURIComponent(fromCookie);
    } catch (_) {}
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  }

  /**
   * Sync installed app status to the server once per signed-in user/device
   */
  syncInstallStatusToServer() {
    try {
      if (this.isAuthOrRegistrationRoute()) return;
      const userId = document.querySelector('meta[name="user-id"]')?.getAttribute('content')?.trim() || '';
      if (!userId) return;

      const syncKey = `fp_pwa_install_synced_${userId}`;
      if (this.safeStorageGet('localStorage', syncKey) === 'true') return;

      const csrfToken = this.getCsrfToken();
      if (!csrfToken) return;

      const platform = this.isIOS ? 'ios' : (this.detectStandalone() ? 'standalone' : 'web');
      fetch('/api/pwa/install-status', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrfToken,
          'X-XSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({ installed: true, platform })
      }).then((res) => {
        if (res.ok) {
          this.safeStorageSet('localStorage', syncKey, 'true');
        }
      }).catch(() => {});
    } catch (_) {}
  }

  /**
   * 8. Web Push Automatic Sync for Installed & Granted Users
   */
  setupPushAutoSync() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return;
    if (Notification.permission !== 'granted') return;
    if (this.isAuthOrRegistrationRoute()) return;
    const userId = document.querySelector('meta[name="user-id"]')?.getAttribute('content') || '';
    if (!userId || !userId.trim()) return;

    // Defer heavy Push Manager negotiation off the main thread evaluation path
    const scheduleSync = () => {
      navigator.serviceWorker.ready.then((reg) => {
        reg.pushManager.getSubscription().then((sub) => {
          if (sub) {
            this.syncSubscriptionToServer(sub);
          } else {
            const vapidKey = document.querySelector('meta[name="vapid-public-key"]')?.getAttribute('content');
            if (vapidKey) {
              reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: this.urlBase64ToUint8Array(vapidKey)
              }).then((newSub) => {
                this.syncSubscriptionToServer(newSub);
              }).catch((err) => console.warn('[PWA PushAutoSync] subscribe failed:', err));
            }
          }
        }).catch((err) => console.warn('[PWA PushAutoSync] getSubscription failed:', err));
      }).catch((err) => console.warn('[PWA PushAutoSync] SW ready failed:', err));
    };

    if (typeof window.requestIdleCallback === 'function') {
      window.requestIdleCallback(scheduleSync, { timeout: 3500 });
    } else {
      setTimeout(scheduleSync, 1500);
    }
  }

  urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
      outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
  }

  syncSubscriptionToServer(subscription) {
    if (!subscription || !subscription.endpoint) return;
    if (this.isAuthOrRegistrationRoute()) return;
    const userId = document.querySelector('meta[name="user-id"]')?.getAttribute('content') || '';
    if (!userId || !userId.trim()) return;
    const currentEndpoint = subscription.endpoint;
    const now = Date.now();
    const syncKey = 'fp_last_push_sync';
    try {
      const cached = JSON.parse(localStorage.getItem(syncKey) || 'null');
      if (cached && cached.endpoint === currentEndpoint && (now - cached.time) < 12 * 60 * 60 * 1000) {
        return; // Already synchronized recently
      }
    } catch (_) {}

    const tokenMeta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const p256dh = subscription.getKey ? btoa(String.fromCharCode.apply(null, new Uint8Array(subscription.getKey('p256dh')))) : '';
    const auth = subscription.getKey ? btoa(String.fromCharCode.apply(null, new Uint8Array(subscription.getKey('auth')))) : '';

    fetch('/pushNotification/subscription', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': tokenMeta,
        'X-XSRF-TOKEN': tokenMeta
      },
      body: JSON.stringify({
        endpoint: currentEndpoint,
        id: userId,
        token: tokenMeta,
        keys: { p256dh, auth }
      })
    }).then((res) => {
      if (!res.ok) return null;
      return res.json().catch(() => ({ status: 'ok' }));
    })
      .then((data) => {
        if (data && data.status !== 'error') {
          try {
            localStorage.setItem(syncKey, JSON.stringify({ endpoint: currentEndpoint, time: now }));
            localStorage.setItem('fp_push_subscribed', 'true');
          } catch (e) {}
        }
      }).catch(() => {});
  }

  /**
   * Purge all user-scoped caches and SWR storage (used on sign-out and unauthenticated /login)
   */
  purgePrivateClientCaches() {
    try {
      if (typeof localStorage !== 'undefined') {
        Object.keys(localStorage).forEach((k) => {
          if (k.startsWith('fp_feed_swr_')) {
            localStorage.removeItem(k);
          }
        });
      }
    } catch (_) {}

    try {
      if (navigator.serviceWorker?.controller) {
        navigator.serviceWorker.controller.postMessage({ action: 'clearUserCache' });
      }
      if (navigator.serviceWorker?.ready) {
        navigator.serviceWorker.ready
          .then((reg) => reg?.active?.postMessage({ action: 'clearUserCache' }))
          .catch(() => {});
      }
    } catch (_) {}

    try {
      if (typeof caches !== 'undefined' && typeof caches.keys === 'function') {
        caches.keys().then((keys) => {
          keys.forEach((key) => {
            if (key.startsWith('fp-dynamic-') || key.startsWith('fp-images-')) {
              caches.delete(key).catch(() => {});
            }
          });
        }).catch(() => {});
      }
    } catch (_) {}
  }

  /**
   * Check whether a modal, tour overlay, active form input, or competing notification banner is active
   */
  isUserBusyOrPromptBlocked() {
    try {
      const path = (window.location.pathname || '').toLowerCase();
      if (
        path.startsWith('/login') ||
        path.startsWith('/register') ||
        path.startsWith('/forgot') ||
        path.startsWith('/changepw') ||
        path.startsWith('/prompts') ||
        path.startsWith('/familyjournal/create')
      ) {
        return true;
      }
      if (document.querySelector('.modal.show, .sspot-overlay, .swal2-container')) {
        return true;
      }
      const pushBanner = document.getElementById('push-notification-banner');
      if (pushBanner && (pushBanner.classList.contains('show') || pushBanner.style.display === 'block')) {
        return true;
      }
      const active = document.activeElement;
      if (active && active.matches && active.matches('input, textarea, select, [contenteditable="true"]')) {
        return true;
      }
    } catch (_) {}
    return false;
  }

  /**
   * Setup Logout Listener to purge dynamic user cache
   */
  setupLogoutCachePurge() {
    const path = (window.location.pathname || '').toLowerCase();
    const userIdMeta = document.querySelector('meta[name="user-id"]')?.getAttribute('content') || '';
    if (path.startsWith('/login') || path.startsWith('/signout') || userIdMeta === '') {
      this.purgePrivateClientCaches();
    }

    document.addEventListener('click', (e) => {
      const link = e.target.closest('a[href*="signout"], a[href*="logout"]');
      if (link) {
        this.purgePrivateClientCaches();
      }
    });
  }

  /**
   * 1. Register Service Worker & Handle Updates
   */
  registerServiceWorker() {
    if (!('serviceWorker' in navigator)) return;

    window.addEventListener('load', () => {
      navigator.serviceWorker
        .register('/sw.js', { scope: '/' })
        .then((registration) => {
          // Check for SW updates
          registration.addEventListener('updatefound', () => {
            const newWorker = registration.installing;
            if (!newWorker) return;

            newWorker.addEventListener('statechange', () => {
              if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                this.showUpdateToast(newWorker);
              }
            });
          });
        })
        .catch((err) => {
          console.warn('[PWA] Service Worker registration failed:', err);
        });

      // Handle controllerchange to auto-reload upon explicit user update action.
      let hadController = !!navigator.serviceWorker.controller;
      let refreshing = false;
      let userExplicitUpdate = false;

      window.addEventListener('pwa:user-update-requested', () => {
        userExplicitUpdate = true;
      });

      navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (!hadController) {
          hadController = true;
          return;
        }
        // Only trigger an automated page reload if the user explicitly clicked "Update"
        // Avoids unexpected background reloads and multi-second page stalls during launch
        if (userExplicitUpdate && !refreshing) {
          refreshing = true;
          window.location.reload();
        }
      });
    });
  }

  /**
   * Show a non-intrusive Update Notification Toast
   */
  showUpdateToast(newWorker) {
    if (document.getElementById('pwa-update-toast')) return;

    const toast = document.createElement('div');
    toast.id = 'pwa-update-toast';
    toast.innerHTML = `
      <div class="pwa-toast-card">
        <div class="pwa-toast-icon">⚡</div>
        <div class="pwa-toast-content">
          <h6>Update Available</h6>
          <p>A fresh version of FamilyPlatform is ready.</p>
        </div>
        <button id="pwa-update-btn" class="pwa-btn pwa-btn-primary">Update</button>
        <button id="pwa-update-close" class="pwa-btn-close" aria-label="Close">&times;</button>
      </div>
    `;

    document.body.appendChild(toast);

    document.getElementById('pwa-update-btn')?.addEventListener('click', () => {
      window.dispatchEvent(new CustomEvent('pwa:user-update-requested'));
      newWorker.postMessage({ action: 'skipWaiting' });
      toast.remove();
    });

    document.getElementById('pwa-update-close')?.addEventListener('click', () => {
      toast.remove();
    });
  }

  /**
   * Check if current route is an authentication / onboarding form
   * where popping up an install banner creates typing friction.
   */
  isAuthOrRegistrationRoute() {
    const p = window.location.pathname.toLowerCase();
    return p.startsWith('/register') || p.startsWith('/login') || p.includes('/verify-email') || p.includes('/auth/') || p.includes('/manager_url');
  }

  /**
   * Universal PWA Dismissal & Frequency Check
   */
  isInstallDismissed() {
    try {
      if (this.isAuthOrRegistrationRoute()) return true;
      if (this.safeStorageGet('sessionStorage', 'fp_pwa_dismissed_session') === 'true') return true;
      const keys = [
        'pwa-banner-dismissed',
        'pwa_dismissed',
        'pwa_prompt_dismissed',
        'pwa_install_dismissed',
        'fp_pwa_install_dismissed',
        'pwa_ios_dismissed'
      ];
      for (const k of keys) {
        const val = this.safeStorageGet('localStorage', k);
        if (val) {
          const num = parseInt(val, 10);
          if (!isNaN(num)) {
            if (Date.now() - num < 14 * 86400000) return true;
          } else if (val === 'true') {
            return true;
          }
        }
      }
    } catch (_) {}
    return false;
  }

  syncDismissal() {
    const nowStr = Date.now().toString();
    const keys = [
      'pwa-banner-dismissed',
      'pwa_dismissed',
      'pwa_prompt_dismissed',
      'pwa_install_dismissed',
      'fp_pwa_install_dismissed',
      'pwa_ios_dismissed'
    ];
    keys.forEach(k => this.safeStorageSet('localStorage', k, nowStr));
    this.safeStorageSet('sessionStorage', 'fp_pwa_dismissed_session', 'true');
    window.__PWA_INSTALL_ACTIVE__ = false;
  }

  /**
   * 2. Android / Chromium Custom Install Banner
   */
  setupInstallPrompt() {
    window.__familyPwaInstall = true;
    this.wireAmbientInstallTriggers();

    const handleNativePrompt = (e) => {
      if (typeof e.preventDefault === 'function') e.preventDefault();
      this.deferredPrompt = e;
      window.__deferredInstallPrompt = null;
      // Browser fired beforeinstallprompt, confirming app is not installed
      this.safeStorageRemove('localStorage', 'fp_pwa_installed');
      this.updateAmbientInstallButtons(true);

      // Singleton guard: if our install banner is already showing, keep it visible and attach the native prompt
      if (window.__PWA_INSTALL_ACTIVE__) {
        return;
      }

      if (this.isInstalled() || this.isInstallDismissed()) {
        return;
      }

      if (this.isUserBusyOrPromptBlocked()) {
        document.addEventListener('hidden.bs.modal', () => {
          setTimeout(() => {
            if (!this.isInstalled() && !window.__PWA_INSTALL_ACTIVE__ && !this.isInstallDismissed() && !this.isUserBusyOrPromptBlocked()) {
              this.showInstallBanner();
            }
          }, 1500);
        }, { once: true });
        return;
      }

      this.showInstallBanner();
    };

    if (window.__deferredInstallPrompt) {
      handleNativePrompt(window.__deferredInstallPrompt);
    }

    window.addEventListener('beforeinstallprompt', handleNativePrompt);

    // Proactive prompt: If beforeinstallprompt hasn't fired yet due to browser
    // heuristic delays, surface the install banner after a short settling delay,
    // unless the user is actively completing a task or another prompt is visible.
    if (!this.isIOS && !this.isInstalled()) {
      const tryShowProactive = () => {
        if (this.isInstalled() || window.__PWA_INSTALL_ACTIVE__ || this.isInstallDismissed()) return;
        if (this.isUserBusyOrPromptBlocked()) {
          document.addEventListener('hidden.bs.modal', () => {
            setTimeout(tryShowProactive, 1500);
          }, { once: true });
          return;
        }
        this.showInstallBanner();
      };
      setTimeout(tryShowProactive, 2400);
    }

    window.addEventListener('appinstalled', () => {
      this.deferredPrompt = null;
      window.__PWA_INSTALL_ACTIVE__ = false;
      this.safeStorageSet('localStorage', 'fp_pwa_installed', 'true');
      document.getElementById('pwa-install-banner')?.remove();
      document.getElementById('pwa-ios-overlay')?.remove();
      this.updateAmbientInstallButtons(false);
      this.syncInstallStatusToServer();
      if (window.familyTelemetry) window.familyTelemetry.track('pwa_installed');
      console.log('[PWA] FamilyPlatform successfully installed!');
    });
  }

  wireAmbientInstallTriggers() {
    if (this.isInstalled()) {
      this.updateAmbientInstallButtons(false);
      return;
    }

    // Surface ambient install buttons on all browsers when not installed
    this.updateAmbientInstallButtons(true);

    document.addEventListener('click', (e) => {
      const trigger = e.target.closest('.pwa-ambient-install-trigger, #pwaAmbientInstallBtn, #pwaAccountSettingInstallBtn');
      if (trigger) {
        e.preventDefault();
        this.triggerAppInstall();
      }
    });
  }

  updateAmbientInstallButtons(available) {
    const navbarLi = document.getElementById('pwaAmbientInstallLi');
    const accountCard = document.getElementById('pwaAccountSettingCard');

    if (this.isInstalled()) {
      if (navbarLi) navbarLi.style.display = 'none';
      if (accountCard) {
        accountCard.style.display = 'block';
        const badge = document.getElementById('pwaInstallStateBadge');
        if (badge) {
          badge.className = 'badge bg-success-subtle text-success border';
          badge.textContent = 'App Installed ✅';
        }
        const btn = document.getElementById('pwaAccountSettingInstallBtn');
        if (btn) btn.style.display = 'none';
        const hint = document.getElementById('pwaAccountSettingHint');
        if (hint) hint.textContent = 'You are currently running FamilyPlatform in native installed app mode. Automatic background updates and offline storage are active.';
      }
      return;
    }

    if (available) {
      if (navbarLi) navbarLi.style.display = 'block';
      if (accountCard) accountCard.style.display = 'block';
    } else {
      if (navbarLi) navbarLi.style.display = 'none';
      if (accountCard) accountCard.style.display = 'none';
    }
  }

  triggerAppInstall() {
    if (this.deferredPrompt) {
      this.deferredPrompt.prompt();
      this.deferredPrompt.userChoice.then(({ outcome }) => {
        if (outcome === 'accepted') {
          this.safeStorageSet('localStorage', 'fp_pwa_installed', 'true');
          if (window.familyTelemetry) window.familyTelemetry.track('pwa_installed');
          this.updateAmbientInstallButtons(false);
        }
        this.deferredPrompt = null;
      });
    } else if (this.isIOS) {
      this.showIOSOverlay();
    } else {
      if (window.Swal) {
        window.Swal.fire({
          icon: 'info',
          title: 'Install FamilyPlatform',
          html: '<p style="font-size:0.95rem;">To install this app on your device, open your browser menu (<strong>⋮</strong> or <strong>Share</strong>) and choose <strong>"Install app"</strong> or <strong>"Add to Home Screen"</strong>.</p>',
          confirmButtonColor: '#a31621'
        });
      }
    }
  }

  showInstallBanner() {
    if (document.getElementById('pwa-install-banner') || this.isInstalled() || window.__PWA_INSTALL_ACTIVE__) return;
    window.__PWA_INSTALL_ACTIVE__ = true;

    const banner = document.createElement('div');
    banner.id = 'pwa-install-banner';
    banner.setAttribute('role', 'dialog');
    banner.setAttribute('aria-label', 'Install FamilyPlatform');
    banner.innerHTML = `
      <div class="pwa-banner-card">
        <div class="pwa-banner-header">
          <img src="/public/img/favicon/android-chrome-192x192.png" alt="FamilyPlatform" class="pwa-banner-logo" width="46" height="46" onerror="this.src='/resources/images/avatarM.png'">
          <div class="pwa-banner-text">
            <h2 class="pwa-banner-title">Install FamilyPlatform</h2>
            <p>Get instant alerts, fast family updates and offline access.</p>
          </div>
          <button type="button" id="pwa-banner-close" class="pwa-btn-close" aria-label="Dismiss">&times;</button>
        </div>
        <div class="pwa-banner-actions">
          <button type="button" id="pwa-install-btn" class="pwa-btn pwa-btn-primary">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
            Add to Home Screen
          </button>
          <button type="button" id="pwa-banner-dismiss" class="pwa-btn pwa-btn-secondary">Not now</button>
        </div>
      </div>
    `;

    document.body.appendChild(banner);

    // Trigger slide-up animation
    setTimeout(() => banner.classList.add('show'), 80);

    document.getElementById('pwa-install-btn')?.addEventListener('click', async () => {
      window.__PWA_INSTALL_ACTIVE__ = false;
      banner.remove();
      if (this.deferredPrompt) {
        this.deferredPrompt.prompt();
        const { outcome } = await this.deferredPrompt.userChoice;
        console.log(`[PWA] Install prompt outcome: ${outcome}`);
        if (outcome === 'accepted') {
          this.safeStorageSet('localStorage', 'fp_pwa_installed', 'true');
          this.updateAmbientInstallButtons(false);
          this.syncInstallStatusToServer();
          if (window.familyTelemetry) window.familyTelemetry.track('pwa_installed');
        }
        this.deferredPrompt = null;
      } else {
        // Fallback: If browser withheld beforeinstallprompt event, guide the user directly
        this.triggerAppInstall();
      }
    });

    const dismissHandler = () => {
      this.syncDismissal();
      if (window.familyTelemetry) window.familyTelemetry.track('pwa_install_dismissed');
      banner.classList.remove('show');
      setTimeout(() => banner.remove(), 350);
    };

    document.getElementById('pwa-banner-close')?.addEventListener('click', dismissHandler);
    document.getElementById('pwa-banner-dismiss')?.addEventListener('click', dismissHandler);
  }

  /**
   * 3. iOS Safari "Add to Home Screen" Visual Overlay Tutorial
   */
  setupIOSPrompt() {
    if (!this.isIOS || this.isInstalled() || window.__PWA_INSTALL_ACTIVE__) return;

    if (this.isInstallDismissed()) {
      return;
    }

    // Delay prompt to not overwhelm user on initial landing or interrupt active tasks
    const tryShowIOS = () => {
      if (this.isInstalled() || window.__PWA_INSTALL_ACTIVE__ || this.isInstallDismissed()) return;
      if (this.isUserBusyOrPromptBlocked()) {
        document.addEventListener('hidden.bs.modal', () => {
          setTimeout(tryShowIOS, 1500);
        }, { once: true });
        return;
      }
      this.showIOSOverlay();
    };
    setTimeout(tryShowIOS, 2500);
  }

  showIOSOverlay() {
    if (document.getElementById('pwa-ios-overlay') || this.isInstalled() || window.__PWA_INSTALL_ACTIVE__) return;
    window.__PWA_INSTALL_ACTIVE__ = true;

    const overlay = document.createElement('div');
    overlay.id = 'pwa-ios-overlay';
    overlay.innerHTML = `
      <div class="pwa-ios-card">
        <button id="pwa-ios-close" class="pwa-btn-close" aria-label="Close">&times;</button>
        <div class="pwa-ios-header">
          <img src="/public/img/favicon/apple-touch-icon.png" alt="FamilyPlatform" class="pwa-ios-logo" onerror="this.src='/resources/images/avatarM.png'">
          <div>
            <h6>Install FamilyPlatform on iOS</h6>
            <p>Install this app on your iPhone for the full native experience.</p>
          </div>
        </div>
        <div class="pwa-ios-steps">
          <div class="pwa-step">
            <span class="step-num">1</span>
            <span>Tap the <strong>Share</strong> button <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#007aff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: middle;"><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><polyline points="16 6 12 2 8 6"/><line x1="12" y1="2" x2="12" y2="15"/></svg> at the bottom of Safari.</span>
          </div>
          <div class="pwa-step">
            <span class="step-num">2</span>
            <span>Scroll down and tap <strong>Add to Home Screen</strong> <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: middle;"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>.</span>
          </div>
        </div>
        <div class="pwa-ios-arrow-pointer">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#007aff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><polyline points="19 12 12 19 5 12"></polyline></svg>
        </div>
      </div>
    `;

    document.body.appendChild(overlay);
    setTimeout(() => overlay.classList.add('show'), 100);

    document.getElementById('pwa-ios-close')?.addEventListener('click', () => {
      this.syncDismissal();
      if (window.familyTelemetry) window.familyTelemetry.track('pwa_install_dismissed');
      overlay.classList.remove('show');
      setTimeout(() => overlay.remove(), 400);
    });
  }

  /**
   * 4. Network Online/Offline HUD Banner
   */
  setupNetworkHUD() {
    const updateNetworkStatus = (online) => {
      let hud = document.getElementById('pwa-network-hud');
      if (!hud) {
        hud = document.createElement('div');
        hud.id = 'pwa-network-hud';
        document.body.appendChild(hud);
      }

      if (online) {
        hud.className = 'pwa-hud online show';
        hud.innerHTML = `<span>🟢 Connected — Real-time family updates active</span>`;
        setTimeout(() => {
          hud.classList.remove('show');
        }, 3000);
      } else {
        hud.className = 'pwa-hud offline show';
        hud.innerHTML = `<span>⚠️ Offline Mode — Changes are queued and will sync automatically</span>`;
      }
    };

    window.addEventListener('online', () => updateNetworkStatus(true));
    window.addEventListener('offline', () => updateNetworkStatus(false));

    // Initial check
    if (!navigator.onLine) {
      updateNetworkStatus(false);
    }
  }

  /**
   * 5. App Badging API
   */
  static setBadge(count = 0) {
    if ('setAppBadge' in navigator) {
      if (count > 0) {
        navigator.setAppBadge(count).catch(() => {});
      } else {
        navigator.clearAppBadge().catch(() => {});
      }
    }
  }

  /**
   * 6. Mobile Bottom Navigation Shell & Badge Sync
   */
  setupBottomNav() {
    const nav = document.getElementById('pwaBottomNav');
    if (!nav) return;

    // Highlight active tab based on current path
    const path = window.location.pathname.toLowerCase();
    const tabs = nav.querySelectorAll('.pwa-tab-item');
    tabs.forEach((tab) => {
      const href = (tab.getAttribute('href') || '').toLowerCase();
      const tabType = tab.dataset.tab;

      if (tabType === 'feed' && (path === '/profilepage' || path === '/' || path === '')) {
        tab.classList.add('active');
      } else if (tabType === 'tree' && path.includes('/organogram')) {
        tab.classList.add('active');
      } else if (tabType === 'reels' && (path.includes('/reels') || path.includes('/familystudio'))) {
        tab.classList.add('active');
      } else if (tabType === 'members' && path.includes('/allmembers')) {
        tab.classList.add('active');
      } else if (href && href !== 'javascript:void(0)' && path === href) {
        tab.classList.add('active');
      } else {
        tab.classList.remove('active');
      }

      tab.addEventListener('click', () => {
        triggerHaptic('selection');
      });
    });

    // Wire Alerts Tab click (guard against double-binding with bottom_nav.blade.php)
    const notifTab = document.getElementById('pwaNotifTab');
    if (notifTab && !notifTab.hasAttribute('data-notif-tab-bound')) {
      notifTab.setAttribute('data-notif-tab-bound', 'true');
      notifTab.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        triggerHaptic('selection');
        
        const desktopNotifBtn = document.getElementById('notificationBtn');
        const dropdown = document.getElementById('notificationDropdown');
        
        if (dropdown && window.innerWidth < 992) {
            // On mobile, append to body so it's not hidden by collapsed navbar
            if (dropdown.parentNode !== document.body) {
                document.body.appendChild(dropdown);
                dropdown.classList.add('mobile-pwa-dropdown');
            }
            dropdown.classList.toggle('show');
        } else if (desktopNotifBtn) {
            desktopNotifBtn.click();
        } else {
            window.location.href = '/notifications';
        }
      });
    }

    // Two-way synchronization of notification badge count via shared platformStore
    const syncBadge = () => {
      const storeCount = window.__FP_PLATFORM_STORE__?.notifications?.unreadCount;
      if (typeof storeCount === 'number') {
        PWAManager.setBadge(storeCount);
        return;
      }
      const desktopBadge = document.getElementById('notification_count');
      const rawCount = (desktopBadge && (desktopBadge.textContent || desktopBadge.dataset?.serverCount) || '').trim();
      const count = parseInt(rawCount, 10);
      PWAManager.setBadge(!isNaN(count) && count > 0 ? count : 0);
    };

    // Initial sync & reactive event subscription
    syncBadge();
    window.addEventListener('fp:notifications-changed', (e) => {
      PWAManager.setBadge(e?.detail?.unreadCount || 0);
    });
  }

  /**
   * 7. Native Haptics Delegation
   */
  setupHaptics() {
    document.addEventListener('click', (e) => {
      // Like / Reactions
      if (e.target.closest('.likeBtn, .like-btn, .reaction-btn, [data-reaction], .btn-like')) {
        triggerHaptic('impact');
      }
      // Interactive pill buttons
      else if (e.target.closest('.btn-primary, .btn-user-stitch, .btn-icon-stitch')) {
        triggerHaptic('selection');
      }
    }, { passive: true });
  }
}

export default PWAManager;
