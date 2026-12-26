const STORAGE_KEY = 'planet-shoes:cookie-consent';
const VERSION = 1;
const MAX_AGE = 180 * 24 * 60 * 60 * 1000;

function parseConsent(value, now = Date.now()) {
  try {
    const choice = JSON.parse(value);
    return choice?.version === VERSION && typeof choice.analytics === 'boolean'
      && Number.isFinite(choice.savedAt) && choice.savedAt <= now
      && now - choice.savedAt < MAX_AGE ? choice : null;
  } catch {
    return null;
  }
}

const banner = document.getElementById('cookie-banner');
const dialog = document.getElementById('cookie-dialog');
const checkbox = document.getElementById('cookie-analytics');
const measurementId = document.querySelector('meta[name="planet-shoes-ga4"]')?.content;
let analyticsStarted = false;
let currentChoice = null;

function readConsent() {
  try {
    return parseConsent(localStorage.getItem(STORAGE_KEY));
  } catch {
    return null;
  }
}

function clearAnalyticsCookies() {
  try {
    for (const cookie of document.cookie.split(';')) {
      const name = cookie.split('=')[0].trim();
      if (name !== '_ga' && !name.startsWith('_ga_')) continue;
      document.cookie = name + '=; Max-Age=0; Path=/; SameSite=Lax';
      const segments = location.hostname.split('.');
      for (let index = 0; index < segments.length - 1; index++) {
        document.cookie = name + '=; Max-Age=0; Path=/; Domain=' + segments.slice(index).join('.') + '; SameSite=Lax';
      }
    }
  } catch {
    // Cookie access may be blocked in a restricted browser.
  }
}

function applyAnalytics(allowed) {
  if (!allowed) clearAnalyticsCookies();
  if (!measurementId || !/^G-[A-Z0-9]+$/.test(measurementId)) return;
  window['ga-disable-' + measurementId] = !allowed;
  if (!allowed || analyticsStarted) return;
  analyticsStarted = true;

  window.dataLayer = window.dataLayer || [];
  window.gtag = function () { window.dataLayer.push(arguments); };
  window.gtag('js', new Date());
  window.gtag('config', measurementId, {
    allow_google_signals: false,
    allow_ad_personalization_signals: false,
    cookie_expires: 90 * 24 * 60 * 60,
    page_location: location.origin + location.pathname,
    page_referrer: document.referrer ? new URL(document.referrer).origin : '',
  });
  const script = document.createElement('script');
  script.async = true;
  script.src = 'https://www.googletagmanager.com/gtag/js?id=' + measurementId;
  document.head.append(script);
}

const branchDialog = document.getElementById('branch-dialog');

function isBranchModalPending() {
  if (!branchDialog) return false;
  if (branchDialog.open) return true;
  try {
    const preferred = localStorage.getItem('planet_shoes_preferred_branch');
    return preferred !== 'purwokerto' && preferred !== 'purbalingga';
  } catch {
    return false;
  }
}

function updateChoice(choice) {
  currentChoice = choice;
  banner.hidden = Boolean(choice) || dialog.open || isBranchModalPending();
  applyAnalytics(choice?.analytics === true);
}

function saveChoice(analytics) {
  const choice = { version: VERSION, savedAt: Date.now(), analytics };
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(choice));
  } catch {
    // The choice remains effective for this page in restricted browsers.
  }
  updateChoice(choice);
  if (dialog.open) dialog.close();
}

if (banner && dialog && checkbox) {
  updateChoice(readConsent());

  document.addEventListener('click', event => {
    const settings = event.target.closest('[data-cookie-settings]');
    const choice = event.target.closest('[data-cookie-choice]');
    if (settings) {
      checkbox.checked = currentChoice?.analytics === true;
      if (!dialog.open) {
        dialog._returnFocus = settings;
        document.documentElement.classList.add('has-modal-open');
        dialog.showModal();
        banner.hidden = true;
      }
    } else if (choice) {
      const action = choice.dataset.cookieChoice;
      saveChoice(action === 'accept' || (action === 'custom' && checkbox.checked));
    } else if (event.target.closest('[data-cookie-close]')) {
      dialog.close();
    }
  });

  dialog.addEventListener('close', () => {
    banner.hidden = Boolean(currentChoice) || isBranchModalPending();
  });

  branchDialog?.addEventListener('close', () => {
    updateChoice(currentChoice);
  });

  document.addEventListener('storefront:branch-changed', () => {
    updateChoice(currentChoice);
  });

  window.addEventListener('storage', event => {
    if (event.key === STORAGE_KEY || event.key === null) updateChoice(readConsent());
  });
}
