<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('resident');
refresh_overdue();

$mine = db_all(
    "SELECT * FROM v_shelf_packages WHERE resident_id = ? ORDER BY status = 'overdue' DESC, arrived_at",
    [$me['id']]
);

$room = db_one(
    "SELECT b.name AS building, rm.room_no FROM residents r
     JOIN rooms rm ON rm.room_id = r.room_id JOIN buildings b ON b.building_id = rm.building_id
     WHERE r.resident_id = ?",
    [$me['id']]
);

// 架上包裹共用一組取件碼（正常只會有一組）
$codes = array_values(array_unique(array_column($mine, 'pickup_code')));

$strikes = (int) db_value("SELECT overdue_strikes FROM residents WHERE resident_id = ?", [$me['id']]);

$pageTitle = '我的包裹';
$active = 'mine';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m"><?= $mine ? '你有 ' . count($mine) . ' 件包裹在櫃台' : '目前沒有你的包裹' ?></h2>
    <p class="sub body-l"><?= e($room['building'] . ' ' . $room['room_no']) ?>・到櫃台報取件碼就可以領，所有包裹共用同一組碼</p>
  </div>
  <div class="strike-box<?= $strikes ? ' has' : '' ?>" title="包裹超過 <?= OVERDUE_DAYS ?> 天沒領算 1 次，滿 <?= SUSPEND_STRIKES ?> 次停權 <?= SUSPEND_DAYS ?> 天">
    <md-icon>event_busy</md-icon>
    <span><span class="label-m">逾期未領</span><b><?= $strikes ?></b><span class="of">／<?= SUSPEND_STRIKES ?> 次</span></span>
  </div>
</div>

<?php if ($mine): ?>
  <?php foreach ($codes as $c): ?>
    <section class="code-hero rise">
      <span class="label-l">取件碼</span>
      <span class="code"><?= code_html($c) ?></span>
    </section>
  <?php endforeach ?>
  <div class="parcels">
    <?php foreach ($mine as $i => $p): ?><?= parcel_card($p, $i + 1, false, 'no-code', false, true) ?><?php endforeach ?>
  </div>
<?php else: ?>
  <div class="card"><div class="empty">
    <md-icon>inventory_2</md-icon>
    <div class="body-l">包裹到了，櫃台登記後會馬上出現在這裡</div>
    <md-text-button href="<?= url('resident/history.php') ?>">看以前領過的包裹</md-text-button>
  </div></div>
<?php endif ?>
<p class="body-s variant" style="margin-top:16px;display:flex;gap:6px;align-items:center">
  <md-icon style="--md-icon-size:16px">info</md-icon>包裹要在期限內（到件後 <?= OVERDUE_DAYS ?> 天）領走，超過算 1 次逾期未領，滿 <?= SUSPEND_STRIKES ?> 次停權 <?= SUSPEND_DAYS ?> 天。
</p>

<?php require __DIR__ . '/../includes/footer.php'; ?>
