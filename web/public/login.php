<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
send_security_headers();
header('Cache-Control: no-store');
db();   // first run: creates the accounts and writes ACCOUNTS.txt
if (current_user() !== null) {
    header('Location: /', true, 302);
    exit;
}
$csrf = csrf_token();
session_write_close();
$v = '5.1.0';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="color-scheme" content="light dark">
  <title>SRIPS — تسجيل الدخول</title>
  <script src="assets/js/theme.js?v=<?= $v ?>"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css?v=<?= $v ?>">
  <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
</head>
<body class="login-page">

<svg class="sprite" aria-hidden="true" focusable="false">
  <symbol id="i-moon" viewBox="0 0 24 24"><path d="M20.5 14.2A8.5 8.5 0 0 1 9.8 3.5a8.5 8.5 0 1 0 10.7 10.7z"/></symbol>
  <symbol id="i-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M4.9 19.1l1.8-1.8M17.3 6.7l1.8-1.8"/></symbol>
</svg>

<section class="login-photo">
  <div class="login-brand">
    <svg class="mark" viewBox="0 0 40 40" aria-hidden="true">
      <rect width="40" height="40" rx="9"/>
      <path d="M14 7 10 33M26 7l4 26M13.2 13h13.6M12.3 19.5h15.4M11.4 26h17.2"/>
    </svg>
    <div>
      <p class="login-name">SRIPS</p>
      <p class="login-full" data-i18n="brand.full">النظام الذكي لحماية وأمن البنية التحتية للسكك الحديدية</p>
    </div>
  </div>
  <div class="login-intro">
    <h2 data-i18n="login.heroTitle">مراقبة ذكية لسلامة السكك الحديدية</h2>
  </div>
</section>

<main class="login">
  <div class="login-tools">
    <button class="icon-btn theme-btn" id="themeBtn" type="button" data-i18n-aria="theme.toggle" aria-label="تبديل المظهر الفاتح والداكن">
      <svg class="icon i-moon" aria-hidden="true"><use href="#i-moon"/></svg>
      <svg class="icon i-sun" aria-hidden="true"><use href="#i-sun"/></svg>
    </button>
    <button id="langBtn" class="btn btn-ghost" type="button">English</button>
  </div>
  <section class="login-card" id="loginCard" aria-labelledby="loginTitle">
    <div class="login-head">
      <h1 id="loginTitle" data-i18n="login.title">تسجيل الدخول</h1>
    </div>

    <form id="loginForm" novalidate>
      <div class="field">
        <label for="username" data-i18n="login.username">اسم المستخدم</label>
        <input id="username" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" dir="ltr" required>
      </div>
      <div class="field">
        <label for="password" data-i18n="login.password">كلمة المرور</label>
        <div class="input-row">
          <input id="password" name="password" type="password" autocomplete="current-password" dir="ltr" required>
          <button type="button" class="btn btn-ghost" id="togglePassword" aria-pressed="false" data-i18n="login.show">إظهار</button>
        </div>
      </div>
      <p class="field-error" id="loginError" role="alert" hidden></p>
      <button type="submit" class="btn btn-primary btn-block" id="loginSubmit" data-i18n="login.submit">دخول</button>
    </form>
  </section>
</main>

<script src="assets/js/i18n.js?v=<?= $v ?>" defer></script>
<script src="assets/js/login.js?v=<?= $v ?>" defer></script>
</body>
</html>
