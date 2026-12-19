<?php declare(strict_types=1); ?>
<div class="field">
  <label for="password">Mật khẩu</label>
  <div class="password-input">
    <input id="password" name="password" type="password" required
           autocomplete="<?= $registering ? 'new-password' : 'current-password' ?>"
           <?= $registering ? 'minlength="8" aria-describedby="password-help"' : '' ?>
           <?= isset($errors['password']) ? 'aria-invalid="true"' : '' ?>>
    <button type="button" class="password-toggle" hidden aria-controls="password" aria-label="Hiện mật khẩu">Hiện</button>
  </div>
  <?php if ($registering): ?>
    <small id="password-help"<?= isset($errors['password']) ? ' class="field-error"' : '' ?>>
      <?= View::e($errors['password'] ?? 'Ít nhất 8 ký tự, tối đa 72 byte.') ?>
    </small>
  <?php endif; ?>
</div>
