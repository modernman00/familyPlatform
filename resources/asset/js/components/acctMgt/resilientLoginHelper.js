import {
  loginSubmission,
  setButtonLoading,
  clearButtonLoading,
  swalError,
  bindEvent,
  showPassword,
  matchInput,
  id
} from "@modernman00/shared-js-lib";

/**
 * Ensures #setLoader exists for legacy shared-js-lib showLoader/clearLoader.
 */
export function ensureSetLoader() {
  if (typeof document !== 'undefined' && !document.getElementById('setLoader')) {
    const dummyLoader = document.createElement('div');
    dummyLoader.id = 'setLoader';
    dummyLoader.style.display = 'none';
    dummyLoader.className = 'd-none';
    dummyLoader.setAttribute('aria-hidden', 'true');
    document.body.appendChild(dummyLoader);
  }
}

/**
 * Retrieves a reCAPTCHA token with ready() gating and a hard timeout so
 * mobile networks or blocked third-party scripts never freeze auth buttons.
 *
 * @param {string} action
 * @param {number} timeoutMs
 * @returns {Promise<string|null>}
 */
export async function getResilientRecaptchaToken(action = 'SUBMIT', timeoutMs = 2500) {
  if (typeof window === 'undefined') return null;
  const siteKey = window.RECAPTCHA_SITE_KEY || window.recaptchaSiteKey || null;
  if (!siteKey || !window.grecaptcha) return null;

  const executeRecaptcha = new Promise((resolve) => {
    try {
      const grecaptcha = window.grecaptcha;
      if (grecaptcha.enterprise && typeof grecaptcha.enterprise.execute === 'function') {
        const run = () => {
          Promise.resolve(grecaptcha.enterprise.execute(siteKey, { action }))
            .then((t) => resolve(t || null))
            .catch(() => resolve(null));
        };
        if (typeof grecaptcha.enterprise.ready === 'function') {
          grecaptcha.enterprise.ready(run);
        } else {
          run();
        }
        return;
      }

      if (typeof grecaptcha.execute === 'function') {
        const run = () => {
          Promise.resolve(grecaptcha.execute(siteKey, { action }))
            .then((t) => resolve(t || null))
            .catch(() => resolve(null));
        };
        if (typeof grecaptcha.ready === 'function') {
          grecaptcha.ready(run);
        } else {
          run();
        }
        return;
      }
      resolve(null);
    } catch (_) {
      resolve(null);
    }
  });

  const timer = new Promise((resolve) => setTimeout(() => resolve(null), timeoutMs));
  return Promise.race([executeRecaptcha, timer]);
}

/**
 * Core containerised auth form handler:
 * - Single-flight submission lock (prevents double-fire across click + submit)
 * - Immediate FamilyPlatformSpinner / ButtonLoader visual feedback
 * - Timeout-guarded reCAPTCHA Enterprise execution (2.5s cap)
 * - Guaranteed spinner cleanup in finally
 */
export function createResilientFormHandler({
  formId,
  buttonId = 'button',
  route,
  redirect,
  theme = 'bulma',
  lengthLimit = null,
  optionalFields = [],
  recaptchaAction = 'SUBMIT',
  typeMap = { email: 'email', password: 'general' }
}) {
  ensureSetLoader();

  let isSubmitting = false;

  const handleSubmit = async (e) => {
    if (e && typeof e.preventDefault === 'function') {
      e.preventDefault();
    }
    if (isSubmitting) return;
    isSubmitting = true;

    const btn = document.getElementById(buttonId);
    if (btn) {
      if (typeof window !== 'undefined' && window.FamilyPlatformSpinner && typeof window.FamilyPlatformSpinner.start === 'function') {
        window.FamilyPlatformSpinner.start(btn);
      } else {
        setButtonLoading(btn);
      }
    }

    try {
      const token = await getResilientRecaptchaToken(recaptchaAction, 2500);

      await loginSubmission({
        formId,
        loginURL: route,
        redirect,
        buttonId,
        css: theme,
        lengthLimit,
        optionalFields,
        recaptchaToken: token ? { token, action: recaptchaAction } : null,
        typeMap
      });
    } catch (err) {
      console.error('Auth form submission error:', err);
      swalError(err?.message || 'Form submission encountered an unexpected error.', true);
    } finally {
      isSubmitting = false;
      if (btn) {
        clearButtonLoading(btn);
        if (typeof window !== 'undefined' && window.FamilyPlatformSpinner && typeof window.FamilyPlatformSpinner.stop === 'function') {
          window.FamilyPlatformSpinner.stop(btn);
        }
      }
    }
  };

  const formEl = document.getElementById(formId);
  const btnEl = document.getElementById(buttonId);
  if (formEl) {
    formEl.addEventListener('submit', handleSubmit);
  }
  if (btnEl) {
    btnEl.addEventListener('click', handleSubmit);
    btnEl.setAttribute('data-ready', 'true');
  }
}

