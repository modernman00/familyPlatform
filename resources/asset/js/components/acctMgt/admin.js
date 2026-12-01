"use strict";
import { createResilientLoginHandler } from './resilientLoginHelper';

createResilientLoginHandler({
    formId: 'lasu',
    buttonId: 'button',
    emailId: 'email',
    passwordId: 'password',
    showToggleId: 'showPassword',
    route: 'lasu',
    redirect: typeof redirect !== 'undefined' ? redirect : '/admin/dashboard',
    theme: 'bulma',
    recaptchaAction: 'ADMIN_LOGIN'
});
