<?php
declare(strict_types=1);
$jobId = (int) ($job['id'] ?? 0);
$isActive = (($job['status'] ?? 'active') === 'active');
$jobSkills = isset($job['skills']) && is_array($job['skills']) ? $job['skills'] : [];
$discovery = $tab === 'matches';
$statuses = View::applicationStatuses();
$searchHint = $discovery ? 'Tìm theo tên, ngành, trường hoặc kỹ năng' : 'Tìm theo tên, ngành hoặc email';
?>
<div class="job spread">
  <div>
    <div class="line">
      <h1><?= View::e((string) ($job['title'] ?? '')) ?></h1>
      <span class="state <?= $isActive ? 'state-open' : 'state-closed' ?>">
        <?= $isActive ? 'Đang tuyển' : 'Đã đóng' ?>
      </span>
    </div>
    <p class="quiet">
      <?= View::e((string) ($job['company'] ?? '')) ?>
      · <?= View::e((string) ($job['location'] ?? '')) ?>
      · <?= View::e((string) ($job['salary'] ?? '')) ?>
    </p>
  </div>
  <div class="line job-controls">
    <a class="btn" href="/jobs/<?= $jobId ?>/edit">Sửa tin</a>
    <form method="post" action="/jobs/<?= $jobId ?>/status" class="inline-form">
      <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
      <input type="hidden" name="status" value="<?= $isActive ? 'closed' : 'active' ?>">
      <button type="submit" class="btn"><?= $isActive ? 'Đóng tin' : 'Mở lại tin' ?></button>
    </form>
  </div>
</div>

<details class="posting-details">
  <summary>Xem nội dung tin tuyển dụng</summary>
  <div class="posting-body">
    <p><?= nl2br(View::e((string) ($job['description'] ?? ''))) ?></p>
    <?php if ($jobSkills !== [] || !empty($job['gpa']) || !empty($job['languages']) || !empty($job['other_reqs'])): ?>
      <dl class="posting-reqs">
        <?php if ($jobSkills !== []): ?>
          <dt>Kỹ năng</dt><dd><?= View::e(implode(', ', $jobSkills)) ?></dd>
        <?php endif; ?>
        <?php if (!empty($job['gpa'])): ?>
          <dt>Điểm trung bình</dt><dd><?= View::e((string) $job['gpa']) ?></dd>
        <?php endif; ?>
        <?php if (!empty($job['languages'])): ?>
          <dt>Ngoại ngữ</dt><dd><?= View::e((string) $job['languages']) ?></dd>
        <?php endif; ?>
        <?php if (!empty($job['other_reqs'])): ?>
          <dt>Yêu cầu khác</dt><dd><?= View::e((string) $job['other_reqs']) ?></dd>
        <?php endif; ?>
      </dl>
    <?php endif; ?>
  </div>
</details>

<nav class="section-bar line" aria-label="Hồ sơ theo tin tuyển dụng">
  <a href="/jobs/<?= $jobId ?>" <?= $tab === 'applications' ? 'aria-current="page"' : '' ?>>
    Đơn ứng tuyển <b><?= (int) $job['total_applications'] ?></b>
  </a>
  <a href="/jobs/<?= $jobId ?>/matches" <?= $discovery ? 'aria-current="page"' : '' ?>>
    Tìm ứng viên<?php if ($discovery): ?> <b><?= $allCount ?></b><?php endif; ?>
  </a>
  <a href="/jobs/<?= $jobId ?>/invitations" <?= $tab === 'invitations' ? 'aria-current="page"' : '' ?>>
    Lời mời<?php if ($tab === 'invitations'): ?> <b><?= count($items) ?></b><?php endif; ?>
  </a>
  <?php if ($tab === 'applications'): ?>
    <span class="quiet tab-meta">
      Mới: <?= (int) $job['new_applications'] ?>
      · Phỏng vấn: <?= (int) $job['interview_count'] ?>
    </span>
  <?php endif; ?>
</nav>

<?php
if ($tab === 'invitations') {
    require __DIR__ . '/invitations.php';
    return;
}
?>

<?php if ($discovery && $isActive): ?>
  <p class="quiet discovery-note">
    Chỉ hiển thị sinh viên đã công bố hồ sơ và chưa nhận lời mời cho tin này.
    Thông tin liên hệ được ẩn cho đến khi sinh viên ứng tuyển hoặc chấp nhận lời mời.
    <a href="/jobs/<?= $jobId ?>/invitations">Xem trạng thái lời mời đã gửi</a>
  </p>
<?php endif; ?>

