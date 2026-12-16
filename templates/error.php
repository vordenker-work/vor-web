<?php declare(strict_types=1); ?>
<section class="panel error-card">
  <p class="quiet error-code">Mã lỗi <?= (int) ($statusCode ?? 500) ?></p>
  <h1><?= View::e((string) ($pageTitle ?? 'Đã xảy ra lỗi')) ?></h1>
  <p class="error-message"><?= View::e((string) ($message ?? 'Không thể xử lý yêu cầu lúc này.')) ?></p>
  <div class="form-actions">
    <a class="btn primary" href="<?= View::e((string) ($backUrl ?? '/jobs')) ?>">
      <?= View::e((string) ($backLabel ?? 'Quay lại')) ?>
    </a>
  </div>
</section>
