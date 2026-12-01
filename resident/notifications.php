<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('resident');
refresh_overdue();

$rows = db_all(
    "SELECT * FROM notifications WHERE resident_id = ? ORDER BY created_at DESC, notif_id DESC LIMIT 100",
    [$me['id']]
);
$unread = count(array_filter($rows, fn($n) => !$n['is_read']));

$pageTitle = '通知';
$active = 'notif';
require __DIR__ . '/../includes/header.php';

// 先把畫面要用的未讀狀態算好，再標成已讀（下次進來就不會再亮）
db_exec("UPDATE notifications SET is_read = 1 WHERE resident_id = ? AND is_read = 0", [$me['id']]);

const NOTIF_ICON = [
    'arrived' => ['package_2', 'pend'],
    'overdue' => ['schedule', 'err'],
    'picked'  => ['task_alt', 'ok'],
    'proxy'   => ['handshake', ''],
];
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m">通知</h2>
    <p class="sub body-l"><?= $unread ? "有 {$unread} 則新通知" : '沒有新通知' ?></p>
  </div>
</div>
<section class="card">
  <?php if (!$rows): ?>
    <div class="empty"><md-icon>notifications_off</md-icon><div class="body-l">還沒有通知</div></div>
  <?php else: ?>
  <div class="list" data-stagger>
    <?php foreach ($rows as $n): [$icon, $tone] = NOTIF_ICON[$n['type']] ?? ['notifications', '']; ?>
      <?php $href = in_array($n['type'], ['arrived', 'overdue'], true) ? url('resident/index.php') : ($n['type'] === 'proxy' ? url('resident/proxy.php') : url('resident/history.php')); ?>
      <a class="li rise <?= $n['is_read'] ? '' : 'unread' ?>" href="<?= $href ?>">
        <md-ripple></md-ripple>
        <span class="lead <?= $tone ?>"><md-icon><?= $icon ?></md-icon></span>
        <span class="main-txt">
          <span class="body-l" style="display:block;<?= $n['is_read'] ? '' : 'font-weight:500' ?>"><?= e($n['message']) ?></span>
          <span class="sp body-m"><?= e(fmt_time($n['created_at'])) ?>・<?= e(ago($n['created_at'])) ?></span>
        </span>
      </a>
    <?php endforeach ?>
  </div>
  <?php endif ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
