<?php
declare(strict_types=1);
$tab = $tab ?? ($discovery ? 'matches' : 'applications');
$shortlistTab = $tab === 'shortlist';
$isActive = $isActive ?? true;
$savedState = $savedState ?? ($shortlistTab ? $selectedDetail : null);
$isShortlisted = is_array($savedState) && !empty($savedState['is_shortlisted']);
$privateNote = is_array($savedState) && is_string($savedState['private_note'] ?? null)
    ? $savedState['private_note']
    : '';
$currentReturnUrl = $currentReturnUrl ?? (
    $shortlistTab
        ? "/jobs/$jobId/shortlist/$selectedId"
        : ($discovery ? "/jobs/$jobId/matches/$selectedId" : "/jobs/$jobId/applications/$selectedId")
);

$targetField = match ($tab) {
    'matches' => 'cv_id',
    'shortlist' => 'state_id',
    default => 'application_id',
};

$stage = $shortlistTab ? (string) ($selectedDetail['stage'] ?? 'prospect') : ($discovery ? 'prospect' : 'applicant');
$availability = $shortlistTab ? (string) ($selectedDetail['availability'] ?? 'available') : 'available';
$isApplicantDossier = (!$discovery && !$shortlistTab) || ($shortlistTab && $stage === 'applicant');
$isAvailableProspect = ($discovery) || ($shortlistTab && $stage !== 'applicant' && $availability === 'available');

if ($discovery) {
    $cv = $selectedDetail['profile'];
    $name = $cv['name'];
    $subtitle = $cv['major'];
    $events = [];
    $interview = null;
} elseif ($shortlistTab) {
    if ($stage === 'applicant') {
        $cv = $selectedDetail['cv_snapshot'] ?? null;
        $name = (string) ($selectedDetail['candidate_name'] ?? $selectedDetail['student_email'] ?? '');
        $subtitle = ($selectedDetail['student_major'] ?: 'Chưa cập nhật ngành')
            . ' · Năm ' . (int) ($selectedDetail['student_year'] ?? 1)
            . ' · ' . ($selectedDetail['student_email'] ?? '');
        $events = is_array($selectedDetail['events'] ?? null) ? $selectedDetail['events'] : [];
        $interview = null;
    } elseif ($availability === 'available' && is_array($selectedDetail['profile'] ?? null)) {
        $cv = $selectedDetail['profile'];
        $name = $cv['name'];
        $subtitle = $cv['major'];
        $events = [];
        $interview = null;
    } else {
        $cv = null;
        $name = "Hồ sơ đã ẩn · #$selectedId";
        $subtitle = '';
        $events = [];
        $interview = null;
    }
} else {
    $cv = $selectedDetail['cv_snapshot'];
    $name = $selectedDetail['student_name'] ?: $selectedDetail['student_email'];
    $subtitle = ($selectedDetail['student_major'] ?: 'Chưa cập nhật ngành')
        . ' · Năm ' . (int) $selectedDetail['student_year'] . ' · ' . $selectedDetail['student_email'];
    $events = $selectedDetail['events'];
    $interview = $selectedDetail['application_status'] === 'interview' ? ($events[array_key_last($events)] ?? null) : null;
}
$initials = ($shortlistTab && $availability !== 'available') ? '?' : View::initials($name);
$canToggleShortlist = $availability === 'available' || $isShortlisted;
$applicantAppId = $isApplicantDossier
    ? (int) ($shortlistTab ? ($selectedDetail['application_id'] ?? 0) : $selectedId)
    : 0;
$emailDraftUrl = $applicantAppId > 0
    ? "/jobs/$jobId/applications/$applicantAppId/email"
        . ($shortlistTab ? '?back=' . rawurlencode($currentReturnUrl) : '')
    : null;
