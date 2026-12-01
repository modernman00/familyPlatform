import { createResilientLoginHandler } from "./resilientLoginHelper";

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
