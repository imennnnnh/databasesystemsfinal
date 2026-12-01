<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('resident');

$rows = db_all(
    "SELECT p.*, c.name AS carrier_name, l.code AS location_code,
            pr.picked_at, pr.is_proxy, pb.name AS picked_by_name,
            TIMESTAMPDIFF(HOUR, p.arrived_at, pr.picked_at) AS waited_hours
     FROM packages p
     JOIN carriers c ON c.carrier_id = p.carrier_id
     JOIN storage_locations l ON l.location_id = p.location_id
     LEFT JOIN pickup_records pr ON pr.package_id = p.package_id
     LEFT JOIN residents pb ON pb.resident_id = pr.picked_by
     WHERE p.resident_id = ? AND p.status IN ('picked','returned')
     ORDER BY p.arrived_at DESC",
    [$me['id']]
);

$pageTitle = '領取紀錄';
$active = 'history';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m">領取紀錄</h2>
    <p class="sub body-l">你以前的包裹，共 <?= count($rows) ?> 件</p>
  </div>
</div>
<section class="card">
  <?php if (!$rows): ?>
    <div class="empty"><md-icon>history</md-icon><div class="body-l">還沒有領過包裹</div></div>
  <?php else: ?>
  <div class="list" data-stagger>
    <?php foreach ($rows as $p):
      $waited = $p['waited_hours'] === null ? '' : ($p['waited_hours'] < 24 ? (int) $p['waited_hours'] . ' 小時' : round($p['waited_hours'] / 24, 1) . ' 天'); ?>
      <div class="li rise">
        <span class="lead <?= $p['status'] === 'returned' ? '' : 'ok' ?>"><md-icon><?= $p['status'] === 'returned' ? 'assignment_return' : 'task_alt' ?></md-icon></span>
        <span class="main-txt">
          <span class="hl" style="display:block"><?= e($p['carrier_name']) ?>・<?= SIZE_LABEL[$p['size']] ?>件</span>
          <span class="sp body-m">
            <?php if ($p['status'] === 'returned'): ?>
              太久沒領，已退回物流
            <?php else: ?>
              <?= e(fmt_time($p['picked_at'])) ?> 由<?= $p['is_proxy'] ? ' ' . e($p['picked_by_name']) . ' 代領' : '你本人領取' ?><?= $waited ? '・放了 ' . $waited : '' ?>
            <?php endif ?>
          </span>
        </span>
        <span class="trail"><?= e(fmt_time($p['arrived_at'])) ?> 到件<?= status_badge($p['status']) ?></span>
      </div>
    <?php endforeach ?>
  </div>
  <?php endif ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