<div class="desk<?= $selectedDetail === null ? ' desk-empty' : '' ?>">
  <section class="queue panel" aria-label="<?= $discovery ? 'Danh sách ứng viên' : 'Danh sách đơn ứng tuyển' ?>">
    <?php if ($allCount > 0): ?>
      <form method="get" action="<?= View::e($listUrl) ?>" class="tools line" id="filter-form">
        <label class="search line">
          <span class="sr-only"><?= View::e($searchHint) ?></span>
          <input name="q" type="search" value="<?= View::e($query) ?>" placeholder="<?= View::e($searchHint) ?>">
        </label>
        <?php if (!$discovery): ?>
          <select name="status" aria-label="Lọc theo trạng thái" data-auto-submit="true">
            <option value="">Tất cả trạng thái</option>
            <?php foreach ($statuses as $code => $label): ?>
              <option value="<?= View::e($code) ?>" <?= $statusFilter === $code ? 'selected' : '' ?>>
                <?= View::e($label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
        <button type="submit" class="btn">Lọc</button>
      </form>
    <?php endif; ?>

    <div class="list">
      <?php if ($items === []): ?>
        <p class="empty">
          <?php if ($allCount > 0): ?>
            Không có hồ sơ phù hợp với bộ lọc hiện tại.
            <a href="<?= View::e($listUrl) ?>">Xóa bộ lọc</a>
          <?php elseif (!$discovery): ?>
            Chưa có sinh viên nào ứng tuyển vào vị trí này.
          <?php elseif (!$isActive): ?>
            Tin đã đóng. Mở lại tin để tìm ứng viên.
          <?php else: ?>
            Chưa có hồ sơ nào để hiển thị cho tin tuyển dụng này.
          <?php endif; ?>
        </p>
      <?php endif; ?>

      <?php foreach ($items as $id => $item): ?>
        <?php
          if ($discovery) {
              $profile = $item['profile'];
              $name = $profile['name'];
              $subtitle = implode(' · ', array_filter([$profile['major'], $profile['university']]));
              $summary = $profile['skills'];
          } else {
              $name = $item['student_name'] ?: $item['student_email'];
              $subtitle = ($item['student_major'] ?: 'Chưa cập nhật ngành') . ' · Năm ' . (int) $item['student_year'];
              $summary = $item['has_cv_snapshot'] ? 'Có CV đính kèm' : 'Chưa có CV';
          }
        ?>
        <a
          class="person"
          href="<?= View::e($detailBase . $id . $filterQs) ?>"
          <?= $id === $selectedId ? 'aria-current="page"' : '' ?>
        >
          <span class="initials" aria-hidden="true" style="<?= View::e(View::avatarStyle($id)) ?>">
            <?= View::e(View::initials($name)) ?>
          </span>
          <span class="summary">
            <span class="spread">
              <strong><?= View::e($name) ?></strong>
              <?php if (!$discovery): ?>
                <span class="state status-<?= View::e($item['application_status']) ?>">
                  <?= View::e(View::statusLabel($item['application_status'])) ?>
                </span>
              <?php endif; ?>
            </span>
            <?php if ($subtitle !== ''): ?><small><?= View::e($subtitle) ?></small><?php endif; ?>
            <?php if ($summary !== ''): ?><span class="skills"><?= View::e($summary) ?></span><?php endif; ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <?php if ($selectedDetail !== null): ?>
    <section class="panel dossier" id="profile" aria-label="Chi tiết hồ sơ">
      <div class="bar spread">
        <a class="line back" href="<?= View::e($listUrl . $filterQs) ?>">← Danh sách</a>
        <span class="quiet">
          <?= $discovery ? 'Hồ sơ đã công bố' : 'Ứng tuyển ' . View::e(View::formatDateTime($selectedDetail['applied_at'])) ?>
        </span>
        <div class="line">
          <?php if ($currentIndex !== null): ?>
            <small><?= $currentIndex + 1 ?> / <?= count($items) ?></small>
          <?php endif; ?>
          <?php if ($prevId !== null): ?>
            <a class="btn square" data-nav="prev" aria-label="Hồ sơ trước" href="<?= View::e($detailBase . $prevId . $filterQs) ?>">←</a>
          <?php endif; ?>
          <?php if ($nextId !== null): ?>
            <a class="btn square" data-nav="next" aria-label="Hồ sơ tiếp theo" href="<?= View::e($detailBase . $nextId . $filterQs) ?>">→</a>
          <?php endif; ?>
        </div>
      </div>
      <?php require __DIR__ . '/dossier.php'; ?>
    </section>
  <?php endif; ?>
</div>
