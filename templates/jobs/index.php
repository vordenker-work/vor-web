<?php declare(strict_types=1); ?>
<div class="page-head spread">
  <div>
    <h1>Tin tuyển dụng</h1>
    <p class="quiet">Các vị trí thuộc tài khoản của bạn.</p>
  </div>
  <a href="/jobs/new" class="btn primary">Đăng tin</a>
</div>

<?php if (empty($jobs)): ?>
  <section class="panel empty-panel">
    <h2>Chưa có tin tuyển dụng nào</h2>
    <p class="quiet">Tạo tin tuyển dụng đầu tiên để sinh viên có thể ứng tuyển từ ứng dụng Career Bridge.</p>
    <div class="form-actions">
      <a href="/jobs/new" class="btn primary">Đăng tin đầu tiên</a>
    </div>
  </section>
<?php else: ?>
  <section class="panel jobs-panel">
    <table class="jobs-table">
      <thead>
        <tr>
          <th scope="col">Vị trí</th>
          <th scope="col">Trạng thái</th>
          <th scope="col" class="num">Mới</th>
          <th scope="col" class="num">Tổng đơn</th>
          <th scope="col" class="num">Phỏng vấn</th>
          <th scope="col" class="actions-col">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($jobs as $job): ?>
          <?php
            $jobId = (int) ($job['id'] ?? 0);
            $isActive = (($job['status'] ?? 'active') === 'active');
          ?>
          <tr>
            <td>
              <a class="job-title-link" href="/jobs/<?= $jobId ?>">
                <?= View::e((string) ($job['title'] ?? '')) ?>
              </a>
              <div class="quiet job-meta">
                <?= View::e((string) ($job['company'] ?? '')) ?>
                · <?= View::e((string) ($job['location'] ?? '')) ?>
                · <?= View::e((string) ($job['salary'] ?? '')) ?>
              </div>
            </td>
            <td>
              <span class="state <?= $isActive ? 'state-open' : 'state-closed' ?>">
                <?= $isActive ? 'Đang tuyển' : 'Đã đóng' ?>
              </span>
            </td>
            <td class="num"><span class="mobile-label">Mới </span><?= (int) ($job['new_applications'] ?? 0) ?></td>
            <td class="num"><span class="mobile-label">Tổng đơn </span><?= (int) ($job['total_applications'] ?? 0) ?></td>
            <td class="num"><span class="mobile-label">Phỏng vấn </span><?= (int) ($job['interview_count'] ?? 0) ?></td>
            <td class="actions-col">
              <div class="row-actions">
                <a class="btn" href="/jobs/<?= $jobId ?>">Xem đơn</a>
                <a class="btn" href="/jobs/<?= $jobId ?>/edit">Sửa</a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>
<?php endif; ?>
