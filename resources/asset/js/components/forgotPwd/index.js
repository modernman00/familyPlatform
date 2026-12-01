import { createResilientForgotHandler } from '../acctMgt/resilientLoginHelper';

// Defensive safeguard: ensure #setLoader exists for legacy shared-js-lib showLoader/clearLoader
if (typeof document !== 'undefined' && !document.getElementById('setLoader')) {
  const dummyLoader = document.createElement('div');
  dummyLoader.id = 'setLoader';
  dummyLoader.style.display = 'none';
  dummyLoader.className = 'd-none';
  dummyLoader.setAttribute('aria-hidden', 'true');
  document.body.appendChild(dummyLoader);
}

localStorage.setItem('redirect', '/login/changePW');
sessionStorage.setItem('fromForgot', 'true');

createResilientForgotHandler({
  formId: 'forgot',
  route: '/login/forgot',
  redirect: '/login/code',
  theme: 'bootstrap',
  recaptchaAction: 'FORGOT'
});
