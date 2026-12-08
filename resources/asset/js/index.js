'use strict';
import '../scss/main.scss';
import axios from 'axios';
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import focus from '@alpinejs/focus';
import persist from '@alpinejs/persist';
import morph from '@alpinejs/morph';
import { initAlpineStores } from './alpine/stores';
import { initAlpineMagics } from './alpine/magics';
import { qSel, showError, initGlobalSwalAlerts, swalToast, swalSuccess, swalError, swalWarning, swalConfirm } from "@modernman00/shared-js-lib";
import Swal from 'sweetalert2';
import PWAManager from './components/pwa/pwaManager';
import { initDarkMode } from './components/darkMode';
import { initBackToTop } from './components/backToTop';
import { initVisualSupremacy } from './components/vse-canvas';
import { initPortraitFraming } from './components/portraitFraming';
import { initFamilyTooltip } from './components/familyTooltip';
import './components/recommendModal';
import './components/navbar';

initGlobalSwalAlerts();
window.Swal = Swal;
window.swal = Swal;
window.loadHls = () =>
  window.Hls
    ? Promise.resolve(window.Hls)
    : import(/* webpackChunkName: 'hls-player' */ 'hls.js').then((m) => {
        window.Hls = m.default || m;
        return window.Hls;
      });
window.loadHyperReality3D = () =>
  window.HyperReality3DEngine
    ? Promise.resolve(window.HyperReality3DEngine)
    : import(/* webpackChunkName: 'hyper-reality-3d' */ '@modernman00/shared-js-lib/HyperReality3DEngine').then((m) => {
        window.HyperReality3DEngine = m.HyperReality3DEngine || m.default || m;
        return window.HyperReality3DEngine;
      });
window.swalToast = swalToast;
window.swalSuccess = swalSuccess;
window.swalError = swalError;
window.swalWarning = swalWarning;
window.swalConfirm = swalConfirm;
window.Alpine = Alpine;

Alpine.plugin(collapse);
Alpine.plugin(focus);
Alpine.plugin(persist);
Alpine.plugin(morph);

initAlpineStores(Alpine);
initAlpineMagics(Alpine);

window.pwaManager = new PWAManager();
initDarkMode();
initBackToTop();
initVisualSupremacy();
initPortraitFraming();
initFamilyTooltip();
let routePromise = Promise.resolve();

// The server occasionally finds the session's CSRF token missing (e.g. session
// data expired/evicted between page load and this request) and responds 401
// with "We are not familiar with the nature of your activities.". That same
// response always carries a fresh Set-Cookie: XSRF-TOKEN, which the browser
// applies immediately — so a single automatic retry of the exact same request
// picks up the new cookie and succeeds transparently instead of surfacing a
// dead-end error the user has to work around by reloading the page.
axios.interceptors.response.use(
  (response) => response,
  (error) => {
    const config = error.config;
    const message = error.response?.data?.message;
    const isStaleCsrfToken = error.response?.status === 401
      && typeof message === 'string'
      && message.includes('not familiar with the nature of your activities')
      && config && !config._csrfRetried;

    if (isStaleCsrfToken) {
      config._csrfRetried = true;
      if (config.headers) {
        delete config.headers['X-XSRF-TOKEN'];
        delete config.headers['x-xsrf-token'];
        delete config.headers['X-CSRF-TOKEN'];
        delete config.headers['x-csrf-token'];
      }
      return axios(config);
    }

    return Promise.reject(error);
  }
);

/**
 * Tests if the current URL matches the given route.
 *
 * @param {string} url A URL route to test.
 *
 * @returns {boolean} True if the URL matches, otherwise false.
 */
const checkURL = (url) =>
  !!window.location.pathname.match(new RegExp(`^/${url}(?:/[^/]+)*$`));

try {
  const $navbarBurgers = Array.prototype.slice.call(
    document.querySelectorAll('.navbar-burger'),
    0,
  );

  // Add a click event on each of them
  $navbarBurgers.forEach((el) => {
    el.addEventListener('click', () => {
      // Get the target from the "data-target" attribute
      const target = el.dataset.target;
      const $target = document.getElementById(target);

      // Toggle the "is-active" class on both the "navbar-burger" and the "navbar-menu"
      el.classList.toggle('is-active');
      $target.classList.toggle('is-active');
    });
  });
} catch (error) {
  showError(error);
}

// Get all "navbar-burger" elements

// Authoritative page identity: DOM data-page-id takes precedence over pathname so
// auth views rendered on any URL (e.g. PWA start_url /profilePage?source=pwa_homescreen)
// always bind their auth handler and never accidentally load member bundles.
const pageId = (typeof document !== 'undefined' && document.body)
  ? (document.body.getAttribute('data-page-id') || '').trim()
  : '';
const cleanPath = window.location.pathname.replace(/\/+$/, '');
const hasLoginForm = typeof document !== 'undefined'
  && document.getElementById('login')?.tagName === 'FORM';