/**
 * Drop-in replacement for createAdminLoginHandler.
 */
export function createResilientLoginHandler({
  formId,
  buttonId = 'button',
  passwordId = 'password',
  showToggleId = 'showPassword',
  route,
  redirect,
  theme = 'bootstrap',
  recaptchaAction = 'LOGIN',
  lengthLimitArray = null,
  optionalFields = []
}) {
  const passwordInput = id(passwordId);
  const toggleLabel = id(showToggleId);
  if (passwordInput) {
    passwordInput.setAttribute('autocomplete', 'current-password');
  }
  if (toggleLabel) {
    toggleLabel.setAttribute('aria-label', 'Warning: this will display your password on the screen.');
  }
  bindEvent({ id: showToggleId, handler: () => showPassword(passwordId) });

  createResilientFormHandler({
    formId,
    buttonId,
    route,
    redirect,
    theme,
    lengthLimit: lengthLimitArray,
    optionalFields: [...optionalFields, buttonId, 'button', 'loginBtn', 'submit', 'token', 'redirect'],
    recaptchaAction
  });
}

/**
 * Drop-in replacement for forgotSubmitHandler.
 */
export function createResilientForgotHandler({
  formId,
  buttonId = 'button',
  route,
  redirect,
  theme = 'bulma',
  lengthLimitArray = null,
  recaptchaAction = 'FORGOT'
}) {
  createResilientFormHandler({
    formId,
    buttonId,
    route,
    redirect,
    theme,
    lengthLimit: lengthLimitArray,
    optionalFields: [buttonId, 'button', 'submit', 'token'],
    recaptchaAction
  });
}

/**
 * Drop-in replacement for createCodeSubmitHandler.
 */
export function createResilientCodeHandler({
  formId,
  buttonId = 'button',
  route,
  redirect,
  theme = 'bulma',
  lengthLimitArray = null,
  recaptchaAction = 'SUBMIT'
}) {
  createResilientFormHandler({
    formId,
    buttonId,
    route,
    redirect,
    theme,
    lengthLimit: lengthLimitArray,
    optionalFields: [buttonId, 'button', 'submit', 'token'],
    recaptchaAction
  });
}

/**
 * Drop-in replacement for setupPasswordChange.
 */
export function createResilientPasswordChangeHandler({
  formId = 'changePassword',
  buttonId = 'button',
  passwordId = 'password',
  confirmId = 'confirm_password',
  showToggleId = 'showPassword',
  errorId = 'confirm_password_error',
  helpId = 'password_help',
  route,
  redirect,
  lengthLimitArray = null,
  optionalFields = [],
  theme = 'bulma',
  recaptchaAction = 'CHANGE_PASSWORD'
} = {}) {
  const passwordInput = id(passwordId);
  const confirmInput = id(confirmId);
  const showToggle = id(showToggleId);
  const helperText = id(helpId);

  if (passwordInput) {
    passwordInput.setAttribute('autocomplete', 'new-password');
  }
  if (confirmInput) {
    confirmInput.setAttribute('autocomplete', 'new-password');
  }
  if (showToggle) {
    showToggle.setAttribute('aria-label', 'Warning: this will display your password on the screen.');
  }
  if (helperText) {
    helperText.setAttribute('aria-live', 'polite');
    helperText.textContent =
      'Password must be at least 8 characters long, contain at least one uppercase letter, one lowercase letter, one number, and one special character.';
  }

  bindEvent({ id: showToggleId, handler: () => showPassword(passwordId) });
  matchInput(passwordId, confirmId, errorId);

  createResilientFormHandler({
    formId,
    buttonId,
    route,
    redirect,
    theme,
    lengthLimit: lengthLimitArray,
    optionalFields: [...optionalFields, buttonId, 'button', 'submit', 'token'],
    recaptchaAction,
    typeMap: { [passwordId]: 'password', [confirmId]: 'password' }
  });
}
