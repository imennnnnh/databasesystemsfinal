<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('resident');

// 可以用追蹤號碼或物流商搜尋
$q = trim($_GET['q'] ?? '');
$params = [$me['id']];
$search = '';
if ($q !== '') {
    $search = " AND (p.tracking_no LIKE ? OR c.name LIKE ?)";
    array_push($params, "%$q%", "%$q%");
}

$rows = db_all(
    "SELECT p.*, c.name AS carrier_name, l.code AS location_code, pr.picked_at,
            TIMESTAMPDIFF(HOUR, p.arrived_at, pr.picked_at) AS waited_hours
     FROM packages p
     JOIN carriers c ON c.carrier_id = p.carrier_id
     JOIN storage_locations l ON l.location_id = p.location_id
     LEFT JOIN pickup_records pr ON pr.package_id = p.package_id
     WHERE p.resident_id = ? AND p.status IN ('picked','returned')$search
     ORDER BY p.arrived_at DESC",
    $params
);

$pageTitle = '領取紀錄';
$active = 'history';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m">領取紀錄</h2>
    <p class="sub body-l"><?= $q !== '' ? '找到 ' . count($rows) . ' 件' : '你以前的包裹，共 ' . count($rows) . ' 件' ?></p>
  </div>
</div>
<section class="card">
  <form method="get" class="card-body" style="padding-top:16px">
    <label class="search">
      <md-icon>search</md-icon>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜尋追蹤號碼或物流商">
      <?php if ($q !== ''): ?><md-icon-button href="<?= url('resident/history.php') ?>" aria-label="清除搜尋"><md-icon>close</md-icon></md-icon-button><?php endif ?>
    </label>
  </form>
  <?php if (!$rows): ?>
    <div class="empty"><md-icon><?= $q !== '' ? 'search_off' : 'history' ?></md-icon><div class="body-l"><?= $q !== '' ? '找不到符合「' . e($q) . '」的包裹' : '還沒有領過包裹' ?></div></div>
  <?php else: ?>
  <div class="list" data-stagger>
    <?php foreach ($rows as $p):
      $waited = $p['waited_hours'] === null ? '' : ($p['waited_hours'] < 24 ? (int) $p['waited_hours'] . ' 小時' : round($p['waited_hours'] / 24, 1) . ' 天'); ?>
      <div class="li rise">
        <span class="lead <?= $p['status'] === 'returned' ? '' : 'ok' ?>"><md-icon><?= $p['status'] === 'returned' ? 'assignment_return' : 'task_alt' ?></md-icon></span>
        <span class="main-txt">
          <span class="hl" style="display:block"><?= e($p['carrier_name']) ?>・<?= SIZE_LABEL[$p['size']] ?>件</span>
          <span class="sp body-m" style="display:block"><md-icon style="--md-icon-size:14px;vertical-align:-2px">tag</md-icon> <?= e($p['tracking_no']) ?></span>
          <span class="sp body-m">
            <?php if ($p['status'] === 'returned'): ?>
              太久沒領，已退回物流
            <?php else: ?>
              <?= e(fmt_time($p['picked_at'])) ?> 領取<?= $waited ? '・放了 ' . $waited : '' ?>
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
