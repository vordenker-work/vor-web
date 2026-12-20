<?php
declare(strict_types=1);
$jobId = (int) ($job['id'] ?? 0);
$isActive = (($job['status'] ?? 'active') === 'active');
$jobSkills = isset($job['skills']) && is_array($job['skills']) ? $job['skills'] : [];
$discovery = $tab === 'matches';
$shortlistTab = $tab === 'shortlist';
$statuses = View::applicationStatuses();
$shortlistFilters = View::shortlistFilters();
$sortOptions = View::sortOptions($tab);
$sort = $sort ?? '';
$defaultSortLabel = match ($tab) {
    'matches' => 'Phù hợp nhất (mặc định)',
    'shortlist' => 'Ưu tiên đang lưu (mặc định)',
    default => 'Mới nhất (mặc định)',
};
$hasActiveFilter = ($statusFilter !== '' || $shortlistFilter !== '' || $sort !== '');
$shortlistCount = (int) ($job['shortlist_count'] ?? 0);
$noteCount = (int) ($job['note_count'] ?? 0);
$savedByTarget = $savedByTarget ?? [];
$shortlistFilter = $shortlistFilter ?? '';
$searchHint = match ($tab) {
    'matches' => 'Tìm theo tên, ngành, trường hoặc kỹ năng',
    'shortlist' => 'Tìm theo tên, kỹ năng hoặc ghi chú nội bộ',
    default => 'Tìm theo tên, ngành hoặc email',
};
$queueLabel = match ($tab) {
    'matches' => 'Danh sách ứng viên',
    'shortlist' => 'Danh sách đã lưu và ghi chú nội bộ',
    default => 'Danh sách đơn ứng tuyển',
};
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
  <summary class="disclosure-summary spread">
    <span>Xem nội dung tin tuyển dụng</span>
    <svg class="chevron" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6l4 4 4-4"/></svg>
  </summary>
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
  <a href="/jobs/<?= $jobId ?>/shortlist" <?= $shortlistTab ? 'aria-current="page"' : '' ?>>
    Đã lưu <b><?= $shortlistCount ?></b>
  </a>
  <?php if ($tab === 'applications'): ?>
    <span class="quiet tab-meta line">
      <span>
        Mới: <?= (int) $job['new_applications'] ?>
        · Phỏng vấn: <?= (int) $job['interview_count'] ?>
        <?php if ($noteCount > 0): ?> · Ghi chú: <?= $noteCount ?><?php endif; ?>
      </span>
      <?php if ($items !== []): ?>
        <a
          class="btn btn-compact"
          href="/jobs/<?= $jobId ?>/applications/export.csv<?= View::e($filterQs) ?>"
          download
        >Xuất CSV</a>
      <?php endif; ?>
    </span>
  <?php elseif ($shortlistTab): ?>
    <span class="quiet tab-meta">
      Đang lưu: <?= $shortlistCount ?>
      · Có ghi chú: <?= $noteCount ?>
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
<?php elseif ($shortlistTab): ?>
  <p class="quiet discovery-note">
    Danh sách ưu tiên và ghi chú nội bộ chỉ hiển thị với tài khoản của bạn, không gửi tới sinh viên.
    Hồ sơ đã bỏ lưu nhưng còn ghi chú vẫn nằm tại đây để bạn chỉnh sửa hoặc xóa.
  </p>
<?php endif; ?>

