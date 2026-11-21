/* SRIPS dashboard. Vanilla JS, no dependencies. All server data is written with
   textContent / DOM APIs, never innerHTML. */
(() => {
  'use strict';

  const I18N = window.RG_I18N;
  const $ = (id) => document.getElementById(id);
  const SVG_NS = 'http://www.w3.org/2000/svg';
  const CSRF = document.querySelector('meta[name="csrf-token"]').content;
  const USER = JSON.parse(document.body.dataset.user);
  const can = (permission) => USER.permissions.includes(permission);

  const LOG_PAGE_SIZE = 10;
  const VIEWS = ['overview', 'monitor', 'log', 'users', 'settings'].filter((v) => $(`view-${v}`));
  const VIEW_ALIASES = { analyze: 'monitor' };   // old #analyze links land on the monitor
  const ROTATE_MS = 5000;                        // the monitor shows each image for 5 seconds
  const MONITOR_SIZE = 50;                       // newest stored analyses in the rotation (history.php allows up to 50)
  const FADE_OUT_MS = 160;
  const FADE_IN_MS = 240;
  const ASPECT = { critical: 'red', warning: 'amber', safe: 'green', clear: 'green', unknown: 'off' };
  // Series colours live in the stylesheet (data-s), so they follow the light and dark themes.
  const CHART_SERIES = [
    { key: 'critical', label: 'level.critical' },
    { key: 'warning', label: 'level.warning' },
    { key: 'nohazard', label: 'chart.nohazard' },
    { key: 'unknown', label: 'level.unknown' },
  ];

  const state = {
    lang: 'ar', view: 'overview', current: null, imageMode: 'annotated',
    page: 1, filter: '', log: null, stats: null, recent: null, limits: null, users: null,
  };
  try { if (localStorage.getItem('rg.lang') === 'en') state.lang = 'en'; } catch { /* keep default */ }

  // ---------- helpers ----------

  function t(key, vars) {
    let s = I18N[state.lang][key] ?? I18N.en[key] ?? key;
    if (vars) for (const [k, v] of Object.entries(vars)) s = s.replaceAll(`{${k}}`, String(v));
    return s;
  }
  function el(tag, attrs, ...children) {
    const node = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'class') node.className = v;
      else if (k === 'text') node.textContent = v;
      else if (k.startsWith('on')) node.addEventListener(k.slice(2), v);
      else node.setAttribute(k, v === true ? '' : v);
    }
    for (const c of children.flat()) if (c !== null && c !== undefined) node.append(c);
    return node;
  }
  function svgEl(tag, attrs, text) {
    const node = document.createElementNS(SVG_NS, tag);
    for (const [k, v] of Object.entries(attrs || {})) node.setAttribute(k, v);
    if (text !== undefined) node.textContent = text;
    return node;
  }
  function icon(name, extra) {
    const svg = svgEl('svg', { class: `icon${extra ? ` ${extra}` : ''}`, 'aria-hidden': 'true' });
    svg.append(svgEl('use', { href: `#${name}` }));
    return svg;
  }
  const numFmt = new Intl.NumberFormat('en-US');
  const fmtNum = (n) => numFmt.format(n);
  const num = (text) => el('span', { class: 'num', text });
  const locale = () => (state.lang === 'ar' ? 'ar-JO-u-nu-latn' : 'en-GB');
  const fmtDate = (iso) => new Intl.DateTimeFormat(locale(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
  const withUnit = (value, unit) => el('span', {}, num(value), ` ${unit}`);
  const secondsNode = (ms) => withUnit((ms / 1000).toFixed(1), t('unit.s'));
  const dot = (level) => el('span', { class: 'dot', 'data-level': level, 'aria-hidden': 'true' });
  const badge = (level, text) => el('span', { class: 'badge', 'data-level': level }, level === 'role' ? null : dot(level), text ?? t(`level.${level}`));
  const foundText = (a) => (a.persons + a.animals ? t('log.foundSummary', { p: fmtNum(a.persons), a: fmtNum(a.animals) }) : t('log.foundNone'));
  const thumbUrl = (a) => `api/media.php?uid=${encodeURIComponent(a.uid)}&kind=thumb`;
  const thumbImg = (a, cls) => el('img', { class: cls, src: thumbUrl(a), alt: '', loading: 'lazy', decoding: 'async' });

  function fmtDistance(d) {
    if (d.distance_m === null) return '—';
    if (d.distance_m >= 50) return t('dist.far');
    return `${d.approximate ? '≈ ' : ''}${d.distance_m.toFixed(1)}`;
  }
  function distanceNode(d) {
    if (d.on_track) return el('span', { text: t('det.onTrack') });
    if (d.distance_m === null) return el('span', { text: '—' });
    if (d.distance_m >= 50) return el('span', { text: `${t('dist.far')} ${t('unit.m')}` });
    return withUnit(fmtDistance(d), t('unit.m'));
  }
  function whoLabel(d) {
    if (d.category === 'person') return t('who.person');
    const key = `animal.${d.label}`;
    return I18N[state.lang][key] ? `${t('who.animal')} (${t(key)})` : t('who.animal');
  }

  class ApiError extends Error {
    constructor(code, message) { super(message || code); this.code = code; }
  }
  async function api(path, { method = 'GET', body, json } = {}) {
    const headers = { Accept: 'application/json' };
    if (method !== 'GET') headers['X-CSRF-Token'] = CSRF;
    let payload = body;
    if (json !== undefined) { headers['Content-Type'] = 'application/json'; payload = JSON.stringify(json); }
    let res;
    try { res = await fetch(path, { method, headers, body: payload, credentials: 'same-origin' }); } catch { throw new ApiError('network'); }
    let data = null;
    try { data = await res.json(); } catch { /* non-JSON error page */ }
    if (res.status === 401 && data && data.error === 'not_signed_in') {
      window.location.href = 'login.php';     // the session ended
      throw new ApiError('not_signed_in');
    }
    if (!res.ok || !data || data.ok === false) throw new ApiError((data && data.error) || `http_${res.status}`, data && data.message);
    return data;
  }
  function errText(err, vars) {
    const code = (err && err.code) || 'unknown';
    return I18N[state.lang][`err.${code}`] ? t(`err.${code}`, vars) : t('err.generic', { code });
  }
  function toast(message, kind = 'ok') {
    const node = el('div', { class: 'toast', role: kind === 'error' ? 'alert' : 'status' }, dot(kind === 'error' ? 'critical' : 'safe'), el('span', { text: message }));
    $('toasts').append(node);
    setTimeout(() => node.remove(), kind === 'error' ? 8000 : 4500);
  }

  // ---------- language, navigation, clock ----------

  function applyLang() {
    document.documentElement.lang = state.lang;
    document.documentElement.dir = state.lang === 'ar' ? 'rtl' : 'ltr';
    document.querySelectorAll('[data-i18n]').forEach((n) => { n.textContent = t(n.dataset.i18n); });
    document.querySelectorAll('[data-i18n-aria]').forEach((n) => n.setAttribute('aria-label', t(n.dataset.i18nAria)));
    $('langBtn').textContent = t('lang.other');
    $('langBtn').lang = state.lang === 'ar' ? 'en' : 'ar';
    $('userName').textContent = USER.name;
    $('userRole').textContent = t(`role.${USER.role}`);
    $('userAvatar').textContent = USER.name.trim().charAt(0).toUpperCase();
    renderAll();
  }

  function renderAll() {
    renderTitle(); renderKpis(); renderChart(); renderRecent(); renderViewer(); renderMonitor(); renderLog(); renderUsers(); renderXsec(); tick();
  }

  function renderTitle() {
    $('viewTitle').textContent = t(`view.${state.view}.title`);
    document.title = `SRIPS — ${t(`view.${state.view}.title`)}`;
  }

  function setView(name) {
    const previous = state.view;
    const wanted = VIEW_ALIASES[name] || name;
    state.view = VIEWS.includes(wanted) ? wanted : 'overview';
    if (wanted !== name) history.replaceState(null, '', `#${state.view}`);
    document.body.dataset.view = state.view;     // picks the header photograph
    for (const v of VIEWS) $(`view-${v}`).hidden = v !== state.view;
    document.querySelectorAll('.stop').forEach((s) => {
      const on = s.dataset.view === state.view;
      s.classList.toggle('is-active', on);
      if (on) s.setAttribute('aria-current', 'page'); else s.removeAttribute('aria-current');
    });
    renderTitle();
    if (previous === 'monitor' && state.view !== 'monitor') stopMonitor();   // no rotation timer survives the view
    if (state.view === 'overview') { loadStats(); loadRecent(); renderChart(); }
    if (state.view === 'monitor') startMonitor();
    if (state.view === 'log') loadLog();
    if (state.view === 'users') loadUsers();
    if (state.view === 'settings') loadSettings();
    window.scrollTo(0, 0);
  }
  const go = (name) => { if (window.location.hash === `#${name}`) setView(name); else window.location.hash = name; };

  function tick() {
    $('clock').textContent = new Intl.DateTimeFormat(locale(), { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(new Date());
  }

  // ---------- overview ----------

  async function loadStats() {
    try { state.stats = await api(`api/stats.php?tz=${-new Date().getTimezoneOffset()}`); } catch (err) { if (!state.stats && err.code !== 'not_signed_in') toast(errText(err), 'error'); }
    renderKpis(); renderChart(); renderTitle();
  }
  async function loadRecent() {
    try { state.recent = (await api('api/history.php?per_page=12')).items; } catch { /* keep the previous list */ }
    renderRecent();
  }

  /** Counts a KPI up (or down) to its new value. */
  function countTo(node, value) {
    const from = Number(node.dataset.value || 0);
    node.dataset.value = String(value);
    if (from === value || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { node.textContent = fmtNum(value); return; }
    const start = performance.now();
    const step = (now) => {
      const k = Math.min(1, (now - start) / 900);
      node.textContent = fmtNum(Math.round(from + (value - from) * (1 - (1 - k) ** 3)));
      if (k < 1 && node.dataset.value === String(value)) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  }

  function renderKpis() {
    const s = state.stats;
    if (!s) return;
    countTo($('kpiAnalyses'), s.analyses);
    $('kpiAnalysesSub').textContent = s.last_at ? t('kpi.lastAt', { t: fmtDate(s.last_at) }) : t('kpi.none');
    countTo($('kpiCritical'), s.critical_detections);
    $('kpiCriticalSub').textContent = t('kpi.inScenes', { n: fmtNum(s.by_level.critical) });
    countTo($('kpiWarning'), s.warning_detections);
    $('kpiWarningSub').textContent = t('kpi.inScenes', { n: fmtNum(s.by_level.warning) });
    $('kpiAvg').replaceChildren(...(s.avg_ms === null ? ['—'] : [(s.avg_ms / 1000).toFixed(1), el('small', { text: ` ${t('unit.s')}` })]));
    $('kpiAvgSub').textContent = t('kpi.avgSub');
  }

  /** The overview leads with the latest analysis: its picture, its verdict and its counts. */
  function renderHero(a) {
    const level = a ? a.level : 'none';
    $('hero').dataset.level = level;
    $('hero').dataset.uid = a ? a.uid : '';
    $('heroSignal').dataset.aspect = a ? ASPECT[a.level] : 'amber-flash';
    $('heroTitle').textContent = t(`hero.${level}.title`);
    $('heroText').replaceChildren(...(a ? [num(a.filename), ` · ${fmtDate(a.created_at)}`] : [t('hero.none.text')]));
    const img = $('heroImage');
    if (a) { if (img.getAttribute('src') !== a.images.annotated) img.setAttribute('src', a.images.annotated); } else img.removeAttribute('src');
    img.hidden = !a;
    $('heroPh').hidden = Boolean(a);
    $('heroOpen').disabled = !a;
    $('heroDetails').hidden = !a;
    const fact = (label, value) => el('div', {}, el('dt', { text: label }), el('dd', { text: value }));
    $('heroFacts').hidden = !a;
    $('heroFacts').replaceChildren(...(a ? [fact(t('fact.persons'), fmtNum(a.persons)), fact(t('fact.animals'), fmtNum(a.animals)),
      fact(t('banner.score'), a.score === null ? '—' : String(a.score))] : []));
  }

  function renderRecent() {
    const items = state.recent;
    if (!items) return;
    renderHero(items[0] || null);

    const shots = items.slice(0, 6);
    $('shots').hidden = shots.length === 0;
    $('shots').style.setProperty('--n', String(Math.max(4, shots.length)));   // the row always reaches both edges
    $('shotsEmpty').hidden = shots.length > 0;
    $('shots').replaceChildren(...shots.map((a) => el('button', { class: 'shot', type: 'button', onclick: () => openAnalysis(a.uid),
      'aria-label': `${t(`level.${a.level}`)} · ${a.filename} · ${fmtDate(a.created_at)}` },
      thumbImg(a, 'shot-img'), badge(a.level),
      el('span', { class: 'shot-meta' }, el('span', { class: 'shot-name', text: a.filename, title: a.filename }), el('span', { class: 'shot-time', text: fmtDate(a.created_at) })))));

    const alerts = items.filter((a) => a.level === 'critical' || a.level === 'warning').slice(0, 4);
    $('feedEmpty').hidden = alerts.length > 0;
    $('feed').replaceChildren(...alerts.map((a) => {
      const li = el('li', { class: 'feed-item', tabindex: '0', role: 'button' }, thumbImg(a, 'feed-thumb'),
        el('span', { class: 'feed-text' }, el('span', { class: 'feed-name', text: a.filename, title: a.filename, style: 'display:block' }),
          el('span', { class: 'feed-meta', text: `${fmtDate(a.created_at)} · ${foundText(a)}`, style: 'display:block' })),
        badge(a.level));
      const open = () => openAnalysis(a.uid);
      li.addEventListener('click', open);
      li.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); } });
      return li;
    }));
  }

  function renderChart() {
    $('chartLegend').replaceChildren(...CHART_SERIES.map((sr) => el('li', {}, el('span', { class: 'key', 'data-s': sr.key, 'aria-hidden': 'true' }), t(sr.label))));
    $('chartDesc').textContent = t('chart.desc');
    const svg = $('chart');
    const s = state.stats;
    svg.replaceChildren();
    hideTip();
    if (!s || !svg.clientWidth) return;
    const days = s.days.map((d) => ({ day: d.day, critical: d.critical, warning: d.warning, nohazard: d.safe + d.clear, unknown: d.unknown }));
    const totals = days.map((d) => CHART_SERIES.reduce((sum, sr) => sum + d[sr.key], 0));
    const W = Math.max(280, svg.clientWidth);
    const H = 220;
    const m = { l: 30, r: 8, t: 12, b: 28 };
    const iw = W - m.l - m.r;
    const ih = H - m.t - m.b;
    svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
    const rawMax = Math.max(4, ...totals);
    const step = Math.max(1, Math.ceil(rawMax / 4));
    const yMax = step * Math.ceil(rawMax / step);
    const y = (v) => m.t + ih - (v / yMax) * ih;
    for (let v = 0; v <= yMax; v += step) {
      svg.append(svgEl('line', { class: 'grid', x1: m.l, x2: W - m.r, y1: y(v), y2: y(v) }), svgEl('text', { x: m.l - 6, y: y(v) + 4, 'text-anchor': 'end' }, String(v)));
    }
    const band = iw / days.length;
    const bw = Math.min(34, band * 0.52);
    const weekday = new Intl.DateTimeFormat(locale(), { weekday: 'short', timeZone: 'UTC' });
    const fullDay = new Intl.DateTimeFormat(locale(), { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });
    days.forEach((d, i) => {
      const cx = m.l + band * i + band / 2;
      const x = cx - bw / 2;
      const segments = CHART_SERIES.filter((sr) => d[sr.key] > 0);
      let acc = 0;
      segments.forEach((sr, idx) => {
        const y0 = y(acc);
        acc += d[sr.key];
        const top = y(acc) + (idx < segments.length - 1 ? 2 : 0);   // 2px surface gap between stacked fills
        const h = Math.max(1, y0 - top);
        if (idx === segments.length - 1) {
          const r = Math.min(4, h, bw / 2);
          svg.append(svgEl('path', { 'data-s': sr.key, d: `M${x},${y0} V${top + r} Q${x},${top} ${x + r},${top} H${x + bw - r} Q${x + bw},${top} ${x + bw},${top + r} V${y0} Z` }));
        } else {
          svg.append(svgEl('rect', { 'data-s': sr.key, x, y: top, width: bw, height: h }));
        }
      });
      const date = new Date(`${d.day}T00:00:00Z`);
      svg.append(svgEl('text', { x: cx, y: H - 8, 'text-anchor': 'middle' }, weekday.format(date)));
      const hit = svgEl('rect', { class: 'hit', x: m.l + band * i, y: m.t, width: band, height: ih, tabindex: '0', role: 'img',
        'aria-label': `${fullDay.format(date)}: ${CHART_SERIES.map((sr) => `${t(sr.label)} ${d[sr.key]}`).join(', ')}` });
      const show = () => showTip(d, totals[i], fullDay.format(date), cx / W, hit);
      hit.addEventListener('mouseenter', show); hit.addEventListener('focus', show);
      hit.addEventListener('mouseleave', hideTip); hit.addEventListener('blur', hideTip);
      svg.append(hit);
    });
  }
  function showTip(day, total, title, xRatio, hit) {
    const tip = $('chartTip');
    const rows = CHART_SERIES.filter((sr) => day[sr.key] > 0).map((sr) => el('div', { class: 'tip-row' },
      el('span', { class: 'key', 'data-s': sr.key, 'aria-hidden': 'true' }), el('span', { text: t(sr.label) }), el('span', { class: 'val', text: fmtNum(day[sr.key]) })));
    tip.dir = document.documentElement.dir;
    tip.replaceChildren(el('div', { class: 'tip-title', text: title }), ...rows,
      el('div', { class: 'tip-row' }, el('span', { class: 'muted', text: t('chart.total') }), el('span', { class: 'val', text: fmtNum(total) })));
    tip.hidden = false;
    const wrap = tip.parentElement.getBoundingClientRect();
    tip.style.left = `${Math.min(Math.max(0, xRatio * wrap.width - tip.offsetWidth / 2), wrap.width - tip.offsetWidth)}px`;
    tip.style.top = '4px';
    document.querySelectorAll('#chart .hit.is-active').forEach((n) => n.classList.remove('is-active'));
    hit.classList.add('is-active');
  }
  function hideTip() {
    $('chartTip').hidden = true;
    document.querySelectorAll('#chart .hit.is-active').forEach((n) => n.classList.remove('is-active'));
  }

  // ---------- monitor: the stored analyses, one after another ----------
  //
  // The images come from the detection log (api/history.php, newest first). Each one stays on screen
  // for ROTATE_MS, then the next one fades in; after the last one the list is reloaded and the
  // rotation starts again from the newest. A single interval drives it, and it only exists while the
  // monitor is the visible view of a visible tab: leaving the view, hiding the tab, pausing or
  // unloading the page clears it.

  const monitor = {
    items: null,          // summaries of the stored analyses, newest first; null until first loaded
    index: 0,             // the slide on screen
    status: 'idle',       // idle | loading | ready | empty | error
    error: null,          // the ApiError behind status 'error'
    paused: false,
    timer: null,          // setInterval id, only while rotating
    progress: null,       // the progress bar's running animation
    token: 0,             // bumped by every slide change and by leaving the view; stale async work stops
    busy: false,          // a slide change is still loading or fading
    focusUid: null,       // set by openAnalysis(): show this record first and hold it there
    details: new Map(),   // uid -> full analysis with its detections
  };

  const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /** Fades a node to the given opacity. The final value is set first, so nothing is left behind if the animation is cut short. */
  function fade(node, to, ms) {
    const from = Number(getComputedStyle(node).opacity);
    node.style.opacity = String(to);
    if (!ms || from === to || reducedMotion() || typeof node.animate !== 'function') return Promise.resolve();
    return node.animate([{ opacity: from }, { opacity: to }], { duration: ms, easing: 'ease-out' }).finished.catch(() => {});
  }

  /** Resolves when the browser has the image, knows it cannot get it, or one rotation period has passed. */
  function preload(src) {
    return new Promise((resolve) => {
      if (!src) { resolve(false); return; }
      const img = new Image();
      const timer = setTimeout(() => done(false), ROTATE_MS);
      function done(ok) { clearTimeout(timer); img.onload = img.onerror = null; resolve(ok); }
      img.onload = () => done(true);
      img.onerror = () => done(false);
      img.src = src;
    });
  }

  async function fetchMonitorItems() {
    const data = await api(`api/history.php?per_page=${MONITOR_SIZE}`);
    const items = (Array.isArray(data.items) ? data.items : []).filter((a) => a && typeof a.uid === 'string' && a.uid !== '');
    for (const uid of monitor.details.keys()) {
      if (!items.some((a) => a.uid === uid)) monitor.details.delete(uid);   // the record left the log
    }
    return items;
  }

  /** The full analysis (with detections) behind a summary. If it cannot be loaded, the summary is shown without them. */
  async function analysisFor(item) {
    if (monitor.details.has(item.uid)) return monitor.details.get(item.uid);
    try {
      const { analysis } = await api(`api/analysis.php?uid=${encodeURIComponent(item.uid)}`);
      monitor.details.set(item.uid, analysis);
      return analysis;
    } catch {
      return { ...item, detections: [], detailsMissing: true };
    }
  }

  async function startMonitor() {
    const focus = monitor.focusUid;
    monitor.focusUid = null;
    monitor.paused = Boolean(focus);             // a record the user picked stays put; a plain visit rotates
    const token = ++monitor.token;
    monitor.busy = false;
    if (focus && (!state.current || state.current.uid !== focus)) { state.current = null; renderViewer(); }
    monitor.status = 'loading';
    restartMonitorTimer();                       // no rotation until the fresh list is in

    let items;
    try {
      items = await fetchMonitorItems();
    } catch (err) {
      if (token !== monitor.token) return;
      monitor.items = [];
      state.current = null;
      renderViewer();
      setMonitorStatus('error', err);
      return;
    }
    if (token !== monitor.token) return;         // the user left, or came back, while the list was loading

    let index = 0;
    if (focus) {
      index = items.findIndex((a) => a.uid === focus);
      if (index < 0) {                           // older than the rotation window: put it first
        try {
          const { analysis } = await api(`api/analysis.php?uid=${encodeURIComponent(focus)}`);
          monitor.details.set(focus, analysis);
          items.unshift(analysis);
        } catch (err) {
          toast(errText(err), 'error');
          monitor.paused = false;
        }
        if (token !== monitor.token) return;
        index = 0;
      }
    }

    monitor.items = items;
    if (!items.length) {
      state.current = null;
      renderViewer();
      setMonitorStatus('empty');
      return;
    }
    monitor.status = 'ready';
    await showSlide(index, { animate: !focus && Boolean(state.current) });
    restartMonitorTimer();
  }

  /** Clears everything that would keep running after the monitor is gone. */
  function stopMonitor() {
    monitor.token += 1;                          // any slide change still in flight stops where it is
    monitor.busy = false;
    if (monitor.timer !== null) { clearInterval(monitor.timer); monitor.timer = null; }
    stopProgress();
    $('stage').style.opacity = '';               // never leave the image half faded
  }

  function setMonitorStatus(status, error = null) {
    monitor.status = status;
    monitor.error = error;
    restartMonitorTimer();
  }

  async function showSlide(index, { animate = true } = {}) {
    const items = monitor.items;
    if (!items || !items.length) return;
    const token = ++monitor.token;
    monitor.index = ((index % items.length) + items.length) % items.length;
    renderMonitor();                             // the counter moves at once
    monitor.busy = true;
    try {
      const analysis = await analysisFor(items[monitor.index]);
      await preload(analysis.images && analysis.images[state.imageMode]);
      if (token !== monitor.token) return;
      const stage = $('stage');
      if (animate && state.current) await fade(stage, 0, FADE_OUT_MS);
      if (token !== monitor.token) return;
      state.current = analysis;
      renderViewer();
      await fade(stage, 1, animate ? FADE_IN_MS : 0);
    } finally {
      if (token === monitor.token) monitor.busy = false;
    }
    if (token === monitor.token) prefetchNext();
  }

  /** Loads the next slide's details and image while the current one is on screen. */
  function prefetchNext() {
    const items = monitor.items;
    if (!items || items.length < 2) return;
    const next = items[(monitor.index + 1) % items.length];
    analysisFor(next).then((a) => preload(a.images && a.images[state.imageMode])).catch(() => {});
  }

  async function tickMonitor() {
    if (monitor.busy || !monitor.items || monitor.items.length < 2) return;
    restartProgress();
    if (monitor.index < monitor.items.length - 1) { showSlide(monitor.index + 1); return; }

    // A full round is done: reload the list so changes in the log show up, then start again from the newest.
    const token = monitor.token;
    let items = monitor.items;
    try { items = await fetchMonitorItems(); } catch { /* keep rotating the list we have */ }
    if (token !== monitor.token) return;         // the user moved on while the list was loading
    monitor.items = items;
    if (!monitor.items.length) {
      state.current = null;
      renderViewer();
      setMonitorStatus('empty');
      return;
    }
    showSlide(0);
    if (monitor.items.length < 2) restartMonitorTimer();   // one image left: nothing to rotate
  }

  /** Starts or stops the interval so that it runs only while it is useful. Never creates a second one. */
  function syncMonitorTimer() {
    const run = state.view === 'monitor' && monitor.status === 'ready' && !monitor.paused
      && monitor.items.length > 1 && document.visibilityState === 'visible';
    if (run && monitor.timer === null) {
      monitor.timer = setInterval(tickMonitor, ROTATE_MS);
      restartProgress();
    } else if (!run && monitor.timer !== null) {
      clearInterval(monitor.timer);
      monitor.timer = null;
      stopProgress();
    }
    renderMonitor();
  }

  /** After a manual change the next automatic one comes a full period later. */
  function restartMonitorTimer() {
    if (monitor.timer !== null) { clearInterval(monitor.timer); monitor.timer = null; }
    stopProgress();
    syncMonitorTimer();
  }

  function restartProgress() {
    stopProgress();
    const bar = $('stageProgress');
    if (reducedMotion() || typeof bar.animate !== 'function') return;
    monitor.progress = bar.animate([{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }], { duration: ROTATE_MS, easing: 'linear' });
  }
  function stopProgress() {
    if (monitor.progress) { monitor.progress.cancel(); monitor.progress = null; }
  }

  function renderMonitor() {
    const items = monitor.items || [];
    const empty = monitor.status === 'empty' || monitor.status === 'error';
    $('monitorEmpty').hidden = !empty;
    if (empty) {
      const failed = monitor.status === 'error';
      $('monitorEmptyTitle').textContent = t(failed ? 'monitor.error.title' : 'monitor.empty.title');
      $('monitorEmptyText').textContent = failed ? errText(monitor.error) : t('monitor.empty.text', { s: ROTATE_MS / 1000 });
      $('monitorRetry').hidden = !failed;
    }
    const many = items.length > 1;
    const rotating = monitor.timer !== null;
    for (const id of ['monitorPrev', 'monitorNext', 'monitorToggle']) $(id).disabled = !many;
    const toggleLabel = t(monitor.paused ? 'monitor.play' : 'monitor.pause');
    $('monitorToggle').dataset.state = monitor.paused ? 'paused' : 'playing';
    $('monitorToggle').setAttribute('aria-label', toggleLabel);
    $('monitorToggle').title = toggleLabel;
    $('monitorCount').textContent = items.length ? `${monitor.index + 1} / ${items.length}` : '';
    $('monitorStatus').textContent = many ? t(monitor.paused ? 'monitor.paused' : 'monitor.auto', { s: ROTATE_MS / 1000 }) : '';
    $('stageProgress').hidden = !rotating;
    // Announce a new slide only when the user changed it; an automatic change every 5 s would be noise.
    $('sceneBanner').setAttribute('aria-live', rotating ? 'off' : 'polite');
  }

  // ---------- viewer & result ----------

  /** Shows one stored analysis on the monitor and holds it there until the user resumes the rotation. */
  function openAnalysis(uid) {
    monitor.focusUid = uid;
    go('monitor');
  }
  function setActive(tag) {
    document.querySelectorAll('[data-tag].is-active').forEach((n) => n.classList.remove('is-active'));
    if (tag) document.querySelectorAll(`[data-tag="${CSS.escape(tag)}"]`).forEach((n) => n.classList.add('is-active'));
  }
  function bindActive(node, tag) {
    node.dataset.tag = tag;
    node.addEventListener('mouseenter', () => setActive(tag)); node.addEventListener('mouseleave', () => setActive(null));
    node.addEventListener('focus', () => setActive(tag)); node.addEventListener('blur', () => setActive(null));
  }

  /** Shows the picture, or a placeholder in its place when it is missing or cannot be loaded. */
  function showStageImage(ok) {
    $('stageImage').hidden = !ok;
    $('stageOverlay').hidden = !ok;              // boxes without their picture mean nothing
    $('stagePh').hidden = ok;
    $('downloadBtn').hidden = !ok;
  }

  function renderViewer() {
    const a = state.current;
    $('viewer').hidden = !a; $('viewerActions').hidden = !a;
    $('resultBody').hidden = !a;
    if (!a) return;
    const detections = a.detections || [];
    const c = a.counts;
    $('sceneBanner').dataset.level = a.level;
    $('sceneSignal').dataset.aspect = ASPECT[a.level];
    $('sceneBannerTitle').textContent = t(`banner.${a.level}.title`);
    $('sceneBannerText').textContent = a.level === 'clear' && !a.rail_detected ? t('banner.clear.noRail')
      : t(`banner.${a.level}.text`, { c: c.critical, w: c.warning, s: c.safe, n: a.persons + a.animals });
    const score = $('sceneBannerScore');
    score.hidden = a.score === null;
    if (a.score !== null) score.replaceChildren(num(String(a.score)), el('small', { text: t('banner.score') }));

    const annotated = state.imageMode === 'annotated';
    const img = $('stageImage');
    const src = (a.images && a.images[state.imageMode]) || '';
    if (!src) { img.removeAttribute('src'); showStageImage(false); }
    else if (img.getAttribute('src') !== src) { showStageImage(true); img.setAttribute('src', src); }
    img.alt = t(annotated ? 'viewer.altAnnotated' : 'viewer.altOriginal');
    $('viewAnnotated').classList.toggle('is-active', annotated); $('viewAnnotated').setAttribute('aria-pressed', String(annotated));
    $('viewOriginal').classList.toggle('is-active', !annotated); $('viewOriginal').setAttribute('aria-pressed', String(!annotated));
    $('downloadBtn').href = src ? `${src}&download=1` : '#';

    const overlay = $('stageOverlay');
    overlay.parentElement.style.setProperty('--ar', String((a.width || 16) / Math.max(1, a.height || 9)));   // keeps a portrait image on one screen
    overlay.setAttribute('viewBox', `0 0 ${a.width || 1} ${a.height || 1}`);
    overlay.replaceChildren(...detections.map((d) => {
      const [x1, y1, x2, y2] = d.bbox;
      const rect = svgEl('rect', { x: x1, y: y1, width: Math.max(1, x2 - x1), height: Math.max(1, y2 - y1), rx: 2 });
      rect.append(svgEl('title', {}, `${d.tag} · ${whoLabel(d)} · ${t(`level.${d.level}`)}`));
      bindActive(rect, d.tag);
      rect.addEventListener('click', () => { const row = document.querySelector(`#detTable tr[data-tag="${CSS.escape(d.tag)}"]`); if (row) row.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); });
      return rect;
    }));

    const fact = (label, value, wide) => el('div', { class: wide ? 'wide' : null }, el('dt', { text: label }), el('dd', {}, value));
    $('facts').replaceChildren(
      fact(t('fact.rail'), el('span', { text: a.rail_detected ? t('fact.railYes') : t('fact.railNo') })),
      fact(t('fact.time'), a.timing_ms.total === null ? '—' : secondsNode(a.timing_ms.total)),
      fact(t('fact.persons'), num(fmtNum(a.persons))),
      fact(t('fact.animals'), num(fmtNum(a.animals))),
      fact(t('fact.when'), el('span', { text: fmtDate(a.created_at) }), true),
      fact(t('fact.analyst'), el('span', { text: a.analyst || '—' }), true),
      fact(t('fact.file'), el('span', { class: 'num', text: a.filename, title: a.filename }), true),
    );

    const alerts = [];
    if (a.detailsMissing) alerts.push(el('li', { class: 'alert' }, dot('unknown'), el('span', { text: t('monitor.detailsMissing') })));
    else if (!detections.length) alerts.push(el('li', { class: 'alert' }, dot('clear'), el('span', { text: t('alert.none') })));
    if (!a.rail_detected) alerts.push(el('li', { class: 'alert' }, dot('unknown'), el('span', { text: t('alert.noRail') })));
    for (const d of detections) {
      const message = d.level === 'unknown' ? t('alert.unknown') : (d.on_track ? t('alert.onTrack') : t(`alert.${d.level}`, { d: fmtDistance(d) }));
      const li = el('li', { class: 'alert', tabindex: '0' }, dot(d.level),
        el('span', {}, el('strong', {}, `${whoLabel(d)} `, el('span', { class: 'num', text: d.tag })), ` — ${message}`));
      bindActive(li, d.tag);
      alerts.push(li);
    }
    $('alerts').replaceChildren(...alerts);

    $('detTable').tBodies[0].replaceChildren(...detections.map((d) => {
      const fill = el('span');
      if (d.score !== null) fill.style.width = `${d.score}%`;
      const meter = d.score === null ? el('span', { text: '—' })
        : el('span', { class: 'meter', 'data-level': d.level }, el('span', { class: 'meter-bar', 'aria-hidden': 'true' }, fill), num(String(d.score)));
      const tr = el('tr', {}, el('td', {}, el('span', { class: 'tagchip', dir: 'ltr', text: d.tag })), el('td', { text: whoLabel(d) }),
        el('td', { class: 'col-num' }, distanceNode(d)), el('td', {}, badge(d.level)), el('td', {}, meter));
      bindActive(tr, d.tag);
      return tr;
    }));
    $('detTable').parentElement.hidden = !detections.length;
    $('detEmpty').hidden = Boolean(detections.length) || Boolean(a.detailsMissing);
  }

  // ---------- detection log ----------

  async function loadLog() {
    try {
      const q = new URLSearchParams({ page: String(state.page), per_page: String(LOG_PAGE_SIZE) });
      if (state.filter) q.set('level', state.filter);
      state.log = await api(`api/history.php?${q}`);
      state.page = state.log.page;
    } catch (err) { if (!state.log && err.code !== 'not_signed_in') toast(errText(err), 'error'); }
    renderLog();
  }
  function setFilter(value) {
    state.filter = value; state.page = 1;
    document.querySelectorAll('#logChips .chip').forEach((chip) => {
      const on = chip.dataset.filter === value;
      chip.classList.toggle('is-active', on);
      chip.setAttribute('aria-pressed', String(on));
    });
  }
  function renderLog() {
    const log = state.log;
    if (!log) return;
    $('logTable').tBodies[0].replaceChildren(...log.items.map((a) => {
      const view = el('button', { class: 'icon-btn', type: 'button', 'aria-label': t('log.view'), title: t('log.view') }, icon('i-eye'));
      const del = can('log.delete') ? el('button', { class: 'icon-btn danger', type: 'button', 'aria-label': t('log.delete'), title: t('log.delete') }, icon('i-trash')) : null;
      const tr = el('tr', {}, el('td', { class: 'col-thumb' }, thumbImg(a, 'thumb')), el('td', { class: 'col-file', text: a.filename, title: a.filename }),
        el('td', { text: fmtDate(a.created_at) }), el('td', {}, badge(a.level)),
        el('td', { text: foundText(a) }), el('td', { text: a.analyst || '—' }),
        el('td', { class: 'col-num' }, a.timing_ms.total === null ? '—' : secondsNode(a.timing_ms.total)), el('td', { class: 'col-actions' }, el('div', {}, view, del)));
      tr.addEventListener('click', () => openAnalysis(a.uid));
      view.addEventListener('click', (e) => { e.stopPropagation(); openAnalysis(a.uid); });
      if (del) del.addEventListener('click', (e) => { e.stopPropagation(); confirmDelete(a.uid); });
      return tr;
    }));
    const empty = log.items.length === 0;
    $('logTable').parentElement.hidden = empty;
    $('logEmpty').hidden = !empty;
    $('logEmpty').textContent = state.filter ? t('log.emptyFiltered') : t('log.empty');
    $('logCount').hidden = empty;
    $('logCount').textContent = t('log.count', { total: fmtNum(log.total) });
    $('pager').hidden = log.pages <= 1;
    $('pageInfo').textContent = t('log.page', { p: log.page, n: log.pages, total: fmtNum(log.total) });
    $('prevPage').disabled = log.page <= 1;
    $('nextPage').disabled = log.page >= log.pages;
    const none = log.total === 0 && !state.filter;
    if ($('clearLogBtn')) $('clearLogBtn').disabled = none;
  }

  // ---------- confirm dialog ----------

  let confirmAction = null;
  function askConfirm(title, text, yes, action) {
    $('confirmTitle').textContent = title; $('confirmText').textContent = text; $('confirmYes').textContent = yes;
    confirmAction = action;
    $('confirmDialog').showModal();
    $('confirmNo').focus();
  }
  function confirmDelete(uid) {
    askConfirm(t('confirm.deleteTitle'), t('confirm.deleteText'), t('confirm.deleteYes'), async () => {
      await api('api/delete.php', { method: 'POST', json: { uid } });
      if (state.current && state.current.uid === uid) state.current = null;
      monitor.details.delete(uid);               // the monitor reloads its list the next time it opens
      toast(t('toast.deleted'));
    });
  }
  function confirmClear() {
    askConfirm(t('confirm.clearTitle'), t('confirm.clearText', { n: fmtNum(state.log ? state.log.total : 0) }), t('confirm.clearYes'), async () => {
      await api('api/delete.php', { method: 'POST', json: { all: true } });
      state.current = null; monitor.details.clear(); setFilter('');
      toast(t('toast.cleared'));
    });
  }
  async function runConfirm() {
    const action = confirmAction;
    confirmAction = null;
    $('confirmDialog').close();
    if (!action) return;
    try { await action(); } catch (err) { toast(errText(err), 'error'); }
    renderViewer();
    await Promise.all([loadStats(), loadRecent(), loadLog(), state.view === 'users' ? loadUsers() : null]);
  }

  // ---------- users (supervisor) ----------

  async function loadUsers() {
    if (!can('users')) return;
    try { state.users = await api('api/users.php'); } catch (err) { if (err.code !== 'not_signed_in') toast(errText(err), 'error'); }
    renderUsers();
  }
  function renderUsers() {
    if (!can('users') || !state.users) return;
    $('usersTable').tBodies[0].replaceChildren(...state.users.users.map((u) => {
      const self = u.id === state.users.me;
      const edit = el('button', { class: 'icon-btn', type: 'button', 'aria-label': t('users.edit'), title: t('users.edit') }, icon('i-edit'));
      const reset = el('button', { class: 'icon-btn', type: 'button', 'aria-label': t('users.reset'), title: t('users.reset') }, icon('i-key'));
      const del = self ? null : el('button', { class: 'icon-btn danger', type: 'button', 'aria-label': t('users.delete'), title: t('users.delete') }, icon('i-trash'));
      edit.addEventListener('click', () => openUserDialog('edit', u));
      reset.addEventListener('click', () => openUserDialog('reset', u));
      if (del) del.addEventListener('click', () => askConfirm(t('confirm.userTitle', { name: u.full_name }), t('confirm.userText'), t('confirm.deleteYes'), async () => {
        await api('api/users.php', { method: 'POST', json: { action: 'delete', id: u.id } });
        toast(t('toast.userDeleted'));
      }));
      return el('tr', {}, el('td', {}, u.full_name, self ? el('span', { class: 'muted', text: ` (${t('users.you')})` }) : null),
        el('td', {}, num(u.username)), el('td', {}, badge('role', t(`role.${u.role}`))),
        el('td', {}, badge(u.active ? 'safe' : 'off', t(u.active ? 'users.enabled' : 'users.disabled'))),
        el('td', { text: u.last_login_at ? fmtDate(u.last_login_at) : t('users.never') }), el('td', { class: 'col-actions' }, el('div', {}, edit, reset, del)));
    }));
  }

  let userDialogMode = null;
  let userDialogTarget = null;
  function openUserDialog(mode, user) {
    userDialogMode = mode; userDialogTarget = user || null;
    $('userDialogTitle').textContent = mode === 'create' ? t('users.add') : (mode === 'edit' ? t('users.editTitle', { name: user.full_name }) : t('users.resetTitle', { name: user.full_name }));
    $('ufNameField').hidden = mode === 'reset';
    $('ufUsernameField').hidden = mode !== 'create';
    $('ufRoleField').hidden = mode === 'reset';
    $('ufPasswordField').hidden = mode === 'edit';
    $('ufActiveField').hidden = mode !== 'edit';
    $('ufName').value = user ? user.full_name : '';
    $('ufUsername').value = '';
    $('ufRole').value = user ? user.role : 'employee';
    $('ufPassword').value = '';
    $('ufActive').checked = user ? user.active : true;
    $('userFormError').hidden = true;
    $('userDialog').showModal();
    (mode === 'reset' ? $('ufPassword') : $('ufName')).focus();
  }
  async function submitUser(event) {
    event.preventDefault();
    const payload = { action: userDialogMode === 'reset' ? 'reset_password' : (userDialogMode === 'edit' ? 'update' : 'create') };
    if (userDialogTarget) payload.id = userDialogTarget.id;
    if (userDialogMode !== 'reset') { payload.full_name = $('ufName').value.trim(); payload.role = $('ufRole').value; }
    if (userDialogMode === 'create') payload.username = $('ufUsername').value.trim().toLowerCase();
    if (userDialogMode !== 'edit') payload.password = $('ufPassword').value;
    if (userDialogMode === 'edit') payload.active = $('ufActive').checked;
    $('userFormSave').disabled = true;
    try {
      state.users = await api('api/users.php', { method: 'POST', json: payload });
      $('userDialog').close();
      toast(t(userDialogMode === 'reset' ? 'toast.passwordReset' : 'toast.userSaved'));
      renderUsers();
    } catch (err) {
      $('userFormError').textContent = errText(err);
      $('userFormError').hidden = false;
    } finally { $('userFormSave').disabled = false; }
  }

  // ---------- settings (supervisor) ----------

  const FIELDS = { gauge_m: ['setGauge', 'errGauge'], critical_m: ['setCritical', 'errCritical'], warning_m: ['setWarning', 'errWarning'] };

  async function loadSettings() {
    if (!can('settings')) return;
    try {
      const data = await api('api/settings.php');
      state.limits = data.limits;
      fillSettings(data.settings);
    } catch (err) { if (err.code !== 'not_signed_in') toast(errText(err), 'error'); }
  }
  function fillSettings(s) {
    $('setGauge').value = s.gauge_m; $('setCritical').value = s.critical_m; $('setWarning').value = s.warning_m;
    $('setConfidence').value = s.confidence; $('confidenceOut').textContent = `${Math.round(s.confidence * 100)}%`;
    $('setAccuracy').checked = s.high_accuracy; $('setAnimals').checked = s.detect_animals;
    clearFieldErrors();
    renderXsec();
  }
  function clearFieldErrors() {
    for (const [input, error] of Object.values(FIELDS)) { $(input).classList.remove('is-invalid'); $(input).removeAttribute('aria-invalid'); $(error).hidden = true; }
  }
  function fieldError(key, message) {
    const [input, error] = FIELDS[key];
    $(input).classList.add('is-invalid'); $(input).setAttribute('aria-invalid', 'true'); $(input).setAttribute('aria-describedby', error);
    $(error).textContent = message; $(error).hidden = false;
  }
  function readSettings() {
    clearFieldErrors();
    const values = {};
    let firstBad = null;
    for (const key of Object.keys(FIELDS)) {
      const input = $(FIELDS[key][0]);
      const value = Number(input.value);
      const { min, max } = state.limits[key];
      if (input.value.trim() === '' || !Number.isFinite(value) || value < min || value > max) { fieldError(key, t('val.range', { min, max })); firstBad = firstBad || input; }
      values[key] = value;
    }
    if (!firstBad && values.warning_m <= values.critical_m) { fieldError('warning_m', t('val.order')); firstBad = $('setWarning'); }
    if (firstBad) { firstBad.focus(); return null; }
    values.confidence = Number($('setConfidence').value);
    values.high_accuracy = $('setAccuracy').checked;
    values.detect_animals = $('setAnimals').checked;
    return values;
  }
  async function saveSettings(payload, doneKey) {
    $('settingsSave').disabled = true;
    try {
      fillSettings((await api('api/settings.php', { method: 'POST', json: payload })).settings);
      toast(t(doneKey));
    } catch (err) { toast(errText(err), 'error'); } finally { $('settingsSave').disabled = false; }
  }

  /** Plan view of the track: the rails, the critical band and the caution band, drawn to scale. */
  function renderXsec() {
    const svg = $('xsec');
    if (!svg) return;
    const g = Number($('setGauge').value), c = Number($('setCritical').value), w = Number($('setWarning').value);
    svg.replaceChildren();
    if (!(g > 0 && c > 0 && w > c)) { $('xsecDesc').textContent = t('xsec.invalid'); return; }
    const W = 560, top = 34, bottom = 196, cx = W / 2;
    const ppm = (W - 40) / (g + 2 * w + 1.2);          // pixels per metre, with a little safe ground on both sides
    const railL = cx - (g / 2) * ppm, railR = cx + (g / 2) * ppm;
    const band = (x0, x1, cls) => svg.append(svgEl('rect', { class: cls, x: Math.min(x0, x1), y: top, width: Math.abs(x1 - x0), height: bottom - top }));
    band(railL - w * ppm, railL - c * ppm, 'xs-warn'); band(railR + c * ppm, railR + w * ppm, 'xs-warn');
    band(railL - c * ppm, railL, 'xs-crit'); band(railR, railR + c * ppm, 'xs-crit');
    band(railL, railR, 'xs-track');
    for (let y = top + 8; y < bottom - 4; y += 16) svg.append(svgEl('rect', { class: 'xs-sleeper', x: railL - 0.18 * g * ppm, y, width: (g * 1.36) * ppm, height: 5 }));
    for (const x of [railL, railR]) svg.append(svgEl('rect', { class: 'xs-rail', x: x - 2, y: top, width: 4, height: bottom - top }));
    const label = (x, y, text, anchor = 'middle') => svg.append(svgEl('text', { x, y, 'text-anchor': anchor }, text));
    const dim = (x0, x1, y, text) => {
      svg.append(svgEl('line', { class: 'dim', x1: x0, x2: x1, y1: y, y2: y }), svgEl('line', { class: 'dim', x1: x0, x2: x0, y1: y - 4, y2: y + 4 }), svgEl('line', { class: 'dim', x1: x1, x2: x1, y1: y - 4, y2: y + 4 }));
      label((x0 + x1) / 2, y + 16, text);
    };
    const m = t('unit.m');
    label(cx, 22, `${t('xsec.gauge')} ${g} ${m}`);
    dim(railR, railR + c * ppm, bottom + 12, `${c} ${m}`);
    dim(railR, railR + w * ppm, bottom + 36, `${w} ${m}`);
    label(railL - (c / 2) * ppm, top + 22, t('level.critical'));
    label(railL - ((c + w) / 2) * ppm, top + 46, t('level.warning'));
    label(Math.max(34, railL - w * ppm - 20), bottom - 10, t('level.safe'));
    $('xsecDesc').textContent = t('xsec.note', { c, w, g });
  }

  // ---------- account ----------

  async function submitPassword(event) {
    event.preventDefault();
    $('passwordError').hidden = true;
    try {
      await api('api/password.php', { method: 'POST', json: { current: $('pwCurrent').value, new: $('pwNew').value } });
      $('passwordDialog').close();
      toast(t('toast.passwordChanged'));
    } catch (err) {
      $('passwordError').textContent = errText(err);
      $('passwordError').hidden = false;
    }
  }
  async function logout() {
    try { await api('api/login.php', { method: 'POST', json: { logout: true } }); } catch { /* leave anyway */ }
    window.location.href = 'login.php';
  }

  // ---------- events ----------

  function bindEvents() {
    $('langBtn').addEventListener('click', () => {
      state.lang = state.lang === 'ar' ? 'en' : 'ar';
      try { localStorage.setItem('rg.lang', state.lang); } catch { /* ignore */ }
      applyLang();
    });
    $('themeBtn').addEventListener('click', () => { window.SripsTheme.toggle(); renderChart(); });
    const openLatest = () => { const uid = $('hero').dataset.uid; if (uid) openAnalysis(uid); };
    $('heroOpen').addEventListener('click', openLatest);
    $('heroDetails').addEventListener('click', openLatest);
    window.addEventListener('hashchange', () => setView(window.location.hash.slice(1)));
    document.querySelectorAll('[data-goto]').forEach((b) => b.addEventListener('click', () => go(b.dataset.goto)));

    $('monitorPrev').addEventListener('click', () => { showSlide(monitor.index - 1); restartMonitorTimer(); });
    $('monitorNext').addEventListener('click', () => { showSlide(monitor.index + 1); restartMonitorTimer(); });
    $('monitorToggle').addEventListener('click', () => { monitor.paused = !monitor.paused; restartMonitorTimer(); });
    $('monitorRetry').addEventListener('click', () => startMonitor());
    $('stageImage').addEventListener('load', () => showStageImage(true));
    $('stageImage').addEventListener('error', () => { if ($('stageImage').getAttribute('src')) showStageImage(false); });
    // A hidden tab rotates nothing; the page going away (or into the back/forward cache) stops everything.
    document.addEventListener('visibilitychange', syncMonitorTimer);
    window.addEventListener('pagehide', stopMonitor);
    window.addEventListener('pageshow', (e) => { if (e.persisted && state.view === 'monitor') startMonitor(); });

    $('viewAnnotated').addEventListener('click', () => { state.imageMode = 'annotated'; renderViewer(); });
    $('viewOriginal').addEventListener('click', () => { state.imageMode = 'original'; renderViewer(); });

    document.querySelectorAll('#logChips .chip').forEach((chip) => chip.addEventListener('click', () => { setFilter(chip.dataset.filter); loadLog(); }));
    $('prevPage').addEventListener('click', () => { state.page -= 1; loadLog(); });
    $('nextPage').addEventListener('click', () => { state.page += 1; loadLog(); });
    if ($('clearLogBtn')) $('clearLogBtn').addEventListener('click', confirmClear);

    $('confirmYes').addEventListener('click', runConfirm);
    $('confirmNo').addEventListener('click', () => { confirmAction = null; $('confirmDialog').close(); });
    document.querySelectorAll('dialog').forEach((d) => {
      d.addEventListener('click', (e) => { if (e.target === d) d.close(); });
      d.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', () => d.close()));
    });

    if (can('users')) {
      $('addUserBtn').addEventListener('click', () => openUserDialog('create'));
      $('userForm').addEventListener('submit', submitUser);
    }
    if (can('settings')) {
      for (const id of ['setGauge', 'setCritical', 'setWarning']) $(id).addEventListener('input', renderXsec);
      $('setConfidence').addEventListener('input', (e) => { $('confidenceOut').textContent = `${Math.round(e.target.value * 100)}%`; });
      document.querySelectorAll('[data-gauge]').forEach((b) => b.addEventListener('click', () => { $('setGauge').value = b.dataset.gauge; renderXsec(); }));
      $('settingsReset').addEventListener('click', () => saveSettings({ reset: true }, 'settings.resetDone'));
      $('settingsForm').addEventListener('submit', (e) => { e.preventDefault(); const values = readSettings(); if (values) saveSettings(values, 'settings.saved'); });
    }

    $('passwordBtn').addEventListener('click', () => { $('pwCurrent').value = ''; $('pwNew').value = ''; $('passwordError').hidden = true; $('passwordDialog').showModal(); $('pwCurrent').focus(); });
    $('passwordForm').addEventListener('submit', submitPassword);
    $('logoutBtn').addEventListener('click', logout);

    let resizeTimer = null;
    new ResizeObserver(() => { clearTimeout(resizeTimer); resizeTimer = setTimeout(renderChart, 120); }).observe($('chart').parentElement);
  }

  // ---------- start ----------

  bindEvents();
  applyLang();
  setView(window.location.hash.slice(1) || 'overview');
  setInterval(tick, 20000);
})();
