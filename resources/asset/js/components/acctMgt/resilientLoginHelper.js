import { loginSubmission, setButtonLoading, clearButtonLoading, swalError, bindEvent, showPassword } from "@modernman00/shared-js-lib";
import { id } from "@modernman00/shared-js-lib";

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
 * mobile networks or blocked third-party scripts never freeze the submit button.
 *
 * @param {string} action
 * @param {number} timeoutMs
 * @returns {Promise<string|null>}
 */
export async function getResilientRecaptchaToken(action = 'LOGIN', timeoutMs = 2500) {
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
 * Binds a resilient, single-flight login handler with immediate spinner feedback
 * and timeout-guarded reCAPTCHA Enterprise execution.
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
  ensureSetLoader();

  const passwordInput = id(passwordId);
  const toggleLabel = id(showToggleId);
  if (passwordInput) {
    passwordInput.setAttribute('autocomplete', 'current-password');
  }
  if (toggleLabel) {
    toggleLabel.setAttribute('aria-label', 'Warning: this will display your password on the screen.');
  }
  bindEvent({ id: showToggleId, handler: () => showPassword(passwordId) });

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
        lengthLimit: lengthLimitArray,
        optionalFields: [...optionalFields, buttonId, 'button', 'loginBtn', 'submit', 'token', 'redirect'],
        recaptchaToken: token ? { token, action: recaptchaAction } : null,
        typeMap: { email: 'email', password: 'general' }
      });
    } catch (err) {
      console.error('Login submission error:', err);
      swalError(err?.message || 'Unable to sign in right now. Please try again.', true);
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