$confirmDelete = !empty($confirmDelete) && $shortlistTab && $privateNote !== '';
$filterQs = isset($filterQs) && is_string($filterQs) ? $filterQs : '';
$confirmDeleteUrl = "/jobs/$jobId/shortlist/$selectedId" . ($filterQs === '' ? '?confirm_delete=1' : $filterQs . '&confirm_delete=1');
?>
<article>
  <div class="identity-row spread">
    <div class="identity">
      <span class="initials" aria-hidden="true" style="<?= View::e(View::avatarStyle($selectedId)) ?>">
        <?= View::e($initials) ?>
      </span>
      <div>
        <h2><?= View::e($name) ?></h2>
        <?php if ($subtitle !== ''): ?><p class="quiet"><?= View::e($subtitle) ?></p><?php endif; ?>
        <?php if ($shortlistTab): ?>
          <div class="meta-tags dossier-tags">
            <?php if ($stage === 'applicant'): ?>
              <span class="tag tag-stage">Đã ứng tuyển</span>
              <span class="state status-<?= View::e((string) $selectedDetail['application_status']) ?>">
                <?= View::e(View::statusLabel((string) $selectedDetail['application_status'])) ?>
              </span>
            <?php elseif ($stage === 'invited'): ?>
              <span class="tag tag-stage">Tiềm năng · Đã gửi lời mời</span>
              <span class="state status-<?= View::e((string) $selectedDetail['invitation_status']) ?>">
                <?= View::e(View::invitationStatusLabel((string) $selectedDetail['invitation_status'])) ?>
              </span>
            <?php else: ?>
              <span class="tag tag-stage">Ứng viên tiềm năng (chưa ứng tuyển)</span>
            <?php endif; ?>
            <?php if (!$isShortlisted): ?>
              <span class="tag tag-note">Chỉ có ghi chú</span>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="line dossier-actions">
      <?php if ($emailDraftUrl !== null): ?>
        <a class="btn" href="<?= View::e($emailDraftUrl) ?>">Soạn thư</a>
      <?php endif; ?>
      <?php if ($canToggleShortlist): ?>
        <form method="post" action="/jobs/<?= $jobId ?>/shortlist" class="inline-form">
          <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
          <input type="hidden" name="<?= View::e($targetField) ?>" value="<?= $selectedId ?>">
          <input type="hidden" name="action" value="<?= $isShortlisted ? 'unsave' : 'save' ?>">
          <input type="hidden" name="return_to" value="<?= View::e($currentReturnUrl) ?>">
          <button type="submit" class="btn<?= $isShortlisted ? ' btn-saved' : '' ?>">
            <?= $isShortlisted ? 'Bỏ lưu' : 'Lưu hồ sơ' ?>
          </button>
        </form>
      <?php endif; ?>
      <?php if ($shortlistTab && $availability !== 'available'): ?>
        <?php if ($privateNote !== ''): ?>
          <?php if (!$confirmDelete): ?>
            <a class="btn btn-danger-outline" href="<?= View::e($confirmDeleteUrl) ?>">Xóa mục và ghi chú</a>
          <?php endif; ?>
        <?php else: ?>
          <form method="post" action="/jobs/<?= $jobId ?>/shortlist/<?= $selectedId ?>/delete" class="inline-form">
            <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
            <button type="submit" class="btn">Xóa khỏi danh sách</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($confirmDelete): ?>
    <section class="confirm-delete-panel" aria-labelledby="confirm-delete-title">
      <h3 id="confirm-delete-title" tabindex="-1" autofocus>Xóa vĩnh viễn mục này và ghi chú nội bộ?</h3>
      <p>
        Thao tác này sẽ xóa cả mục đã lưu lẫn toàn bộ ghi chú nội bộ của bạn cho hồ sơ này và không thể hoàn tác.
        <?php if ($isShortlisted): ?>
          Nếu chỉ muốn gỡ khỏi danh sách ưu tiên mà vẫn giữ ghi chú, hãy chọn <strong>Bỏ lưu</strong>.
        <?php endif; ?>
      </p>
      <div class="form-actions">
        <form method="post" action="/jobs/<?= $jobId ?>/shortlist/<?= $selectedId ?>/delete" class="inline-form">
          <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
          <input type="hidden" name="confirm_delete" value="1">
          <button type="submit" class="btn btn-danger">Xác nhận xóa vĩnh viễn</button>
        </form>
        <a class="btn" href="<?= View::e("/jobs/$jobId/shortlist/$selectedId" . $filterQs) ?>">Hủy</a>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($shortlistTab && $availability !== 'available'): ?>
    <div class="unavailable-notice">
      <?php if ($availability === 'unpublished'): ?>
        <p>
          <strong>Sinh viên đã thu hồi hồ sơ công bố.</strong>
          Thông tin hồ sơ công khai không còn hiển thị để tôn trọng quyền riêng tư của sinh viên.
          <?php if ($isShortlisted): ?>
            <strong>Bỏ lưu</strong> sẽ giữ nguyên ghi chú nội bộ;
          <?php endif; ?>
          bạn vẫn có thể xem, chỉnh sửa hoặc xóa ghi chú bên dưới.
        </p>
      <?php else: ?>
        <p>
          <strong>Tin tuyển dụng đã đóng.</strong>
          Hồ sơ ứng viên tiềm năng (chưa ứng tuyển) tạm ẩn khi tin đóng.
          <?php if ($isShortlisted): ?>
            <strong>Bỏ lưu</strong> sẽ giữ nguyên ghi chú nội bộ;
          <?php endif; ?>
          bạn vẫn có thể xem, chỉnh sửa hoặc xóa ghi chú bên dưới.
        </p>
      <?php endif; ?>
      <?php if ($stage === 'invited'): ?>
        <p class="quiet">
          <a href="/jobs/<?= $jobId ?>/invitations">Xem trạng thái lời mời đã gửi →</a>
        </p>
      <?php endif; ?>
    </div>
  <?php elseif ($shortlistTab && $stage === 'applicant' && !empty($selectedDetail['application_id'])): ?>
    <div class="stage-bar spread">
      <p class="quiet">Ứng viên này đã nộp đơn ứng tuyển vào vị trí.</p>
      <a class="btn primary" href="/jobs/<?= $jobId ?>/applications/<?= (int) $selectedDetail['application_id'] ?>">
        Mở đơn ứng tuyển để cập nhật trạng thái
      </a>
    </div>
  <?php elseif ($shortlistTab && $stage === 'invited'): ?>
    <div class="stage-bar spread">
      <p class="quiet">
        Đã gửi lời mời ứng tuyển (<?= View::e(View::invitationStatusLabel((string) $selectedDetail['invitation_status'])) ?>).
      </p>
      <a class="btn" href="/jobs/<?= $jobId ?>/invitations">Xem trong Lời mời</a>
    </div>
  <?php elseif ($shortlistTab && $stage === 'prospect' && $availability === 'available' && $isActive && !empty($selectedDetail['cv_id'])): ?>
    <form method="post" action="/jobs/<?= $jobId ?>/invitations" class="invite-form">
      <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
      <input type="hidden" name="cv_id" value="<?= (int) $selectedDetail['cv_id'] ?>">
      <div class="field">
        <label for="invitation-message">Lời nhắn cho ứng viên (không bắt buộc)</label>
        <textarea id="invitation-message" name="message" rows="2" maxlength="1000"></textarea>
      </div>
      <button type="submit" class="btn primary">Gửi lời mời ứng tuyển</button>
    </form>
  <?php elseif ($discovery): ?>
    <form method="post" action="/jobs/<?= $jobId ?>/invitations" class="invite-form">
      <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
      <input type="hidden" name="cv_id" value="<?= $selectedId ?>">
      <div class="field">
        <label for="invitation-message">Lời nhắn cho ứng viên (không bắt buộc)</label>
        <textarea id="invitation-message" name="message" rows="2" maxlength="1000"></textarea>
      </div>
      <button type="submit" class="btn primary">Gửi lời mời ứng tuyển</button>
    </form>
  <?php elseif (!$shortlistTab): ?>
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
  <?php endif; ?>

  <section class="private-note-section" aria-label="Ghi chú nội bộ của nhà tuyển dụng">
    <div class="line private-note-head">
      <h3>Ghi chú nội bộ</h3>
      <span class="private-badge">Chỉ mình bạn thấy</span>
    </div>
    <p class="quiet private-note-hint">
      Ghi chú này hoàn toàn riêng tư — sinh viên không thể xem và hệ thống không dùng để xếp hạng hay gợi ý hồ sơ.
    </p>
    <form method="post" action="/jobs/<?= $jobId ?>/notes" class="private-note-form">
      <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
      <input type="hidden" name="<?= View::e($targetField) ?>" value="<?= $selectedId ?>">
      <input type="hidden" name="return_to" value="<?= View::e($currentReturnUrl) ?>">
      <div class="field">
        <label for="private-note" class="sr-only">Nội dung ghi chú nội bộ</label>
        <textarea
          id="private-note"
          name="private_note"
          rows="3"
          maxlength="2000"
          placeholder="Nhập nhận xét riêng, câu hỏi dự kiến khi phỏng vấn hoặc lý do ưu tiên..."
        ><?= View::e($privateNote) ?></textarea>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn primary">Lưu ghi chú</button>
        <?php if ($privateNote !== ''): ?>
          <button type="submit" name="clear_note" value="1" class="btn">Xóa ghi chú</button>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <?php if ($isApplicantDossier && $events): ?>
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

  <?php if ($availability === 'available'): ?>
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
    <?php elseif ($discovery || $isAvailableProspect): ?>
      <section>
        <p>Tin tuyển dụng chưa có yêu cầu để đối chiếu.</p>
        <?php if ($discovery && isset($selectedDetail['semantic_similarity']) && is_numeric($selectedDetail['semantic_similarity'])): ?>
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
  <?php endif; ?>
</article>
