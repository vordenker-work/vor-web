<?php
declare(strict_types=1);

$field = static function (string $key, string $label, string $autocomplete, bool $required = false,
                          string $type = 'text') use ($values, $errors): void {
    $error = $errors[$key] ?? null;
    ?>
    <div class="field">
      <label for="<?= $key ?>"><?= View::e($label) ?></label>
      <input id="<?= $key ?>" name="<?= $key ?>" type="<?= $type ?>" autocomplete="<?= $autocomplete ?>"
             value="<?= View::e($values[$key] ?? '') ?>" maxlength="255"
             <?= $required ? 'required' : '' ?>
             <?= $type === 'text' ? 'minlength="2"' : '' ?>
             <?= $type === 'url' ? 'placeholder="https://congty.vn"' : '' ?>
             <?php if ($error): ?>aria-invalid="true" aria-describedby="<?= $key ?>-error"<?php endif; ?>>
      <?php if ($error): ?><small id="<?= $key ?>-error" class="field-error"><?= View::e($error) ?></small><?php endif; ?>
    </div>
    <?php
};
?>
<section class="account-shell">
  <div class="panel auth-card">
    <h1><?= View::e($pageTitle) ?></h1>
    <?php if ($registering): ?>
      <p class="quiet auth-lead">Đã có tài khoản? <a href="/login">Đăng nhập</a></p>
    <?php else: ?>
      <p class="quiet auth-lead">Tài khoản nhà tuyển dụng · <?= View::e($email) ?></p>
    <?php endif; ?>

    <?php if ($status >= 400): ?>
      <div class="flash flash-error" role="alert">
        <?php if ($status === 409 || $status === 422): ?>
          Vui lòng kiểm tra lại thông tin đã nhập.
        <?php else: ?>
          Không thể lưu thông tin lúc này. Vui lòng thử lại sau.
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <form class="stack-form" method="post" action="<?= $registering ? '/register' : '/company' ?>">
      <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
      <div class="field-grid">
        <?php $field('name', 'Họ và tên', 'name', true); ?>
        <?php $field('title', 'Chức danh', 'organization-title', true); ?>
      </div>
      <?php if ($registering): ?>
        <div class="field-grid">
          <?php $field('email', 'Email công việc', 'email', true, 'email'); ?>
          <?php require __DIR__ . '/password.php'; ?>
        </div>
      <?php endif; ?>

      <div class="account-section">
        <h2>Thông tin công ty <small>Không bắt buộc</small></h2>
        <p class="quiet">Tên công ty và địa điểm sẽ được điền sẵn khi bạn đăng tin mới.</p>
        <p class="account-caution"><strong>Lưu ý:</strong> Các tin đã đăng vẫn giữ nguyên.</p>
      </div>
      <div class="field-grid">
        <?php $field('company_name', 'Tên công ty', 'organization'); ?>
        <?php $field('company_location', 'Địa điểm làm việc', 'address-level2'); ?>
      </div>
      <?php $field('company_website', 'Trang web công ty', 'url', false, 'url'); ?>

      <div class="form-actions">
        <button type="submit" class="btn primary"><?= $registering ? 'Tạo tài khoản' : 'Lưu thay đổi' ?></button>
        <?php if (!$registering): ?><a href="/jobs" class="btn">Hủy</a><?php endif; ?>
      </div>
    </form>
  </div>
</section>
