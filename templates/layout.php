<?php
declare(strict_types=1);
$title = isset($pageTitle) && is_string($pageTitle) ? $pageTitle . ' — Career Bridge' : 'Career Bridge';
$bodyClassAttr = isset($bodyClass) && is_string($bodyClass) && $bodyClass !== '' ? ' class="' . View::e($bodyClass) . '"' : '';
$recruiterName = is_array($recruiter ?? null) ? (string) ($recruiter['name'] ?? '') : '';
$companyName = is_array($recruiter ?? null) ? trim((string) ($recruiter['company_name'] ?? '')) : '';
$headerLabel = $companyName !== '' ? $companyName : $recruiterName;
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= View::e($title) ?></title>
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body<?= $bodyClassAttr ?>>
<header class="site-header">
  <div class="wrap spread">
    <div class="line">
      <a class="brand" href="<?= Session::isAuthenticated() ? '/jobs' : '/login' ?>">
        <svg viewBox="0 0 38 30" aria-hidden="true"><path d="M3 24V15a9 9 0 0 1 18 0v9M17 24V15a9 9 0 0 1 18 0v9M10 24V15a9 9 0 0 1 18 0v9"/></svg>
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

<script src="/assets/app.js" defer></script>
</body>
</html>
