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
    $events = $selectedDetail['events'];
    $interview = $selectedDetail['application_status'] === 'interview' ? ($events[array_key_last($events)] ?? null) : null;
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

  <?php if ($discovery): ?>
    <form method="post" action="/jobs/<?= $jobId ?>/invitations" class="invite-form">
      <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
      <input type="hidden" name="cv_id" value="<?= $selectedId ?>">
      <div class="field">
        <label for="invitation-message">Lời nhắn cho ứng viên (không bắt buộc)</label>
        <textarea id="invitation-message" name="message" rows="2" maxlength="1000"></textarea>
      </div>
      <button type="submit" class="btn primary">Gửi lời mời ứng tuyển</button>
    </form>
  <?php else: ?>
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
      <fieldset class="interview-fields">
        <legend>Thông tin phỏng vấn gửi cho sinh viên (không bắt buộc)</legend>
        <div class="field">
          <label for="interview-time">Thời gian (giờ Việt Nam)</label>
          <input id="interview-time" type="datetime-local" name="interview_time"
                 value="<?= View::e(View::formatDateTime($interview['interview_time'] ?? null, 'Y-m-d\TH:i')) ?>">
        </div>
        <div class="field">
          <label for="interview-location">Địa điểm hoặc đường dẫn</label>
          <input id="interview-location" name="interview_location" maxlength="500"
                 value="<?= View::e($interview['interview_location'] ?? null) ?>">
        </div>
        <div class="field">
          <label for="interview-note">Ghi chú cho sinh viên</label>
          <textarea id="interview-note" name="note" rows="2" maxlength="1000"></textarea>
        </div>
      </fieldset>
      <button type="submit" class="btn primary">Cập nhật</button>
    </form>
    <?php if ($events): ?>
      <section>
        <h3>Lịch sử ứng tuyển</h3>
        <ol class="timeline">
          <?php foreach ($events as $event): ?>
            <li>
              <strong><?= $event['status'] === 'applied' ? 'Đã ứng tuyển' : View::e(View::statusLabel($event['status'])) ?></strong>
              <small><?= View::e(View::formatDateTime($event['created_at'])) ?></small>
              <?php if ($event['interview_time']): ?>
                <p>Lịch phỏng vấn · <?= View::e(View::formatDateTime($event['interview_time'])) ?> (giờ Việt Nam)</p>
              <?php endif; ?>
              <?php if ($event['interview_location'] !== null): ?>
                <p>Địa điểm · <?= View::e($event['interview_location']) ?></p>
              <?php endif; ?>
              <?php if ($event['note'] !== null): ?>
                <p><?= nl2br(View::e($event['note'])) ?></p>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      </section>
    <?php endif; ?>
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
      <?php if ($discovery && isset($selectedDetail['semantic_similarity']) && is_numeric($selectedDetail['semantic_similarity'])): ?>
        <p class="quiet">
          Độ tương đồng ngữ nghĩa hồ sơ (pgvector):
          <strong><?= View::e(number_format((float) $selectedDetail['semantic_similarity'], 2, ',', '.')) ?></strong>
          — hỗ trợ xếp hạng khi mức đáp ứng tương đương.
        </p>
      <?php endif; ?>
    </section>
  <?php elseif ($discovery): ?>
    <section>
      <p>Tin tuyển dụng chưa có yêu cầu để đối chiếu.</p>
      <?php if (isset($selectedDetail['semantic_similarity']) && is_numeric($selectedDetail['semantic_similarity'])): ?>
        <p class="quiet">
          Độ tương đồng ngữ nghĩa hồ sơ (pgvector):
          <strong><?= View::e(number_format((float) $selectedDetail['semantic_similarity'], 2, ',', '.')) ?></strong>.
        </p>
      <?php endif; ?>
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
