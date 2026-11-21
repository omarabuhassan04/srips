<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
send_security_headers();
header('Cache-Control: no-store');
$user = require_page_user();
$csrf = csrf_token();
session_write_close();
$v = '5.1.0';
$boot = json_encode([
    'id' => $user['id'], 'username' => $user['username'], 'name' => $user['full_name'],
    'role' => $user['role'], 'permissions' => $user['permissions'],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$can = static fn (string $p): bool => in_array($p, $user['permissions'], true);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="color-scheme" content="light dark">
  <title>SRIPS</title>
  <script src="assets/js/theme.js?v=<?= $v ?>"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css?v=<?= $v ?>">
  <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
</head>
<body data-view="overview" data-user="<?= htmlspecialchars((string) $boot, ENT_QUOTES, 'UTF-8') ?>">

<svg class="sprite" aria-hidden="true" focusable="false">
  <symbol id="i-image" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></symbol>
  <symbol id="i-nav-overview" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></symbol>
  <symbol id="i-nav-monitor" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/></symbol>
  <symbol id="i-nav-log" viewBox="0 0 24 24"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></symbol>
  <symbol id="i-nav-users" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></symbol>
  <symbol id="i-nav-settings" viewBox="0 0 24 24"><path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/></symbol>
  <symbol id="i-play" viewBox="0 0 24 24"><path d="M7 4.5v15l12-7.5z"/></symbol>
  <symbol id="i-pause" viewBox="0 0 24 24"><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/></symbol>
  <symbol id="i-download" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></symbol>
  <symbol id="i-trash" viewBox="0 0 24 24"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M10 11v6M14 11v6"/></symbol>
  <symbol id="i-eye" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></symbol>
  <symbol id="i-x" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></symbol>
  <symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
  <symbol id="i-chevron" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></symbol>
  <symbol id="i-edit" viewBox="0 0 24 24"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></symbol>
  <symbol id="i-key" viewBox="0 0 24 24"><circle cx="7.5" cy="15.5" r="4.5"/><path d="m10.7 12.3 9.3-9.3M17 6l3 3M14 9l2 2"/></symbol>
  <symbol id="i-logout" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></symbol>
  <symbol id="i-moon" viewBox="0 0 24 24"><path d="M20.5 14.2A8.5 8.5 0 0 1 9.8 3.5a8.5 8.5 0 1 0 10.7 10.7z"/></symbol>
  <symbol id="i-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M4.9 19.1l1.8-1.8M17.3 6.7l1.8-1.8"/></symbol>
</svg>

<header class="topbar">
  <div class="topbar-in">
    <a class="brand" href="#overview">
      <svg class="mark" viewBox="0 0 40 40" aria-hidden="true">
        <rect width="40" height="40" rx="9"/>
        <path d="M14 7 10 33M26 7l4 26M13.2 13h13.6M12.3 19.5h15.4M11.4 26h17.2"/>
      </svg>
      <span>
        <span class="brand-name">SRIPS</span>
        <span class="brand-sub" data-i18n="brand.short">حماية وأمن السكك الحديدية</span>
      </span>
    </a>

    <nav class="nav" id="lineNav" data-i18n-aria="nav.label" aria-label="الصفحات">
      <a class="stop" href="#overview" data-view="overview"><svg class="icon" aria-hidden="true"><use href="#i-nav-overview"/></svg><span data-i18n="nav.overview">لوحة المتابعة</span></a>
      <a class="stop" href="#monitor" data-view="monitor"><svg class="icon" aria-hidden="true"><use href="#i-nav-monitor"/></svg><span data-i18n="nav.monitor">شاشة المراقبة</span></a>
      <a class="stop" href="#log" data-view="log"><svg class="icon" aria-hidden="true"><use href="#i-nav-log"/></svg><span data-i18n="nav.log">سجل الكشف</span></a>
<?php if ($can('users')): ?>
      <a class="stop" href="#users" data-view="users"><svg class="icon" aria-hidden="true"><use href="#i-nav-users"/></svg><span data-i18n="nav.users">المستخدمون</span></a>
<?php endif; ?>
<?php if ($can('settings')): ?>
      <a class="stop" href="#settings" data-view="settings"><svg class="icon" aria-hidden="true"><use href="#i-nav-settings"/></svg><span data-i18n="nav.settings">الإعدادات</span></a>
<?php endif; ?>
    </nav>

    <div class="topbar-end">
      <button class="icon-btn theme-btn" id="themeBtn" type="button" data-i18n-aria="theme.toggle" aria-label="تبديل المظهر الفاتح والداكن">
        <svg class="icon i-moon" aria-hidden="true"><use href="#i-moon"/></svg>
        <svg class="icon i-sun" aria-hidden="true"><use href="#i-sun"/></svg>
      </button>
      <button id="langBtn" class="btn btn-ghost" type="button">English</button>
      <span class="sep" aria-hidden="true"></span>
      <div class="user">
        <span class="avatar" id="userAvatar" aria-hidden="true"></span>
        <span class="user-text">
          <span class="user-name" id="userName"></span>
          <span class="user-role" id="userRole"></span>
        </span>
        <button class="icon-btn" id="passwordBtn" type="button" data-i18n-aria="account.password" aria-label="تغيير كلمة المرور"><svg class="icon" aria-hidden="true"><use href="#i-key"/></svg></button>
        <button class="icon-btn" id="logoutBtn" type="button" data-i18n-aria="account.logout" aria-label="تسجيل الخروج"><svg class="icon icon-dir" aria-hidden="true"><use href="#i-logout"/></svg></button>
      </div>
    </div>
  </div>
</header>

<section class="band" aria-labelledby="viewTitle">
  <div class="band-in">
    <div>
      <p class="band-kicker" id="clock"></p>
      <h1 id="viewTitle"></h1>
    </div>
  </div>
</section>

<main class="page">

  <!-- ===== Overview ===== -->
  <section class="view" id="view-overview" hidden>
    <div class="kpis">
      <div class="kpi"><p class="kpi-label" data-i18n="kpi.analyses">الصور المحلَّلة</p><p class="kpi-value" id="kpiAnalyses">—</p><p class="kpi-sub" id="kpiAnalysesSub"></p></div>
      <div class="kpi" data-level="critical"><p class="kpi-label"><span class="dot" data-level="critical" aria-hidden="true"></span><span data-i18n="kpi.critical">إنذارات حرجة</span></p><p class="kpi-value" id="kpiCritical">—</p><p class="kpi-sub" id="kpiCriticalSub"></p></div>
      <div class="kpi" data-level="warning"><p class="kpi-label"><span class="dot" data-level="warning" aria-hidden="true"></span><span data-i18n="kpi.warning">تحذيرات</span></p><p class="kpi-value" id="kpiWarning">—</p><p class="kpi-sub" id="kpiWarningSub"></p></div>
      <div class="kpi"><p class="kpi-label" data-i18n="kpi.avg">متوسط زمن التحليل</p><p class="kpi-value" id="kpiAvg">—</p><p class="kpi-sub" id="kpiAvgSub"></p></div>
    </div>

    <article class="panel latest" id="hero" data-level="none">
      <button class="latest-media" id="heroOpen" type="button" data-i18n-aria="hero.open" aria-label="فتح آخر تحليل">
        <span class="ph" id="heroPh" aria-hidden="true"><svg class="icon"><use href="#i-image"/></svg></span>
        <img id="heroImage" alt="" hidden>
      </button>
      <div class="latest-body">
        <p class="latest-kicker"><span class="signal" id="heroSignal" data-aspect="amber-flash" aria-hidden="true"></span><span data-i18n="hero.kicker">آخر تحليل</span></p>
        <p class="latest-title" id="heroTitle"></p>
        <p class="latest-text" id="heroText"></p>
        <dl class="latest-facts" id="heroFacts"></dl>
        <div class="latest-actions">
          <button class="btn btn-primary" id="heroDetails" type="button" hidden data-i18n="hero.details">عرض التفاصيل</button>
        </div>
      </div>
    </article>

    <div class="cols cols-7-5 cols-stretch">
      <div class="panel">
        <header class="panel-head">
          <h2 data-i18n="chart.title">الصور المحلَّلة في آخر 7 أيام</h2>
          <ul class="chart-legend" id="chartLegend"></ul>
        </header>
        <div class="chart-wrap" dir="ltr">
          <svg id="chart" role="img" aria-labelledby="chartDesc"></svg>
          <p id="chartDesc" class="sr-only"></p>
          <div id="chartTip" class="tip" hidden></div>
        </div>
      </div>
      <div class="panel panel-col">
        <header class="panel-head"><h2 data-i18n="feed.title">آخر الإنذارات</h2></header>
        <ul class="feed" id="feed"></ul>
        <p id="feedEmpty" class="muted small" hidden data-i18n="feed.empty">لا إنذارات حرجة ولا تحذيرات في آخر التحليلات.</p>
        <footer class="panel-foot"><button class="link" type="button" data-goto="log" data-i18n="feed.all">فتح سجل الكشف</button></footer>
      </div>
    </div>

    <div class="panel">
      <header class="panel-head">
        <h2 data-i18n="corridor.title">آخر التحليلات</h2>
        <button class="link" type="button" data-goto="log" data-i18n="common.viewAll">عرض الكل</button>
      </header>
      <div class="shots" id="shots"></div>
      <p id="shotsEmpty" class="muted small" hidden data-i18n="corridor.empty">لا تحليلات بعد. كل صورة تحلّلها تظهر هنا.</p>
    </div>
  </section>

  <!-- ===== Monitor: the stored analyses, shown one after another ===== -->
  <section class="view" id="view-monitor" hidden>
    <div id="monitorEmpty" class="panel monitor-empty" hidden>
      <span class="monitor-empty-icon" aria-hidden="true"><svg class="icon"><use href="#i-image"/></svg></span>
      <p class="monitor-empty-title" id="monitorEmptyTitle"></p>
      <p class="monitor-empty-text" id="monitorEmptyText"></p>
      <button class="btn btn-ghost" id="monitorRetry" type="button" hidden data-i18n="monitor.retry">إعادة المحاولة</button>
    </div>

    <div id="viewer" class="viewer" hidden>
      <div id="sceneBanner" class="banner" aria-live="off">
        <span class="signal" id="sceneSignal" aria-hidden="true"></span>
        <div class="banner-main">
          <p class="banner-title" id="sceneBannerTitle"></p>
          <p class="banner-text" id="sceneBannerText"></p>
        </div>
        <p class="banner-score" id="sceneBannerScore" hidden></p>
        <div class="panel-actions" id="viewerActions" hidden>
          <div class="segmented" role="group" data-i18n-aria="viewer.viewMode" aria-label="وضع العرض">
            <button type="button" class="seg is-active" id="viewAnnotated" aria-pressed="true" data-i18n="viewer.annotated">مع التحليل</button>
            <button type="button" class="seg" id="viewOriginal" aria-pressed="false" data-i18n="viewer.original">الأصلية</button>
          </div>
          <a class="btn btn-ghost" id="downloadBtn" href="#" download><svg class="icon" aria-hidden="true"><use href="#i-download"/></svg><span data-i18n="viewer.download">تنزيل</span></a>
        </div>
      </div>

      <div class="panel stage-panel">
        <div class="stage" id="stage" dir="ltr">
          <img id="stageImage" alt="">
          <svg id="stageOverlay" class="stage-overlay" preserveAspectRatio="none" aria-hidden="true"></svg>
          <div class="stage-ph" id="stagePh" hidden>
            <svg class="icon" aria-hidden="true"><use href="#i-image"/></svg>
            <span data-i18n="monitor.missing">الصورة غير متاحة</span>
          </div>
          <span class="stage-progress" id="stageProgress" aria-hidden="true" hidden></span>
        </div>
        <div class="monitor-bar" role="group" data-i18n-aria="monitor.controls" aria-label="التحكم في عرض الصور">
          <button class="icon-btn" id="monitorPrev" type="button" data-i18n-aria="monitor.prev" aria-label="الصورة السابقة"><svg class="icon icon-flip" aria-hidden="true"><use href="#i-chevron"/></svg></button>
          <button class="icon-btn" id="monitorToggle" type="button" data-state="playing" aria-label="إيقاف التبديل التلقائي">
            <svg class="icon i-pause" aria-hidden="true"><use href="#i-pause"/></svg>
            <svg class="icon i-play" aria-hidden="true"><use href="#i-play"/></svg>
          </button>
          <button class="icon-btn" id="monitorNext" type="button" data-i18n-aria="monitor.next" aria-label="الصورة التالية"><svg class="icon icon-dir" aria-hidden="true"><use href="#i-chevron"/></svg></button>
          <span class="monitor-count num" id="monitorCount"></span>
          <span class="monitor-status" id="monitorStatus"></span>
        </div>
        <ul class="legend" data-i18n-aria="legend.title" aria-label="مفتاح الصورة">
          <li><span class="swatch swatch-track" aria-hidden="true"></span><span data-i18n="legend.track">السكة والمنطقة الحرجة</span></li>
          <li><span class="swatch swatch-warning" aria-hidden="true"></span><span data-i18n="legend.warning">منطقة الحذر</span></li>
          <li><span class="tagchip" dir="ltr">P1</span><span data-i18n="legend.person">شخص، مرتّبون من الأخطر</span></li>
          <li><span class="tagchip" dir="ltr">A1</span><span data-i18n="legend.animal">حيوان</span></li>
          <li><span class="tagchip" dir="ltr">0.8 m</span><span data-i18n="legend.distance">المسافة إلى أقرب قضيب</span></li>
        </ul>
      </div>

      <aside class="panel" id="resultBody" aria-labelledby="resultTitle" hidden>
        <h2 class="sub-title" id="resultTitle" data-i18n="result.title">نتيجة التحليل</h2>
        <dl class="facts" id="facts"></dl>
        <h3 class="sub-title" data-i18n="alerts.title">التنبيهات</h3>
        <ul id="alerts" class="alerts"></ul>
      </aside>

      <div class="panel det-panel">
        <header class="panel-head"><h2 data-i18n="det.title">تفاصيل المكتشَفات</h2></header>
        <div class="table-wrap">
          <table class="table" id="detTable">
            <thead><tr>
              <th scope="col" data-i18n="det.id">الرمز</th>
              <th scope="col" data-i18n="det.type">النوع</th>
              <th scope="col" class="col-num" data-i18n="det.distance">المسافة</th>
              <th scope="col" data-i18n="det.level">الحالة</th>
              <th scope="col" data-i18n="det.risk">الخطر</th>
            </tr></thead>
            <tbody></tbody>
          </table>
        </div>
        <p id="detEmpty" class="muted small" hidden data-i18n="det.empty">لا توجد مكتشَفات في هذه الصورة.</p>
      </div>
    </div>
  </section>

  <!-- ===== Log ===== -->
  <section class="view" id="view-log" hidden>
    <div class="panel">
      <div class="toolbar">
        <div class="chips" id="logChips" role="group" data-i18n-aria="log.filter" aria-label="الحالة">
          <button type="button" class="chip is-active" data-filter="" aria-pressed="true"><span data-i18n="log.all">الكل</span></button>
          <button type="button" class="chip" data-filter="critical" aria-pressed="false"><span class="dot" data-level="critical" aria-hidden="true"></span><span data-i18n="level.critical">خطر حرج</span></button>
          <button type="button" class="chip" data-filter="warning" aria-pressed="false"><span class="dot" data-level="warning" aria-hidden="true"></span><span data-i18n="level.warning">تحذير</span></button>
          <button type="button" class="chip" data-filter="safe" aria-pressed="false"><span class="dot" data-level="safe" aria-hidden="true"></span><span data-i18n="level.safe">آمن</span></button>
          <button type="button" class="chip" data-filter="clear" aria-pressed="false"><span class="dot" data-level="clear" aria-hidden="true"></span><span data-i18n="level.clear">لا خطر</span></button>
          <button type="button" class="chip" data-filter="unknown" aria-pressed="false"><span class="dot" data-level="unknown" aria-hidden="true"></span><span data-i18n="level.unknown">غير محدد</span></button>
        </div>
        <div class="panel-actions">
<?php if ($can('log.delete')): ?>
          <button class="btn btn-danger-ghost" id="clearLogBtn" type="button"><svg class="icon" aria-hidden="true"><use href="#i-trash"/></svg><span data-i18n="log.clear">مسح السجل</span></button>
<?php endif; ?>
        </div>
      </div>
      <p class="count-line" id="logCount"></p>
      <div class="table-wrap">
        <table class="table table-click" id="logTable">
          <thead><tr>
            <th scope="col" class="col-thumb"><span class="sr-only" data-i18n="log.image">الصورة</span></th>
            <th scope="col" data-i18n="log.file">الملف</th>
            <th scope="col" data-i18n="log.time">الوقت</th>
            <th scope="col" data-i18n="log.status">الحالة</th>
            <th scope="col" data-i18n="log.found">المكتشَفات</th>
            <th scope="col" data-i18n="log.analyst">المحلِّل</th>
            <th scope="col" class="col-num" data-i18n="log.duration">الزمن</th>
            <th scope="col"><span class="sr-only" data-i18n="log.actions">إجراءات</span></th>
          </tr></thead>
          <tbody></tbody>
        </table>
      </div>
      <p id="logEmpty" class="empty-row muted" hidden></p>
      <footer class="pager" id="pager" hidden>
        <button class="btn btn-ghost" id="prevPage" type="button"><svg class="icon icon-flip" aria-hidden="true"><use href="#i-chevron"/></svg><span data-i18n="log.prev">السابق</span></button>
        <span id="pageInfo" class="muted small"></span>
        <button class="btn btn-ghost" id="nextPage" type="button"><span data-i18n="log.next">التالي</span><svg class="icon icon-dir" aria-hidden="true"><use href="#i-chevron"/></svg></button>
      </footer>
    </div>
  </section>

<?php if ($can('users')): ?>
  <!-- ===== Users ===== -->
  <section class="view" id="view-users" hidden>
    <div class="panel">
      <header class="panel-head">
        <h2 data-i18n="users.accounts">الحسابات</h2>
        <button class="btn btn-primary" id="addUserBtn" type="button"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg><span data-i18n="users.add">إضافة حساب</span></button>
      </header>
      <div class="table-wrap">
        <table class="table" id="usersTable">
          <thead><tr>
            <th scope="col" data-i18n="users.name">الاسم</th>
            <th scope="col" data-i18n="users.username">اسم المستخدم</th>
            <th scope="col" data-i18n="users.role">الدور</th>
            <th scope="col" data-i18n="users.state">الحالة</th>
            <th scope="col" data-i18n="users.lastLogin">آخر دخول</th>
            <th scope="col"><span class="sr-only" data-i18n="log.actions">إجراءات</span></th>
          </tr></thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($can('settings')): ?>
  <!-- ===== Settings ===== -->
  <section class="view" id="view-settings" hidden>
    <div class="cols cols-7-5">
      <form class="panel settings-form" id="settingsForm" novalidate>
        <section class="form-sec">
          <h2 data-i18n="settings.secGauge">قياس السكة</h2>
          <div class="field">
            <label for="setGauge" data-i18n="settings.gauge">عرض السكة (المسافة بين القضيبين) بالمتر</label>
            <div class="input-row">
              <input type="number" id="setGauge" name="gauge_m" step="0.001" inputmode="decimal" dir="ltr" required>
              <button type="button" class="btn btn-ghost" data-gauge="1.435" data-i18n="settings.gaugeStd">قياسي 1.435</button>
              <button type="button" class="btn btn-ghost" data-gauge="1.05" data-i18n="settings.gaugeHejaz">الحجاز 1.05</button>
            </div>
            <p class="field-help" data-i18n="settings.gaugeHelp">يُستخدم عرض السكة مسطرةً لتحويل البكسلات إلى أمتار، فاضبطه حسب الخط المصوَّر.</p>
            <p class="field-error" id="errGauge" hidden></p>
          </div>
        </section>
        <section class="form-sec">
          <h2 data-i18n="settings.secLimits">حدود الخطر</h2>
          <div class="field-grid">
            <div class="field">
              <label for="setCritical" data-i18n="settings.critical">حد الخطر الحرج (متر)</label>
              <input type="number" id="setCritical" name="critical_m" step="0.05" inputmode="decimal" dir="ltr" required>
              <p class="field-error" id="errCritical" hidden></p>
            </div>
            <div class="field">
              <label for="setWarning" data-i18n="settings.warning">حد التحذير (متر)</label>
              <input type="number" id="setWarning" name="warning_m" step="0.05" inputmode="decimal" dir="ltr" required>
              <p class="field-error" id="errWarning" hidden></p>
            </div>
          </div>
        </section>
        <section class="form-sec">
          <h2 data-i18n="settings.secDetect">الكشف</h2>
          <div class="field">
            <label for="setConfidence"><span data-i18n="settings.confidence">أدنى ثقة لقبول الكشف</span> <output id="confidenceOut" for="setConfidence" dir="ltr"></output></label>
            <input type="range" id="setConfidence" name="confidence" min="0.05" max="0.95" step="0.05">
            <p class="field-help" data-i18n="settings.confidenceHelp">قيمة أقل تكشف أشخاصاً أبعد لكنها تزيد الإنذارات الخاطئة.</p>
          </div>
          <label class="switch">
            <input type="checkbox" id="setAccuracy" name="high_accuracy"><span class="switch-track" aria-hidden="true"></span>
            <span class="switch-text"><span data-i18n="settings.accuracy">وضع الدقة العالية</span><small data-i18n="settings.accuracyHelp">يقطّع الصورة لكشف الأشخاص البعيدين. أدق لكنه أبطأ بنحو 3 مرات.</small></span>
          </label>
          <label class="switch">
            <input type="checkbox" id="setAnimals" name="detect_animals"><span class="switch-track" aria-hidden="true"></span>
            <span class="switch-text"><span data-i18n="settings.animals">كشف الحيوانات</span><small data-i18n="settings.animalsHelp">خيول، أبقار، أغنام، كلاب وغيرها قرب السكة.</small></span>
          </label>
        </section>
        <div class="settings-actions">
          <button type="submit" class="btn btn-primary" id="settingsSave" data-i18n="common.save">حفظ</button>
          <button type="button" class="btn btn-ghost" id="settingsReset" data-i18n="settings.reset">استعادة الافتراضي</button>
        </div>
      </form>

      <div class="panel sticky">
        <header class="panel-head"><h2 data-i18n="xsec.title">مقطع السكة ومناطق الخطر</h2></header>
        <svg class="xsec" id="xsec" viewBox="0 0 560 250" role="img" aria-labelledby="xsecDesc"></svg>
        <p class="xsec-note" id="xsecDesc"></p>
      </div>
    </div>
  </section>
<?php endif; ?>

</main>


<?php if ($can('users')): ?>
<dialog id="userDialog" class="dialog" aria-labelledby="userDialogTitle">
  <form id="userForm" novalidate>
    <header class="dialog-head">
      <h2 id="userDialogTitle"></h2>
      <button type="button" class="icon-btn" data-close data-i18n-aria="common.close" aria-label="إغلاق"><svg class="icon" aria-hidden="true"><use href="#i-x"/></svg></button>
    </header>
    <div class="dialog-body">
      <div class="field" id="ufNameField"><label for="ufName" data-i18n="users.name">الاسم</label><input type="text" id="ufName" maxlength="60" autocomplete="off"></div>
      <div class="field" id="ufUsernameField"><label for="ufUsername" data-i18n="users.username">اسم المستخدم</label><input type="text" id="ufUsername" dir="ltr" maxlength="32" autocomplete="off" autocapitalize="none" spellcheck="false"><p class="field-help" data-i18n="users.usernameHelp">من 3 إلى 32: أحرف إنجليزية صغيرة وأرقام ونقطة وشرطة.</p></div>
      <div class="field" id="ufRoleField"><label for="ufRole" data-i18n="users.role">الدور</label>
        <select id="ufRole"><option value="employee" data-i18n="role.employee">موظف</option><option value="supervisor" data-i18n="role.supervisor">مشرف</option></select></div>
      <div class="field" id="ufPasswordField"><label for="ufPassword" data-i18n="users.password">كلمة المرور</label><input type="text" id="ufPassword" dir="ltr" autocomplete="off" spellcheck="false"><p class="field-help" data-i18n="users.passwordHelp">8 أحرف على الأقل. سلّمها لصاحب الحساب ليغيّرها بعد أول دخول.</p></div>
      <label class="switch" id="ufActiveField"><input type="checkbox" id="ufActive"><span class="switch-track" aria-hidden="true"></span><span class="switch-text"><span data-i18n="users.active">الحساب مفعّل</span><small data-i18n="users.activeHelp">الحساب المعطّل لا يستطيع تسجيل الدخول.</small></span></label>
      <p class="field-error" id="userFormError" role="alert" hidden></p>
    </div>
    <footer class="dialog-foot">
      <button type="button" class="btn btn-ghost" data-close data-i18n="common.cancel">إلغاء</button>
      <button type="submit" class="btn btn-primary" id="userFormSave" data-i18n="common.save">حفظ</button>
    </footer>
  </form>
</dialog>
<?php endif; ?>

<dialog id="passwordDialog" class="dialog dialog-sm" aria-labelledby="passwordTitle">
  <form id="passwordForm" novalidate>
    <header class="dialog-head">
      <h2 id="passwordTitle" data-i18n="account.password">تغيير كلمة المرور</h2>
      <button type="button" class="icon-btn" data-close data-i18n-aria="common.close" aria-label="إغلاق"><svg class="icon" aria-hidden="true"><use href="#i-x"/></svg></button>
    </header>
    <div class="dialog-body">
      <div class="field"><label for="pwCurrent" data-i18n="account.current">كلمة المرور الحالية</label><input type="password" id="pwCurrent" dir="ltr" autocomplete="current-password"></div>
      <div class="field"><label for="pwNew" data-i18n="account.new">كلمة المرور الجديدة</label><input type="password" id="pwNew" dir="ltr" autocomplete="new-password"><p class="field-help" data-i18n="account.newHelp">8 أحرف على الأقل.</p></div>
      <p class="field-error" id="passwordError" role="alert" hidden></p>
    </div>
    <footer class="dialog-foot">
      <button type="button" class="btn btn-ghost" data-close data-i18n="common.cancel">إلغاء</button>
      <button type="submit" class="btn btn-primary" data-i18n="common.save">حفظ</button>
    </footer>
  </form>
</dialog>

<dialog id="confirmDialog" class="dialog dialog-sm" aria-labelledby="confirmTitle">
  <div class="dialog-body"><h2 id="confirmTitle"></h2><p id="confirmText" class="muted"></p></div>
  <footer class="dialog-foot">
    <button type="button" class="btn btn-ghost" id="confirmNo" data-i18n="common.cancel">إلغاء</button>
    <button type="button" class="btn btn-danger" id="confirmYes"></button>
  </footer>
</dialog>

<div id="toasts" class="toasts" aria-live="assertive"></div>

<script src="assets/js/i18n.js?v=<?= $v ?>" defer></script>
<script src="assets/js/app.js?v=<?= $v ?>" defer></script>
</body>
</html>
