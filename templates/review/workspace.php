<?php
declare(strict_types=1);
$jobId = (int) ($job['id'] ?? 0);
$isActive = (($job['status'] ?? 'active') === 'active');
$jobSkills = isset($job['skills']) && is_array($job['skills']) ? $job['skills'] : [];
$statuses = View::applicationStatuses();
$filterQs = (string) ($filterQueryString ?? '');
$selectedId = is_array($selectedDetail ?? null) ? (int) ($selectedDetail['application_id'] ?? 0) : 0;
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
          <dt>GPA</dt><dd><?= View::e((string) $job['gpa']) ?></dd>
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

<div class="section-bar line">
  <span class="tab-active">Đơn ứng tuyển <b><?= (int) ($allCount ?? 0) ?></b></span>
  <span class="quiet tab-meta">
    Mới: <?= (int) ($job['new_applications'] ?? 0) ?>
    · Phỏng vấn: <?= (int) ($job['interview_count'] ?? 0) ?>
  </span>
</div>

<div class="desk">
  <section class="queue panel" aria-label="Danh sách đơn ứng tuyển">
    <form method="get" action="/jobs/<?= $jobId ?>" class="tools line" id="filter-form">
      <label class="search line">
        <span class="sr-only">Tìm theo tên, ngành hoặc email</span>
        <input
          name="q"
          type="search"
          value="<?= View::e((string) ($query ?? '')) ?>"
          placeholder="Tìm theo tên hoặc ngành"
        >
      </label>
      <select name="status" aria-label="Lọc theo trạng thái" data-auto-submit="true">
        <option value="">Tất cả trạng thái</option>
        <?php foreach ($statuses as $code => $label): ?>
          <option value="<?= View::e($code) ?>" <?= ($statusFilter ?? '') === $code ? 'selected' : '' ?>>
            <?= View::e($label) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn">Lọc</button>
    </form>

    <div class="list">
      <?php if (empty($applications)): ?>
        <p class="empty">
          <?= (int) ($allCount ?? 0) === 0
            ? 'Chưa có sinh viên nào ứng tuyển vào vị trí này.'
            : 'Không có hồ sơ phù hợp với bộ lọc hiện tại.' ?>
        </p>
      <?php else: ?>
        <?php foreach ($applications as $app): ?>
          <?php
            $appId = (int) ($app['application_id'] ?? 0);
            $name = (string) ($app['student_name'] ?: ($app['student_email'] ?? 'Ứng viên'));
            $appStatus = (string) ($app['application_status'] ?? 'applied');
            $isSelected = $appId === $selectedId;
            $hasCv = !empty($app['has_cv_snapshot']);
          ?>
          <a
            class="person"
            href="/jobs/<?= $jobId ?>/applications/<?= $appId ?><?= View::e($filterQs) ?>"
            <?= $isSelected ? 'aria-current="page"' : '' ?>
          >
            <span class="initials" style="<?= View::e(View::avatarStyle($appId)) ?>">
              <?= View::e(View::initials($name)) ?>
            </span>
            <span class="summary">
              <span class="spread">
                <strong><?= View::e($name) ?></strong>
                <span class="state status-<?= View::e($appStatus) ?>">
                  <?= View::e(View::statusLabel($appStatus)) ?>
                </span>
              </span>
              <small>
                <?= View::e((string) ($app['student_major'] ?: 'Chưa cập nhật ngành')) ?>
                · Năm <?= (int) ($app['student_year'] ?? 1) ?>
              </small>
              <span class="skills"><?= $hasCv ? 'Có CV đính kèm' : 'Chưa có CV' ?></span>
            </span>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </section>

  <section class="panel dossier" id="profile" aria-label="Chi tiết hồ sơ">
    <?php if (!is_array($selectedDetail ?? null)): ?>
      <div class="empty">Chọn một đơn ứng tuyển ở danh sách bên trái để xem chi tiết.</div>
    <?php else: ?>
      <?php
        $detailName = (string) ($selectedDetail['student_name'] ?: ($selectedDetail['student_email'] ?? 'Ứng viên'));
        $detailStatus = (string) ($selectedDetail['application_status'] ?? 'applied');
        $detailAppId = (int) $selectedDetail['application_id'];
        $totalVisible = count($applications);
      ?>
      <div class="bar spread">
        <a class="line back" href="/jobs/<?= $jobId ?><?= View::e($filterQs) ?>">← Danh sách</a>
        <span class="quiet">Ứng tuyển <?= View::e(View::formatDateTime((string) ($selectedDetail['applied_at'] ?? ''))) ?></span>
        <div class="line">
          <?php if ($currentIndex !== null && $totalVisible > 0): ?>
            <small><?= ($currentIndex + 1) ?> / <?= $totalVisible ?></small>
          <?php endif; ?>
          <?php if ($prevAppId !== null): ?>
            <a class="btn square" data-nav="prev" aria-label="Hồ sơ trước" href="/jobs/<?= $jobId ?>/applications/<?= (int) $prevAppId ?><?= View::e($filterQs) ?>">←</a>
          <?php else: ?>
            <span class="btn square is-disabled" aria-disabled="true">←</span>
          <?php endif; ?>
          <?php if ($nextAppId !== null): ?>
            <a class="btn square" data-nav="next" aria-label="Hồ sơ tiếp theo" href="/jobs/<?= $jobId ?>/applications/<?= (int) $nextAppId ?><?= View::e($filterQs) ?>">→</a>
          <?php else: ?>
            <span class="btn square is-disabled" aria-disabled="true">→</span>
          <?php endif; ?>
        </div>
      </div>

      <article>
        <div class="identity">
          <span class="initials" style="<?= View::e(View::avatarStyle($detailAppId)) ?>">
            <?= View::e(View::initials($detailName)) ?>
          </span>
          <div>
            <h2><?= View::e($detailName) ?></h2>
            <p class="quiet">
              <?= View::e((string) ($selectedDetail['student_major'] ?: 'Chưa cập nhật ngành')) ?>
              · Năm <?= (int) ($selectedDetail['student_year'] ?? 1) ?>
              · <?= View::e((string) ($selectedDetail['student_email'] ?? '')) ?>
            </p>
          </div>
        </div>

        <form method="post" action="/jobs/<?= $jobId ?>/applications/<?= $detailAppId ?>/status" class="status-form line">
          <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
          <input type="hidden" name="q" value="<?= View::e((string) ($query ?? '')) ?>">
          <input type="hidden" name="filter_status" value="<?= View::e((string) ($statusFilter ?? '')) ?>">
          <label for="application-status" class="quiet">Trạng thái đơn</label>
          <select id="application-status" name="status">
            <?php foreach ($statuses as $code => $label): ?>
              <option value="<?= View::e($code) ?>" <?= $detailStatus === $code ? 'selected' : '' ?>>
                <?= View::e($label) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn primary">Cập nhật</button>
        </form>

        <?php if (!empty($requirements)): ?>
          <section>
            <h3>Đối chiếu yêu cầu</h3>
            <div class="criteria">
              <?php foreach ($requirements as $req): ?>
                <?php $reqStatus = (string) ($req['status'] ?? 'unknown'); ?>
                <span class="req-label req-<?= View::e($reqStatus) ?>">
                  <?= View::e((string) ($req['label'] ?? '')) ?>
                </span>
                <span class="req-evidence req-<?= View::e($reqStatus) ?>">
                  <?= match ($reqStatus) {
                      'meets' => 'Đạt', 'below' => 'Chưa đạt', 'review' => 'Cần xem xét', default => 'Chưa rõ',
                  } ?> ·
                  <?= View::e((string) ($req['evidence'] ?? '')) ?>
                </span>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endif; ?>

        <?php if ($cvSnapshot === null): ?>
          <section>
            <h3>Hồ sơ CV</h3>
            <p class="quiet">Chưa có CV được đính kèm với đơn ứng tuyển này.</p>
          </section>
        <?php else: ?>
          <?php if (!empty($cvSnapshot['university'])): ?>
            <section>
              <h3>Trường đào tạo</h3>
              <p><?= View::e((string) $cvSnapshot['university']) ?></p>
            </section>
          <?php endif; ?>

          <?php if (!empty($cvSnapshot['skills'])): ?>
            <section>
              <h3>Kỹ năng trong CV</h3>
              <p><?= View::e((string) $cvSnapshot['skills']) ?></p>
            </section>
          <?php endif; ?>

          <?php if (!empty($cvSnapshot['projects'])): ?>
            <section>
              <h3>Dự án trong CV</h3>
              <p><?= nl2br(View::e((string) $cvSnapshot['projects'])) ?></p>
            </section>
          <?php endif; ?>

          <?php if (!empty($cvSnapshot['bio'])): ?>
            <section>
              <h3>Giới thiệu</h3>
              <p><?= nl2br(View::e((string) $cvSnapshot['bio'])) ?></p>
            </section>
          <?php endif; ?>
        <?php endif; ?>
      </article>
    <?php endif; ?>
  </section>
</div>