if (pageId === 'login' || cleanPath === '/login' || hasLoginForm) {
  if (qSel('.loginNav')) qSel('.loginNav').style.display = 'none'; // navbar mgt

  routePromise = import(
    /* webpackChunkName: 'login' */
    './components/acctMgt/login'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (pageId === 'forgot' || cleanPath === '/login/forgot') {
  if (qSel('.signup_login')) qSel('.signup_login').style.display = 'none'; // navbar mgt

  routePromise = import(
    /* webpackChunkName: 'forgotPwd' */
    './components/forgotPwd/'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (pageId === 'code' || ['/login/code', '/verify-email'].includes(cleanPath)) {
  if (qSel('.signup_login')) qSel('.signup_login').style.display = 'none'; // navbar mgt

  routePromise = import(
    /* webpackChunkName: 'code' */
    './components/acctMgt/code'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (pageId === 'changePW' || ['/login/changePW', '/changePW'].includes(cleanPath)) {
  if (qSel('.login')) qSel('.login').style.display = 'none'; // navbar mgt
  if (qSel('.signUp')) qSel('.signUp').style.display = 'none'; // navbar mgt
  routePromise = import(
    /* webpackChunkName: 'changePW' */
    './components/changePW/'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (cleanPath === '/register') {
  if (qSel('.registerNav')) qSel('.registerNav').style.display = 'none'; // navbar mgt

  routePromise = import(
    /* webpackChunkName: 'register' */
    './components/register/'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (cleanPath === '/allMembers') {
  if (qSel('.allMemberNav')) qSel('.allMemberNav').style.display = 'none';
  if (qSel('.allMembersNav')) qSel('.allMembersNav').style.display = 'none';

  routePromise = import(
    /* webpackChunkName: 'all_members' */
    './components/allMembers/'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (window.location.pathname.toLowerCase().startsWith('/reels')) {
  if (qSel('.reelsNav')) qSel('.reelsNav').style.display = 'none';

  routePromise = import(
    /* webpackChunkName: 'reels' */
    './components/reels/reelsPlayer'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (cleanPath === '/lasu') {
  if (qSel('.loginNav')) qSel('.loginNav').style.display = 'none'; // navbar mgt

  routePromise = import(
    /* webpackChunkName: 'adminLogin' */
    './components/acctMgt/adminLogin'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (
  window.location.pathname.startsWith('/portal_') ||
  window.location.pathname.startsWith('/admin-') ||
  (window.location.pathname.includes('/2fa') && !window.location.pathname.startsWith('/login'))
) {
  // Dynamic ADMIN_SECRET_PATH routes — load adminAuth component
  routePromise = import(
    /* webpackChunkName: 'adminAuth' */
    './components/acctMgt/adminAuth'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (cleanPath === '/profilepage/img') {
  // qSel('.login').style.display ="none" // navbar mgt
  routePromise = import(
    /* webpackChunkName: 'img' */
    './components/profilePage/imgViewer'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (
  !window.location.pathname.toLowerCase().startsWith('/profilepage/gallery') &&
  (
    window.location.pathname.toLowerCase().startsWith('/member/profilepage') ||
    window.location.pathname.toLowerCase().startsWith('/profilepage') ||
    checkURL('member/ProfilePage') ||
    checkURL('member/profilePage') ||
    checkURL('profilePage')
  )
) {
  if (qSel('.profilePageNav')) qSel('.profilePageNav').style.display = 'none'; // navbar mgt

  routePromise = import(
    /* webpackChunkName: 'profilePage' */
    './components/profilePage/'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
  window.ensureComposerBundle = () => routePromise;
} else if (cleanPath === '/createFamilyCode') {
  routePromise = import(
    /* webpackChunkName: 'familyCode' */
    './components/register/familyCode'
  )
    .then((module) => module.default)
    .catch((err) => showError(err));
} else if (window.location.pathname === '/register/nextStep') {
  qSel('.login').style.display = 'none'; // navbar mgt
  qSel('.signUp').style.display = 'none'; // navbar mgt
} else if (checkURL('organogram') || window.location.pathname.startsWith('/organogram')) {
  if (qSel('.familyTreeNav')) qSel('.familyTreeNav').style.display = 'none'; // navbar mgt
} else if (window.location.pathname === '/allMembers/getProfile') {
  if (qSel('.familyTreeNav')) qSel('.familyTreeNav').style.display = 'none'; // navbar mgt
  if (qSel('.notification_count')) qSel('.notification_count').style.display = 'none'; // navbar mgt
}


// Start Alpine only once the DOM is fully parsed. This bundle is included
// before @yield('extra_js'), so page-specific components registered there
// (e.g. familyCodeApprovalForm on /register) would otherwise miss the
// alpine:init event and initialise as empty {}.
const startAlpine = () => routePromise.finally(() => Alpine.start());

// Reels player & Create Modal handler lazy loader for feed & profile pages (deferred to idle or user tap)
let reelsModuleLoaded = false;
const loadReelsModuleOnce = () => {
  if (reelsModuleLoaded) return;
  reelsModuleLoaded = true;
  import(
    /* webpackChunkName: 'reels' */
    './components/reels/reelsPlayer'
  ).catch(() => {});
};

const loadReelsModuleIfPresent = () => {
  if (document.getElementById('reelsViewport')) {
    loadReelsModuleOnce();
    return;
  }
  const tray = document.querySelector('.reels-tray-scroll');
  const modal = document.getElementById('createReelModal');
  if (tray) {
    tray.addEventListener('pointerdown', loadReelsModuleOnce, { once: true, passive: true });
    tray.addEventListener('touchstart', loadReelsModuleOnce, { once: true, passive: true });
  }
  if (tray || modal) {
    if (typeof window.requestIdleCallback === 'function') {
      window.requestIdleCallback(loadReelsModuleOnce, { timeout: 1800 });
    } else {
      setTimeout(loadReelsModuleOnce, 900);
    }
  }
};

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () => {
    startAlpine();
    loadReelsModuleIfPresent();
  }, { once: true });
} else {
  startAlpine();
  loadReelsModuleIfPresent();
}

document.addEventListener('show.bs.modal', (e) => {
  if (e.target && e.target.id === 'createReelModal') {
    import(
      /* webpackChunkName: 'reels' */
      './components/reels/reelsPlayer'
    ).catch(() => {});
  } else if (e.target && e.target.id === 'editProfileModal') {
    import(
      /* webpackChunkName: 'edit-profile' */
      './components/profilePage/editProfile'
    ).catch(() => {});
  }
});
