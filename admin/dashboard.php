<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('admin');
refresh_overdue();

$t = db_one(
    "SELECT SUM(status = 'pending') AS pending,
            SUM(status = 'overdue') AS overdue,
            SUM(DATE(arrived_at) = CURDATE()) AS today_in
     FROM packages"
);
$todayOut = (int) db_value("SELECT COUNT(*) FROM pickup_records WHERE DATE(picked_at) = CURDATE()");
$racks = db_all("SELECT * FROM v_location_usage ORDER BY code");
$recent = db_all("SELECT * FROM v_shelf_packages ORDER BY arrived_at DESC LIMIT 6");
$overdueList = db_all("SELECT * FROM v_shelf_packages WHERE status = 'overdue' ORDER BY arrived_at LIMIT 6");

$hour = (int) date('G');
$hello = $hour < 11 ? '早安' : ($hour < 18 ? '午安' : '晚安');

$pageTitle = '總覽';
$active = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m"><?= $hello ?>，<?= e($me['name']) ?></h2>
    <p class="sub body-l"><?= date('n 月 j 日') ?> 星期<?= ['日','一','二','三','四','五','六'][date('w')] ?>・架上共 <?= (int) $t['pending'] + (int) $t['overdue'] ?> 件包裹</p>
  </div>
  <div class="actions">
    <md-outlined-button href="<?= url('admin/pickup.php') ?>"><md-icon slot="icon">outbox</md-icon>有人來領</md-outlined-button>
    <md-filled-button class="hide-compact" href="<?= url('admin/package_new.php') ?>"><md-icon slot="icon">add</md-icon>登記包裹</md-filled-button>
  </div>
</div>

<div class="stats" data-stagger>
  <a class="stat is-pending rise" href="<?= url('admin/packages.php?status=pending') ?>" style="color:inherit;text-decoration:none">
    <md-ripple></md-ripple>
    <span class="ico"><md-icon>inventory_2</md-icon></span>
    <span><span class="n" style="display:block"><?= (int) $t['pending'] ?></span><span class="t">待領</span></span>
  </a>
  <a class="stat <?= $t['overdue'] ? 'is-alert' : '' ?> rise" href="<?= url('admin/packages.php?status=overdue') ?>" style="color:inherit;text-decoration:none">
    <md-ripple></md-ripple>
    <span class="ico"><md-icon>schedule</md-icon></span>
    <span><span class="n" style="display:block"><?= (int) $t['overdue'] ?></span><span class="t">逾期（超過 <?= OVERDUE_DAYS ?> 天）</span></span>
  </a>
  <div class="stat rise">
    <span class="ico"><md-icon>move_to_inbox</md-icon></span>
    <span><span class="n" style="display:block"><?= (int) $t['today_in'] ?></span><span class="t">今天到件</span></span>
  </div>
  <div class="stat is-ok rise">
    <span class="ico"><md-icon>task_alt</md-icon></span>
    <span><span class="n" style="display:block"><?= $todayOut ?></span><span class="t">今天領走</span></span>
  </div>
</div>

<div class="grid cols-2 stretch">
    <section class="card">
      <div class="card-head">
        <h2>最近到件</h2>
        <md-text-button href="<?= url('admin/packages.php') ?>">查看全部</md-text-button>
      </div>
      <?php if (!$recent): ?>
        <div class="empty"><md-icon>inventory_2</md-icon>架上沒有包裹</div>
      <?php else: ?>
      <div class="list">
        <?php foreach ($recent as $p): ?>
          <a class="li go" href="<?= url('admin/packages.php?q=' . urlencode($p['student_no'])) ?>">
            <md-ripple></md-ripple>
            <span class="lead shelf"><?= e($p['location_code']) ?></span>
            <span class="main-txt">
              <span class="hl" style="display:block"><?= e($p['resident_name']) ?></span>
              <span class="sp body-m"><?= e($p['building_name'] . ' ' . $p['room_no'] . '・' . $p['carrier_name']) ?></span>
            </span>
            <span class="trail"><?= e(ago($p['arrived_at'])) ?><?= status_badge($p['status']) ?></span>
          </a>
        <?php endforeach ?>
      </div>
      <?php endif ?>
    </section>

    <section class="card">
      <div class="card-head">
        <h2>放最久的逾期包裹</h2>
        <?php if ($overdueList): ?><md-text-button href="<?= url('admin/packages.php?status=overdue') ?>">處理逾期</md-text-button><?php endif ?>
      </div>
      <?php if (!$overdueList): ?>
        <div class="empty"><md-icon>task_alt</md-icon>沒有逾期的包裹</div>
      <?php else: ?>
      <div class="list">
        <?php foreach ($overdueList as $p): ?>
          <a class="li go" href="<?= url('admin/packages.php?q=' . urlencode($p['student_no'])) ?>">
            <md-ripple></md-ripple>
            <span class="lead err"><?= initial($p['resident_name']) ?></span>
            <span class="main-txt">
              <span class="hl" style="display:block"><?= e($p['resident_name']) ?>・<?= e($p['location_code']) ?></span>
              <span class="sp body-m"><md-icon style="--md-icon-size:14px;vertical-align:-2px">call</md-icon> <?= e($p['phone']) ?></span>
            </span>
            <span class="trail"><span class="title-s" style="color:var(--md-sys-color-error)"><?= (int) $p['days_waiting'] ?> 天</span></span>
          </a>
        <?php endforeach ?>
      </div>
      <?php endif ?>
    </section>
</div>

  <section class="card section">
    <div class="card-head">
      <h2>貨架使用量</h2>
      <span class="body-s variant">放滿會變紅色</span>
    </div>
    <div class="card-body">
      <div class="rack">
        <?php foreach ($racks as $i => $r):
          $ratio = $r['used'] / $r['capacity'];
          $cls = $ratio >= 1 ? 'is-full' : ($ratio >= .7 ? 'is-high' : ''); ?>
          <div class="shelf <?= $cls ?>">
            <div class="shelf-top">
              <b><?= e($r['code']) ?></b>
              <span class="body-s variant"><?= (int) $r['used'] ?>/<?= (int) $r['capacity'] ?></span>
            </div>
            <div class="meter"><i style="width:<?= round(min(1, $ratio) * 100) ?>%;--i:<?= $i ?>"></i></div>
            <div class="body-s variant" style="margin-top:6px"><?= SIZE_LABEL[$r['size_type']] ?>件</div>
          </div>
        <?php endforeach ?>
      </div>
    </div>
  </section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
