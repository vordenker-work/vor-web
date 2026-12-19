<?php
declare(strict_types=1);
$labels = [
    'pending' => 'Chờ phản hồi',
    'accepted' => 'Đã chấp nhận',
    'declined' => 'Đã từ chối',
    'withdrawn' => 'Đã thu hồi',
    'expired' => 'Đã hết hạn',
    'superseded' => 'Đã tự ứng tuyển',
];
?>
<?php if ($items === []): ?>
  <p class="empty panel">
    Chưa có lời mời nào cho tin này.
    <?php if ($isActive): ?><a href="/jobs/<?= $jobId ?>/matches">Tìm ứng viên</a><?php endif; ?>
  </p>
<?php else: ?>
  <ul class="invitations panel" aria-label="Lời mời ứng tuyển đã gửi">
    <?php foreach ($items as $invitation): ?>
      <?php
        $id = (int) $invitation['id'];
        $status = $invitation['status'];
        $name = $invitation['candidate_name'] ?: "Ứng viên #$id";
      ?>
      <li class="spread">
        <div class="summary">
          <div class="line">
            <strong><?= View::e($name) ?></strong>
            <span class="state status-<?= View::e($status) ?>"><?= View::e($labels[$status] ?? $status) ?></span>
          </div>
          <p class="quiet">
            Đã gửi <?= View::e(View::formatDateTime($invitation['created_at'])) ?>
            <?php if ($invitation['responded_at']): ?>
              · Phản hồi <?= View::e(View::formatDateTime($invitation['responded_at'])) ?>
            <?php elseif ($status === 'pending' && $invitation['expires_at']): ?>
              · Hết hạn <?= View::e(View::formatDateTime($invitation['expires_at'])) ?>
            <?php endif; ?>
          </p>
          <?php if ($invitation['message'] !== null): ?>
            <p><?= nl2br(View::e($invitation['message'])) ?></p>
          <?php endif; ?>
        </div>
        <?php if ($status === 'pending'): ?>
          <form action="/jobs/<?= $jobId ?>/invitations/<?= $id ?>/withdraw" method="post" class="inline-form">
            <input type="hidden" name="_csrf" value="<?= View::e(Session::csrfToken()) ?>">
            <button type="submit" class="btn">Thu hồi lời mời</button>
          </form>
        <?php elseif ($status === 'accepted' && $invitation['application_id']): ?>
          <a class="btn" href="/jobs/<?= $jobId ?>/applications/<?= (int) $invitation['application_id'] ?>">Xem đơn ứng tuyển</a>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
