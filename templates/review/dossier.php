<?php
declare(strict_types=1);
if ($discovery) {
    $cv = $selectedDetail['profile'];
    $name = $cv['name'];
    $subtitle = $cv['major'];
} else {
    $cv = $selectedDetail['cv_snapshot'];
    $name = $selectedDetail['student_name'] ?: $selectedDetail['student_email'];
    $subtitle = ($selectedDetail['student_major'] ?: 'Chưa cập nhật ngành')
        . ' · Năm ' . (int) $selectedDetail['student_year'] . ' · ' . $selectedDetail['student_email'];
}
?>
<article>
  <div class="identity">
    <span class="initials" aria-hidden="true" style="<?= View::e(View::avatarStyle($selectedId)) ?>">
      <?= View::e(View::initials($name)) ?>
    </span>
    <div>
      <h2><?= View::e($name) ?></h2>
      <?php if ($subtitle !== ''): ?><p class="quiet"><?= View::e($subtitle) ?></p><?php endif; ?>
    </div>
  </div>

  <?php if (!$discovery): ?>
    <form method="post" action="/jobs/<?= $jobId ?>/applications/<?= $selectedId ?>/status" class="status-form line">
      <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
      <input type="hidden" name="q" value="<?= View::e($query) ?>">
      <input type="hidden" name="filter_status" value="<?= View::e($statusFilter) ?>">
      <label for="application-status" class="quiet">Trạng thái đơn</label>
      <select id="application-status" name="status">
        <?php foreach ($statuses as $code => $label): ?>
          <option value="<?= View::e($code) ?>" <?= $selectedDetail['application_status'] === $code ? 'selected' : '' ?>>
            <?= View::e($label) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn primary">Cập nhật</button>
    </form>
  <?php endif; ?>

  <?php if (!empty($selectedDetail['requirements'])): ?>
    <section>
      <h3>Đối chiếu yêu cầu</h3>
      <dl class="criteria">
        <?php foreach ($selectedDetail['requirements'] as $req): ?>
          <?php
            $label = match ($req['status']) {
                'project_evidence' => 'Nêu trong dự án',
                'self_reported' => 'Tự khai',
                'meets' => 'Đạt',
                'below' => 'Chưa đạt',
                'review' => 'Cần xem xét',
                default => 'Chưa rõ',
            };
          ?>
          <dt class="req-label"><?= View::e($req['label']) ?></dt>
          <dd class="req-evidence req-<?= View::e($req['status']) ?>">
            <strong><?= $label ?></strong> · <?= View::e($req['evidence']) ?>
          </dd>
        <?php endforeach; ?>
      </dl>
    </section>
  <?php elseif ($discovery): ?>
    <section>
      <p>Tin tuyển dụng chưa có yêu cầu để đối chiếu.</p>
    </section>
  <?php endif; ?>

  <?php if ($cv === null): ?>
    <section>
      <h3>Hồ sơ CV</h3>
      <p class="quiet">Chưa có CV được đính kèm với đơn ứng tuyển này.</p>
    </section>
  <?php else: ?>
    <?php
      $fields = [
          'university' => 'Trường đào tạo',
          'skills' => 'Kỹ năng trong CV',
          'projects' => 'Dự án trong CV',
          'languages' => 'Ngoại ngữ',
          'bio' => 'Giới thiệu',
      ];
    ?>
    <?php foreach ($fields as $key => $heading): ?>
      <?php if (!empty($cv[$key])): ?>
        <section>
          <h3><?= $heading ?></h3>
          <p><?= nl2br(View::e((string) $cv[$key])) ?></p>
        </section>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php if (empty($job['gpa']) && ($cv['gpa'] ?? 0) > 0): ?>
      <section>
        <h3>Điểm trung bình</h3>
        <p><?= number_format((float) $cv['gpa'], 2, ',', '.') ?>
          <?= isset($cv['gpa_scale']) ? '/ ' . (int) $cv['gpa_scale'] : '(chưa rõ thang điểm)' ?>
        </p>
      </section>
    <?php endif; ?>
  <?php endif; ?>
</article>
