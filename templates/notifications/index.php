<?php
declare(strict_types=1);
?>
<div class="page-head spread">
  <div>
    <h1>Thông báo</h1>
    <p class="quiet">10 đơn ứng tuyển gần nhất thuộc các tin tuyển dụng của bạn.</p>
  </div>
  <div class="line">
    <a class="btn" href="/notifications">Làm mới</a>
  </div>
</div>

<?php if ($notifications === []): ?>
  <section class="panel empty-panel">
    <h2>Chưa có thông báo mới</h2>
    <p class="quiet">
      Khi có sinh viên nộp đơn vào tin tuyển dụng của bạn, thông báo sẽ xuất hiện tại đây kèm liên kết mở thẳng hồ sơ.
    </p>
    <a class="btn primary" href="/jobs">Xem tin tuyển dụng</a>
  </section>
<?php else: ?>
  <ul class="invitations panel" aria-label="Danh sách thông báo ứng tuyển">
    <?php foreach ($notifications as $item): ?>
      <?php
        $jobId = (int) ($item['job_id'] ?? 0);
        $appId = (int) ($item['application_id'] ?? 0);
        $applicant = is_array($item['applicant'] ?? null) ? $item['applicant'] : [];
        $name = (string) ($applicant['name'] ?? ($applicant['email'] ?? 'Ứng viên'));
        $jobTitle = (string) ($applicant['job_title'] ?? '');
        $jobCompany = (string) ($applicant['job_company'] ?? '');
        $major = (string) ($applicant['major'] ?? 'Chưa cập nhật');
        $year = (int) ($applicant['student_year'] ?? 1);
        $appStatus = is_string($item['application_status'] ?? null) ? $item['application_status'] : '';
        $appliedAt = is_string($item['applied_at'] ?? null) && $item['applied_at'] !== ''
            ? View::formatDateTime($item['applied_at'])
            : (string) ($item['timestamp'] ?? '');
        $targetUrl = ($jobId > 0 && $appId > 0) ? "/jobs/$jobId/applications/$appId" : '/jobs';
      ?>
      <li class="spread">
        <div class="summary">
          <div class="line">
            <a class="job-title-link" href="<?= View::e($targetUrl) ?>"><?= View::e($name) ?></a>
            <?php if ($appStatus !== ''): ?>
              <span class="state status-<?= View::e($appStatus) ?>">
                <?= View::e(View::statusLabel($appStatus)) ?>
              </span>
            <?php endif; ?>
          </div>
          <p>
            Ứng tuyển vị trí <strong><?= View::e($jobTitle) ?></strong><?php if ($jobCompany !== ''): ?> · <?= View::e($jobCompany) ?><?php endif; ?>
          </p>
          <p class="quiet">
            <?= View::e($major) ?> · Năm <?= $year ?>
            <?php if ($appliedAt !== ''): ?> · <?= View::e($appliedAt) ?><?php endif; ?>
          </p>
        </div>
        <a class="btn" href="<?= View::e($targetUrl) ?>">Xem hồ sơ</a>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
