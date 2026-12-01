<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('resident');
refresh_overdue();

$mine = db_all(
    "SELECT * FROM v_shelf_packages WHERE resident_id = ? ORDER BY status = 'overdue' DESC, arrived_at",
    [$me['id']]
);

// 別人授權我代領的包裹
$forOthers = db_all(
    "SELECT DISTINCT v.*
     FROM proxy_authorizations a
     JOIN v_shelf_packages v ON v.resident_id = a.owner_id
     WHERE a.proxy_id = ? AND a.valid_until >= CURDATE()
       AND (a.package_id IS NULL OR a.package_id = v.package_id)
     ORDER BY v.arrived_at",
    [$me['id']]
);

$room = db_one(
    "SELECT b.name AS building, rm.room_no FROM residents r
     JOIN rooms rm ON rm.room_id = r.room_id JOIN buildings b ON b.building_id = rm.building_id
     WHERE r.resident_id = ?",
    [$me['id']]
);

$pageTitle = '我的包裹';
$active = 'mine';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m"><?= $mine ? '你有 ' . count($mine) . ' 件包裹在櫃台' : '目前沒有你的包裹' ?></h2>
    <p class="sub body-l"><?= e($room['building'] . ' ' . $room['room_no']) ?>・到櫃台報取件碼就可以領</p>
  </div>
</div>

<?php if ($mine): ?>
  <div class="parcels">
    <?php foreach ($mine as $i => $p): ?><?= parcel_card($p, $i, false, $i === 0 ? 'hero' : '') ?><?php endforeach ?>
  </div>
  <p class="body-s variant" style="margin-top:16px;display:flex;gap:6px;align-items:center">
    <md-icon style="--md-icon-size:16px">info</md-icon>包裹放超過 <?= OVERDUE_DAYS ?> 天會標記逾期，太久沒領可能會退回物流。
  </p>
<?php else: ?>
  <div class="card"><div class="empty">
    <md-icon>inventory_2</md-icon>
    <div class="body-l">包裹到了，櫃台登記後會馬上出現在這裡</div>
    <md-text-button href="<?= url('resident/history.php') ?>">看以前領過的包裹</md-text-button>
  </div></div>
<?php endif ?>

<?php if ($forOthers): ?>
  <div style="margin:40px 0 16px">
    <h3 class="title-l">可以幫室友代領</h3>
    <p class="body-m variant" style="margin-top:4px">這些人授權你幫忙領包裹，到櫃台時出示你的學生證。</p>
  </div>
  <div class="parcels">
    <?php foreach ($forOthers as $i => $p): ?><?= parcel_card($p, $i + count($mine), true) ?><?php endforeach ?>
  </div>
<?php endif ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
