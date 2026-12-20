<?php
declare(strict_types=1);
$title = isset($pageTitle) && is_string($pageTitle) ? $pageTitle . ' — Career Bridge' : 'Career Bridge';
$bodyClassAttr = isset($bodyClass) && is_string($bodyClass) && $bodyClass !== '' ? ' class="' . View::e($bodyClass) . '"' : '';
$recruiterName = is_array($recruiter ?? null) ? (string) ($recruiter['name'] ?? '') : '';
$companyName = is_array($recruiter ?? null) ? trim((string) ($recruiter['company_name'] ?? '')) : '';
$headerLabel = $companyName !== '' ? $companyName : $recruiterName;
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$cssVersion = (string) (@filemtime(__DIR__ . '/../public/assets/app.css') ?: '1');
$jsVersion = (string) (@filemtime(__DIR__ . '/../public/assets/app.js') ?: '1');
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= View::e($title) ?></title>
  <link rel="stylesheet" href="/assets/app.css?v=<?= View::e($cssVersion) ?>">
</head>
<body<?= $bodyClassAttr ?>>
<header class="site-header">
  <div class="wrap spread">
    <div class="line">
      <a class="brand" href="<?= Session::isAuthenticated() ? '/jobs' : '/login' ?>">
        <svg class="brand-mark" width="28" height="28" viewBox="0 0 28 28" aria-hidden="true">
          <rect width="28" height="28" rx="7" fill="currentColor"/>
          <path d="M13 6.2c.35 3.6 1.9 5.15 5.5 5.5-3.6.35-5.15 1.9-5.5 5.5-.35-3.6-1.9-5.15-5.5-5.5 3.6-.35 5.15-1.9 5.5-5.5Z" fill="#fff"/>
          <path d="M20.2 16.5c.2 1.75.95 2.5 2.7 2.7-1.75.2-2.5.95-2.7 2.7-.2-1.75-.95-2.5-2.7-2.7 1.75-.2 2.5-.95 2.7-2.7Z" fill="#fff" opacity=".88"/>
        </svg>
        <span>Career Bridge</span>
      </a>
      <?php if (Session::isAuthenticated()): ?>
        <nav class="top-nav" aria-label="Điều hướng chính">
          <a href="/jobs"<?= $path === '/jobs' ? ' aria-current="page"' : '' ?>>Tin tuyển dụng</a>
          <a href="/jobs/new"<?= $path === '/jobs/new' ? ' aria-current="page"' : '' ?>>Đăng tin</a>
          <a href="/notifications"<?= $path === '/notifications' ? ' aria-current="page"' : '' ?>>Thông báo</a>
          <a href="/company"<?= $path === '/company' ? ' aria-current="page"' : '' ?>>Hồ sơ công ty</a>
        </nav>
      <?php endif; ?>
    </div>
    <?php if (Session::isAuthenticated()): ?>
      <div class="company line">
        <b><?= View::e(mb_strtoupper(mb_substr($headerLabel !== '' ? $headerLabel : 'N', 0, 1, 'UTF-8'), 'UTF-8')) ?></b>
        <span class="company-label"><?= View::e($headerLabel) ?></span>
        <form method="post" action="/logout" class="inline-form">
          <input type="hidden" name="_csrf" value="<?= View::e((string) $csrfToken) ?>">
          <button type="submit" class="btn btn-quiet">Đăng xuất</button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</header>

<main class="wrap">
  <?php if (!empty($flashes) && is_array($flashes)): ?>
    <div class="flashes" role="status" aria-live="polite">
      <?php foreach ($flashes as $flash): ?>
        <div class="flash flash-<?= View::e((string) ($flash['type'] ?? 'info')) ?>">
          <?= View::e((string) ($flash['message'] ?? '')) ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?= $content ?>
</main>

<script src="/assets/app.js?v=<?= View::e($jsVersion) ?>" defer></script>
</body>
</html>
