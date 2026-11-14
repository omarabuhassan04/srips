/* SRIPS theme. Loaded in <head> (not deferred) so the page never flashes the wrong theme.
   Light is the default; the choice is remembered per browser. */
(() => {
  'use strict';
  const KEY = 'srips.theme';
  const root = document.documentElement;
  let theme = 'light';
  try { if (localStorage.getItem(KEY) === 'dark') theme = 'dark'; } catch { /* keep default */ }
  root.dataset.theme = theme;

  window.SripsTheme = {
    get: () => root.dataset.theme,
    toggle() {
      const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
      root.dataset.theme = next;
      try { localStorage.setItem(KEY, next); } catch { /* ignore */ }
      return next;
    },
  };
})();
