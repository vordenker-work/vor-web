<?php
declare(strict_types=1);
$isEdit = ($mode ?? 'create') === 'edit';
$v = is_array($values ?? null) ? $values : [];
$errs = is_array($errors ?? null) ? $errors : [];
?>
<div class="page-head spread">
  <div>
    <h1><?= $isEdit ? 'Sửa tin tuyển dụng' : 'Đăng tin tuyển dụng' ?></h1>
    <p class="quiet">Nhập thông tin rõ ràng về mức lương, địa điểm và kỹ năng để đối chiếu hồ sơ.</p>
  </div>
  <a href="<?= View::e((string) ($cancelUrl ?? '/jobs')) ?>" class="btn">Hủy</a>
</div>

<section class="panel form-panel">
  <?php if (!empty($formError)): ?>
    <div class="flash flash-error" role="alert"><?= View::e((string) $formError) ?></div>
  <?php endif; ?>

  <form method="post" action="<?= View::e((string) ($actionUrl ?? '/jobs/new')) ?>" class="stack-form">
    <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">

    <div class="field-grid">
      <div class="field">
        <label for="title">Tên vị trí <span class="req">*</span></label>
        <input id="title" name="title" type="text" required value="<?= View::e((string) ($v['title'] ?? '')) ?>" placeholder="Thực tập sinh Frontend"
            <?php if (isset($errs['title'])): ?>aria-invalid="true" aria-describedby="title-error"<?php endif; ?>>
        <?php if (isset($errs['title'])): ?><small id="title-error" class="field-error"><?= View::e($errs['title']) ?></small><?php endif; ?>
      </div>

      <div class="field">
        <label for="company">Công ty / Nhóm tuyển dụng <span class="req">*</span></label>
        <input id="company" name="company" type="text" required value="<?= View::e((string) ($v['company'] ?? '')) ?>" placeholder="Nam Studio"
            <?php if (isset($errs['company'])): ?>aria-invalid="true" aria-describedby="company-error"<?php endif; ?>>
        <?php if (isset($errs['company'])): ?><small id="company-error" class="field-error"><?= View::e($errs['company']) ?></small><?php endif; ?>
      </div>
    </div>

    <div class="field-grid">
      <div class="field">
        <label for="location">Địa điểm <span class="req">*</span></label>
        <input id="location" name="location" type="text" required value="<?= View::e((string) ($v['location'] ?? '')) ?>" placeholder="Đà Nẵng"
            <?php if (isset($errs['location'])): ?>aria-invalid="true" aria-describedby="location-error"<?php endif; ?>>
        <?php if (isset($errs['location'])): ?><small id="location-error" class="field-error"><?= View::e($errs['location']) ?></small><?php endif; ?>
      </div>

      <div class="field">
        <label for="salary">Mức lương / Trợ cấp <span class="req">*</span></label>
        <input id="salary" name="salary" type="text" required value="<?= View::e((string) ($v['salary'] ?? '')) ?>" placeholder="4–6 triệu ₫/tháng"
            <?php if (isset($errs['salary'])): ?>aria-invalid="true" aria-describedby="salary-error"<?php endif; ?>>
        <?php if (isset($errs['salary'])): ?><small id="salary-error" class="field-error"><?= View::e($errs['salary']) ?></small><?php endif; ?>
      </div>
    </div>

    <div class="field">
      <label for="skills">Kỹ năng ưu tiên (ngăn cách bằng dấu phẩy)</label>
      <input id="skills" name="skills" type="text" value="<?= View::e((string) ($v['skills'] ?? '')) ?>" placeholder="React, TypeScript, Git">
    </div>

    <div class="field-grid">
      <div class="field">
        <label for="gpa">Yêu cầu GPA</label>
        <input id="gpa" name="gpa" type="text" value="<?= View::e((string) ($v['gpa'] ?? '')) ?>" placeholder="3,0/4 hoặc 7,5/10" aria-describedby="gpa-hint">
        <small id="gpa-hint">Nếu không ghi thang điểm, hệ thống dùng thang 4.</small>
      </div>

      <div class="field">
        <label for="languages">Yêu cầu ngoại ngữ</label>
        <input id="languages" name="languages" type="text" value="<?= View::e((string) ($v['languages'] ?? '')) ?>" placeholder="IELTS 6.0">
      </div>
    </div>

    <div class="field">
      <label for="other_reqs">Yêu cầu khác</label>
      <input id="other_reqs" name="other_reqs" type="text" value="<?= View::e((string) ($v['other_reqs'] ?? '')) ?>" placeholder="3 buổi/tuần tại văn phòng">
    </div>

    <div class="field">
      <label for="description">Mô tả công việc <span class="req">*</span></label>
      <textarea id="description" name="description" rows="6" required placeholder="Mô tả ngắn gọn công việc hằng ngày, sản phẩm và yêu cầu cụ thể..."
          <?php if (isset($errs['description'])): ?>aria-invalid="true" aria-describedby="description-error"<?php endif; ?>><?= View::e((string) ($v['description'] ?? '')) ?></textarea>
      <?php if (isset($errs['description'])): ?><small id="description-error" class="field-error"><?= View::e($errs['description']) ?></small><?php endif; ?>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn primary"><?= $isEdit ? 'Lưu thay đổi' : 'Đăng tin' ?></button>
      <a href="<?= View::e((string) ($cancelUrl ?? '/jobs')) ?>" class="btn">Hủy</a>
    </div>
  </form>
</section>
