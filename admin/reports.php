<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('admin');
refresh_overdue();

$days = in_array((int) ($_GET['days'] ?? 14), [7, 14, 30], true) ? (int) ($_GET['days'] ?? 14) : 14;
$since = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

/* 每日到件數（GROUP BY 日期，沒資料的日子補 0） */
$daily = [];
for ($i = $days - 1; $i >= 0; $i--) $daily[date('Y-m-d', strtotime("-$i days"))] = 0;
foreach (db_all("SELECT DATE(arrived_at) AS d, COUNT(*) AS n FROM packages WHERE arrived_at >= ? GROUP BY DATE(arrived_at)", [$since]) as $r) {
    $daily[$r['d']] = (int) $r['n'];
}
$dailyMax = max(1, max($daily));

/* 總結 */
$sum = db_one(
    "SELECT COUNT(*) AS total,
            SUM(p.status = 'picked') AS picked,
            AVG(CASE WHEN pr.picked_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, p.arrived_at, pr.picked_at) END) / 60 AS avg_hours,
            SUM(p.status IN ('overdue','returned')
                OR TIMESTAMPDIFF(DAY, p.arrived_at, pr.picked_at) >= ?) AS late,
            SUM(pr.is_proxy = 1) AS proxy
     FROM packages p
     LEFT JOIN pickup_records pr ON pr.package_id = p.package_id
     WHERE p.arrived_at >= ?",
    [OVERDUE_DAYS, $since]
);
$total = max(1, (int) $sum['total']);

/* 各物流商 */
$byCarrier = db_all(
    "SELECT c.name, COUNT(p.package_id) AS n,
            AVG(TIMESTAMPDIFF(MINUTE, p.arrived_at, pr.picked_at)) / 60 AS avg_hours
     FROM carriers c
     LEFT JOIN packages p        ON p.carrier_id = c.carrier_id AND p.arrived_at >= ?
     LEFT JOIN pickup_records pr ON pr.package_id = p.package_id
     GROUP BY c.carrier_id, c.name
     ORDER BY n DESC",
    [$since]
);
$carrierMax = max(1, max(array_column($byCarrier, 'n')));

/* 各宿舍目前架上件數 */
$byBuilding = db_all(
    "SELECT b.name, COUNT(p.package_id) AS n, SUM(p.status = 'overdue') AS overdue
     FROM buildings b
     LEFT JOIN rooms rm     ON rm.building_id = b.building_id
     LEFT JOIN residents r  ON r.room_id = rm.room_id
     LEFT JOIN packages p   ON p.resident_id = r.resident_id AND p.status IN ('pending','overdue')
     GROUP BY b.building_id, b.name
     ORDER BY b.building_id"
);

/* 住戶通常幾點來領 */
$hours = array_fill(0, 24, 0);
foreach (db_all("SELECT HOUR(picked_at) AS h, COUNT(*) AS n FROM pickup_records WHERE picked_at >= ? GROUP BY HOUR(picked_at)", [$since]) as $r) {
    $hours[(int) $r['h']] = (int) $r['n'];
}
$hourMax = max(1, max($hours));

/* 最常收包裹的住戶 */
$top = db_all(
    "SELECT r.name, b.name AS building_name, rm.room_no, COUNT(*) AS n
     FROM packages p
     JOIN residents r ON r.resident_id = p.resident_id
     JOIN rooms rm ON rm.room_id = r.room_id
     JOIN buildings b ON b.building_id = rm.building_id
     WHERE p.arrived_at >= ?
     GROUP BY r.resident_id, r.name, b.name, rm.room_no
     HAVING COUNT(*) >= 2
     ORDER BY n DESC, r.name
     LIMIT 5",
    [$since]
);


$pageTitle = '報表';
$active = 'reports';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m">報表</h2>
    <p class="sub body-l"><?= date('n/j', strtotime($since)) ?> 到今天，共 <?= (int) $sum['total'] ?> 件包裹</p>
  </div>
  <nav class="seg" aria-label="期間">
    <?php foreach ([7, 14, 30] as $d): ?>
      <a href="?days=<?= $d ?>" class="<?= $d === $days ? 'on' : '' ?>"<?= $d === $days ? ' aria-current="page"' : '' ?>><md-icon class="chk">check</md-icon>近 <?= $d ?> 天</a>
    <?php endforeach ?>
  </nav>
</div>

