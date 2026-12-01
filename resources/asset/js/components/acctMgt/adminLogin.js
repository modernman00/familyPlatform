"use strict";
import { createResilientLoginHandler } from './resilientLoginHelper';

const redirect = '/admin/dashboard';
const currentPath = (typeof window !== 'undefined' && window.location.pathname)
    ? window.location.pathname.replace(/^\//, '').replace(/\/+$/, '')
    : 'lasu';

createResilientLoginHandler({
    formId: 'lasu',
    buttonId: 'button',
    emailId: 'email',
    passwordId: 'password',
    showToggleId: 'showPassword',
    route: currentPath,
    redirect: redirect,
    theme: 'bulma',
    recaptchaAction: 'ADMIN_LOGIN'
});
