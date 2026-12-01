import { createResilientLoginHandler } from "./resilientLoginHelper";

// Defensive safeguard: ensure #setLoader exists for legacy shared-js-lib showLoader/clearLoader
if (typeof document !== 'undefined' && !document.getElementById('setLoader')) {
  const dummyLoader = document.createElement('div');
  dummyLoader.id = 'setLoader';
  dummyLoader.style.display = 'none';
  dummyLoader.className = 'd-none';
  dummyLoader.setAttribute('aria-hidden', 'true');
  document.body.appendChild(dummyLoader);
}

try {
  sessionStorage.removeItem('fromForgot');
  localStorage.removeItem('redirect');
} catch (e) {}

const redirect = '/login/code';
localStorage.setItem('redirect', redirect);

createResilientLoginHandler({
  formId: 'login',
  route: '/login',
  redirect,
  theme: 'bootstrap',
  recaptchaAction: 'LOGIN',
  optionalFields: ['rememberMe']
});