<div class="stats" data-stagger>
  <div class="stat rise"><span class="ico"><md-icon>move_to_inbox</md-icon></span>
    <span><span class="n" style="display:block"><?= (int) $sum['total'] ?></span><span class="t">到件</span></span></div>
  <div class="stat rise"><span class="ico"><md-icon>timer</md-icon></span>
    <span><span class="n" style="display:block"><?= $sum['avg_hours'] !== null ? number_format((float) $sum['avg_hours'], 1) : '—' ?></span><span class="t">平均幾小時被領走</span></span></div>
  <div class="stat rise <?= $sum['late'] / $total > .15 ? 'is-alert' : '' ?>"><span class="ico"><md-icon>schedule</md-icon></span>
    <span><span class="n" style="display:block"><?= round($sum['late'] / $total * 100) ?>%</span><span class="t">放超過 <?= OVERDUE_DAYS ?> 天</span></span></div>
  <div class="stat rise is-ok"><span class="ico"><md-icon>handshake</md-icon></span>
    <span><span class="n" style="display:block"><?= (int) $sum['proxy'] ?></span><span class="t">件由室友代領</span></span></div>
</div>

<div class="stack">
  <section class="card">
    <div class="card-head"><h2>每天到件數</h2><span class="body-s variant">灰色是今天</span></div>
    <div class="card-body">
      <div class="cols">
        <?php $i = 0; foreach ($daily as $d => $n): ?>
          <div class="col <?= $d === date('Y-m-d') ? 'today' : '' ?>" title="<?= e(date('n/j', strtotime($d))) ?>：<?= $n ?> 件">
            <span class="v"><?= $n ?: '' ?></span>
            <span class="stick" style="height:<?= round($n / $dailyMax * 150) ?>px;--i:<?= $i++ ?>"></span>
            <span class="d"><?= $days <= 14 || (int) date('j', strtotime($d)) % 3 === 1 ? date('n/j', strtotime($d)) : '' ?></span>
          </div>
        <?php endforeach ?>
      </div>
    </div>
  </section>

  <div class="grid cols-2 stretch">
    <section class="card">
      <div class="card-head"><h2>各物流商</h2><span class="body-s variant">件數</span></div>
      <div class="card-body">
        <div class="hbars">
          <?php foreach ($byCarrier as $i => $c): ?>
            <div class="hbar">
              <span class="body-m"><?= e($c['name']) ?></span>
              <span class="track"><span class="fill" style="display:block;width:<?= round($c['n'] / $carrierMax * 100) ?>%;--i:<?= $i ?>"></span></span>
              <span class="num"><?= (int) $c['n'] ?></span>
            </div>
          <?php endforeach ?>
        </div>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2>住戶幾點來領</h2><span class="body-s variant">可以用來排櫃台班</span></div>
      <div class="card-body">
        <div class="cols" style="height:170px;gap:3px">
          <?php foreach ($hours as $h => $n): ?>
            <div class="col" title="<?= $h ?> 點：<?= $n ?> 件">
              <span class="stick" style="height:<?= round($n / $hourMax * 130) ?>px;--i:<?= $h ?>;border-radius:4px 4px 1px 1px"></span>
              <span class="d"><?= $h % 3 === 0 ? $h : '' ?></span>
            </div>
          <?php endforeach ?>
        </div>
      </div>
    </section>
  </div>

  <div class="grid cols-3 stretch">
    <section class="card">
      <div class="card-head"><h2>平均多久被領走</h2><span class="body-s variant">依物流商</span></div>
      <div class="list">
        <?php foreach ($byCarrier as $c): if ($c['avg_hours'] === null) continue; ?>
          <div class="li" style="min-height:56px">
            <span class="main-txt"><span class="hl" style="display:block"><?= e($c['name']) ?></span></span>
            <span class="title-m"><?= number_format((float) $c['avg_hours'], 1) ?> 小時</span>
          </div>
        <?php endforeach ?>
      </div>
    </section>

      <section class="card">
        <div class="card-head"><h2>各宿舍目前架上</h2></div>
        <div class="list">
          <?php foreach ($byBuilding as $b): ?>
            <div class="li" style="min-height:56px">
              <span class="lead"><md-icon>apartment</md-icon></span>
              <span class="main-txt"><span class="hl" style="display:block"><?= e($b['name']) ?></span></span>
              <span class="trail"><span class="title-m" style="color:var(--md-sys-color-on-surface)"><?= (int) $b['n'] ?> 件</span>
                <?php if ($b['overdue']): ?><span class="pill pill-overdue">逾期 <?= (int) $b['overdue'] ?></span><?php endif ?></span>
            </div>
          <?php endforeach ?>
        </div>
      </section>

      <section class="card">
        <div class="card-head"><h2>包裹最多的住戶</h2></div>
        <?php if (!$top): ?>
          <div class="empty">這段期間沒有人收超過 1 件</div>
        <?php else: ?>
        <div class="list">
          <?php foreach ($top as $i => $t): ?>
            <div class="li" style="min-height:56px">
              <span class="lead"><?= $i + 1 ?></span>
              <span class="main-txt"><span class="hl" style="display:block"><?= e($t['name']) ?></span><span class="sp body-m"><?= e($t['building_name'] . ' ' . $t['room_no']) ?></span></span>
              <span class="title-m"><?= (int) $t['n'] ?> 件</span>
            </div>
          <?php endforeach ?>
        </div>
        <?php endif ?>
      </section>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
