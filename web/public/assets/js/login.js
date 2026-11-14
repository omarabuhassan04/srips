/* SRIPS sign-in page. */
(() => {
  'use strict';

  const I18N = window.RG_I18N;
  const $ = (id) => document.getElementById(id);
  const CSRF = document.querySelector('meta[name="csrf-token"]').content;
  let lang = 'ar';
  try { if (localStorage.getItem('rg.lang') === 'en') lang = 'en'; } catch { /* keep default */ }
  const t = (key) => I18N[lang][key] ?? I18N.en[key] ?? key;

  let errorKey = null;

  function applyLang() {
    document.documentElement.lang = lang;
    document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
    document.title = `SRIPS — ${t('login.title')}`;
    document.querySelectorAll('[data-i18n]').forEach((n) => { n.textContent = t(n.dataset.i18n); });
    document.querySelectorAll('[data-i18n-aria]').forEach((n) => n.setAttribute('aria-label', t(n.dataset.i18nAria)));
    $('langBtn').textContent = t('lang.other');
    $('togglePassword').textContent = t($('password').type === 'password' ? 'login.show' : 'login.hide');
    if (errorKey) $('loginError').textContent = t(errorKey);
  }

  function showError(key) {
    errorKey = key;
    $('loginError').textContent = t(key);
    $('loginError').hidden = false;
  }

  async function submit(event) {
    event.preventDefault();
    const username = $('username').value.trim();
    const password = $('password').value;
    $('loginError').hidden = true; errorKey = null;
    if (!username || !password) {
      showError('login.err.empty');
      (username ? $('password') : $('username')).focus();
      return;
    }
    $('loginSubmit').disabled = true;
    let code = 'network';
    try {
      const res = await fetch('api/login.php', {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': CSRF },
        body: JSON.stringify({ username, password }),
      });
      const data = await res.json().catch(() => null);
      if (res.ok && data && data.ok) {
        window.location.href = './';
        return;
      }
      code = (data && data.error) || `http_${res.status}`;
    } catch { /* network */ }
    const key = `login.err.${code}`;
    showError(I18N[lang][key] ? key : 'login.err.generic');
    $('loginSubmit').disabled = false;
    $('password').select();
  }

  $('loginForm').addEventListener('submit', submit);
  $('togglePassword').addEventListener('click', () => {
    const input = $('password');
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    $('togglePassword').setAttribute('aria-pressed', String(show));
    $('togglePassword').textContent = t(show ? 'login.hide' : 'login.show');
  });
  $('themeBtn').addEventListener('click', () => window.SripsTheme.toggle());
  $('langBtn').addEventListener('click', () => {
    lang = lang === 'ar' ? 'en' : 'ar';
    try { localStorage.setItem('rg.lang', lang); } catch { /* ignore */ }
    applyLang();
  });

  applyLang();
  $('username').focus();
})();