<div class="desk<?= $selectedDetail === null ? ' desk-empty' : '' ?>">
  <section class="queue panel" aria-label="<?= View::e($queueLabel) ?>">
    <?php if ($allCount > 0): ?>
      <form method="get" action="<?= View::e($listUrl) ?>" class="tools" id="filter-form">
        <div class="tools-row line">
          <label class="search line">
            <span class="sr-only"><?= View::e($searchHint) ?></span>
            <input name="q" type="search" value="<?= View::e($query) ?>" placeholder="<?= View::e($searchHint) ?>">
          </label>
          <button type="submit" class="btn">Lọc</button>
        </div>
        <details class="filter-disclosure"<?= $hasActiveFilter ? ' open' : '' ?>>
          <summary class="disclosure-summary spread">
            <span>Bộ lọc &amp; sắp xếp<?php if ($hasActiveFilter): ?> · Đang bật<?php endif; ?></span>
            <svg class="chevron" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6l4 4 4-4"/></svg>
          </summary>
          <div class="filter-controls">
            <?php if ($tab === 'applications'): ?>
              <label class="filter-field">
                <span>Trạng thái</span>
                <select name="status" aria-label="Lọc theo trạng thái">
                  <option value="">Tất cả trạng thái</option>
                  <?php foreach ($statuses as $code => $label): ?>
                    <option value="<?= View::e($code) ?>" <?= $statusFilter === $code ? 'selected' : '' ?>>
                      <?= View::e($label) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </label>
            <?php elseif ($shortlistTab): ?>
              <label class="filter-field">
                <span>Phân loại</span>
                <select name="filter" aria-label="Lọc danh sách đã lưu">
                  <option value="">Tất cả</option>
                  <?php foreach ($shortlistFilters as $code => $label): ?>
                    <option value="<?= View::e($code) ?>" <?= $shortlistFilter === $code ? 'selected' : '' ?>>
                      <?= View::e($label) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </label>
            <?php endif; ?>
            <label class="filter-field">
              <span>Sắp xếp theo</span>
              <select name="sort" aria-label="Sắp xếp danh sách">
                <option value=""><?= View::e($defaultSortLabel) ?></option>
                <?php foreach ($sortOptions as $code => $label): ?>
                  <option value="<?= View::e($code) ?>" <?= $sort === $code ? 'selected' : '' ?>>
                    <?= View::e($label) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
          </div>
        </details>
      </form>
    <?php endif; ?>

    <div class="list">
      <?php if ($items === []): ?>
        <p class="empty">
          <?php if ($allCount > 0): ?>
            Không có hồ sơ phù hợp với bộ lọc hiện tại.
            <a href="<?= View::e($listUrl) ?>">Xóa bộ lọc</a>
          <?php elseif ($tab === 'applications'): ?>
            Chưa có sinh viên nào ứng tuyển vào vị trí này.
          <?php elseif ($shortlistTab): ?>
            Chưa có hồ sơ đã lưu hoặc ghi chú nội bộ cho tin này.
            Bạn có thể lưu ứng viên từ <a href="/jobs/<?= $jobId ?>">Đơn ứng tuyển</a>
            <?php if ($isActive): ?> hoặc <a href="/jobs/<?= $jobId ?>/matches">Tìm ứng viên</a><?php endif; ?>.
          <?php elseif (!$isActive): ?>
            Tin đã đóng. Mở lại tin để tìm ứng viên.
          <?php else: ?>
            Chưa có hồ sơ nào để hiển thị cho tin tuyển dụng này.
          <?php endif; ?>
        </p>
      <?php endif; ?>

      <?php foreach ($items as $id => $item): ?>
        <?php
          $tags = [];
          $rowStateClass = '';
          $rowStateLabel = '';
          if ($discovery) {
              $profile = $item['profile'];
              $name = $profile['name'];
              $subtitle = implode(' · ', array_filter([$profile['major'], $profile['university']]));
              $summary = $profile['skills'];
              $saved = $savedByTarget[$id] ?? null;
              if ($saved !== null) {
                  if (!empty($saved['is_shortlisted'])) {
                      $tags[] = ['saved', 'Đã lưu'];
                  }
                  if (($saved['private_note'] ?? null) !== null) {
                      $tags[] = ['note', 'Có ghi chú'];
                  }
              }
          } elseif ($shortlistTab) {
              $stage = (string) ($item['stage'] ?? 'prospect');
              $availability = (string) ($item['availability'] ?? 'available');
              $name = $item['candidate_name'] ?: "Hồ sơ đã ẩn · #$id";
              $subtitle = (string) ($item['subtitle'] ?? '');
              $summary = (string) ($item['summary'] ?? '');
              if ($summary === '' && ($item['private_note'] ?? null) !== null) {
                  $summary = 'Ghi chú: ' . $item['private_note'];
              }
              if ($stage === 'applicant') {
                  $appStatus = (string) ($item['application_status'] ?? 'applied');
                  $rowStateClass = 'status-' . $appStatus;
                  $rowStateLabel = View::statusLabel($appStatus);
                  $tags[] = ['stage', 'Đã ứng tuyển'];
              } elseif ($stage === 'invited') {
                  $invStatus = (string) ($item['invitation_status'] ?? 'pending');
                  $rowStateClass = 'status-' . $invStatus;
                  $rowStateLabel = View::invitationStatusLabel($invStatus);
                  $tags[] = ['stage', 'Tiềm năng · Đã mời'];
              } else {
                  $tags[] = ['stage', 'Tiềm năng'];
              }
              if ($availability === 'unpublished') {
                  $tags[] = ['muted', 'Hồ sơ đã ẩn'];
              } elseif ($availability === 'job_closed') {
                  $tags[] = ['muted', 'Tin đã đóng'];
              }
              if (empty($item['is_shortlisted'])) {
                  $tags[] = ['note', 'Chỉ có ghi chú'];
              } elseif (($item['private_note'] ?? null) !== null) {
                  $tags[] = ['note', 'Có ghi chú'];
              }
          } else {
              $name = $item['student_name'] ?: $item['student_email'];
              $subtitle = ($item['student_major'] ?: 'Chưa cập nhật ngành') . ' · Năm ' . (int) $item['student_year'];
              $summary = $item['has_cv_snapshot'] ? 'Có CV đính kèm' : 'Chưa có CV';
              $rowStateClass = 'status-' . $item['application_status'];
              $rowStateLabel = View::statusLabel($item['application_status']);
              $saved = $savedByTarget[$id] ?? null;
              if ($saved !== null) {
                  if (!empty($saved['is_shortlisted'])) {
                      $tags[] = ['saved', 'Đã lưu'];
                  }
                  if (($saved['private_note'] ?? null) !== null) {
                      $tags[] = ['note', 'Có ghi chú'];
                  }
              }
          }
          $initials = ($shortlistTab && empty($item['candidate_name'])) ? '?' : View::initials($name);
        ?>
        <a
          class="person"
          href="<?= View::e($detailBase . $id . $filterQs) ?>"
          <?= $id === $selectedId ? 'aria-current="page"' : '' ?>
        >
          <span class="initials" aria-hidden="true" style="<?= View::e(View::avatarStyle($id)) ?>">
            <?= View::e($initials) ?>
          </span>
          <span class="summary">
            <span class="spread">
              <strong><?= View::e($name) ?></strong>
              <?php if ($rowStateLabel !== ''): ?>
                <span class="state <?= View::e($rowStateClass) ?>">
                  <?= View::e($rowStateLabel) ?>
                </span>
              <?php endif; ?>
            </span>
            <?php if ($subtitle !== ''): ?><small><?= View::e($subtitle) ?></small><?php endif; ?>
            <?php if ($summary !== ''): ?><span class="skills"><?= View::e($summary) ?></span><?php endif; ?>
            <?php if ($tags !== []): ?>
              <span class="meta-tags">
                <?php foreach ($tags as [$tagKind, $tagLabel]): ?>
                  <span class="tag tag-<?= View::e($tagKind) ?>"><?= View::e($tagLabel) ?></span>
                <?php endforeach; ?>
              </span>
            <?php endif; ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <?php if ($selectedDetail !== null): ?>
    <?php
      if ($discovery) {
          $barMeta = 'Hồ sơ đã công bố';
      } elseif ($shortlistTab) {
          $barMeta = !empty($selectedDetail['is_shortlisted'])
              ? 'Đã lưu ' . View::e(View::formatDateTime($selectedDetail['shortlisted_at'] ?? $selectedDetail['updated_at']))
              : 'Ghi chú nội bộ · Cập nhật ' . View::e(View::formatDateTime($selectedDetail['updated_at']));
      } else {
          $barMeta = 'Ứng tuyển ' . View::e(View::formatDateTime($selectedDetail['applied_at']));
      }
    ?>
    <section class="panel dossier" id="profile" aria-label="Chi tiết hồ sơ">
      <div class="bar spread">
        <a class="line back" href="<?= View::e($listUrl . $filterQs) ?>">← Danh sách</a>
        <span class="quiet"><?= $barMeta ?></span>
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
