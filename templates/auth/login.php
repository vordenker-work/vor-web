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

      <div class="field">
        <label for="password">Mật khẩu</label>
        <input
          id="password"
          name="password"
          type="password"
          required
          autocomplete="current-password"
        >
      </div>

      <button type="submit" class="btn primary btn-full">Đăng nhập</button>
    </form>
  </div>
</section>
