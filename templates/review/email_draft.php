<?php
declare(strict_types=1);
$jobId = (int) ($job['id'] ?? 0);
$appId = (int) ($application['application_id'] ?? 0);
$applicantName = (string) ($application['student_name'] ?: ($application['student_email'] ?? ''));
$status = (string) ($application['application_status'] ?? 'applied');
$templates = $draft['templates'];
$activeTemplate = $draft['template'];
$baseEmailUrl = "/jobs/$jobId/applications/$appId/email";
$backQuery = $backUrl !== "/jobs/$jobId/applications/$appId"
    ? '&back=' . rawurlencode($backUrl)
    : '';
?>
<div class="page-head spread">
  <div>
    <p class="quiet"><a class="back-link" href="<?= View::e($backUrl) ?>">← Quay lại hồ sơ ứng viên</a></p>
    <h1>Soạn thư cho <?= View::e($applicantName) ?></h1>
    <p class="quiet">
      <?= View::e((string) ($job['title'] ?? '')) ?>
      · <?= View::e((string) ($job['company'] ?? '')) ?>
      · Trạng thái: <strong><?= View::e(View::statusLabel($status)) ?></strong>
    </p>
  </div>
</div>

<section class="panel form-panel email-draft-panel" aria-label="Thư nháp gửi ứng viên">
  <div class="unavailable-notice email-draft-notice">
    <p>
      <strong>Thư nháp chưa được gửi.</strong>
      Career Bridge chỉ tạo sẵn nội dung để bạn kiểm tra và gửi bằng ứng dụng email của mình.
      Thao tác này không tự động gửi thư, không thay đổi trạng thái đơn và không bao gồm ghi chú nội bộ.
    </p>
  </div>

  <?php if (count($templates) > 1): ?>
    <nav class="template-switch line" aria-label="Chọn mẫu nội dung thư">
      <span class="quiet">Mẫu nội dung:</span>
      <?php foreach ($templates as $key => $label): ?>
        <a
          class="btn btn-compact<?= $activeTemplate === $key ? ' btn-saved' : '' ?>"
          href="<?= View::e($baseEmailUrl . '?template=' . rawurlencode($key) . $backQuery) ?>"
          <?= $activeTemplate === $key ? 'aria-current="page"' : '' ?>
        ><?= View::e($label) ?></a>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>

  <?php if ($draft['recipient'] === null): ?>
    <div class="flash flash-error">
      Địa chỉ email trong đơn ứng tuyển không hợp lệ nên không thể tạo liên kết mở ứng dụng thư.
    </div>
  <?php endif; ?>

  <div class="stack-form">
    <div class="field">
      <label for="draft-recipient">Người nhận</label>
      <input id="draft-recipient" type="text" readonly value="<?= View::e((string) ($draft['recipient'] ?? '')) ?>">
    </div>

    <div class="field">
      <label for="draft-subject">Tiêu đề thư</label>
      <input id="draft-subject" type="text" readonly value="<?= View::e($draft['subject']) ?>">
    </div>

    <div class="field">
      <label for="draft-body">Nội dung thư nháp (bạn có thể sao chép nếu máy chưa cài ứng dụng email)</label>
      <textarea id="draft-body" rows="11" readonly><?= View::e($draft['body']) ?></textarea>
    </div>

    <div class="form-actions">
      <?php if ($draft['mailto'] !== null): ?>
        <a class="btn primary" href="<?= View::e($draft['mailto']) ?>">Mở trong ứng dụng email</a>
      <?php endif; ?>
      <a class="btn" href="<?= View::e($backUrl) ?>">Quay lại hồ sơ</a>
    </div>
  </div>
</section>
