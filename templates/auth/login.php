<?php declare(strict_types=1); ?>
<section class="auth-shell">
  <div class="panel auth-card">
    <h1>Đăng nhập nhà tuyển dụng</h1>
    <p class="quiet auth-lead">Quản lý tin tuyển dụng và xét duyệt hồ sơ ứng viên.</p>

    <?php if (!empty($error)): ?>
      <div class="flash flash-error" role="alert"><?= View::e((string) $error) ?></div>
    <?php endif; ?>

    <form method="post" action="/login" class="stack-form">
      <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">

      <div class="field">
        <label for="email">Email</label>
        <input
          id="email"
          name="email"
          type="email"
          required
          autocomplete="email"
          value="<?= View::e((string) ($email ?? '')) ?>"
          placeholder="hr@company.vn"
        >
      </div>

      <?php $registering = false; require __DIR__ . '/password.php'; ?>

      <button type="submit" class="btn primary btn-full">Đăng nhập</button>
    </form>
    <p class="quiet auth-switch">Chưa có tài khoản? <a href="/register">Đăng ký</a></p>
  </div>
</section>
