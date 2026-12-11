<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('admin');
refresh_overdue();

/* 退回物流 */
if (is_post() && ($_POST['action'] ?? '') === 'return') {
    check_csrf();
    $n = db_exec(
        "UPDATE packages SET status = 'returned' WHERE package_id = ? AND status IN ('pending','overdue')",
        [(int) $_POST['package_id']]
    );
    flash($n ? '已標記為退回物流' : '這件包裹不能退回', $n ? 'ok' : 'err');
    redirect('admin/packages.php?' . ($_POST['back'] ?? ''));
}

$status   = $_GET['status'] ?? '';
$shelf    = (int) ($_GET['shelf'] ?? 0);
$carrier  = (int) ($_GET['carrier'] ?? 0);
$building = (int) ($_GET['building'] ?? 0);
$q        = trim($_GET['q'] ?? '');
$from     = $_GET['from'] ?? '';
$to       = $_GET['to'] ?? '';
$page     = max(1, (int) ($_GET['page'] ?? 1));
$perPage  = 20;

// 每格貨架目前在架上幾件（給貨架選單用）
$shelves = db_all("SELECT * FROM v_location_usage ORDER BY code");
$shelfRow = null;
foreach ($shelves as $s) if ((int) $s['location_id'] === $shelf) $shelfRow = $s;
if (!$shelfRow) $shelf = 0;
if ($shelf) $status = '';   // 選了貨架就只看架上的，不跟狀態標籤疊加

$where = [];
$params = [];
if ($shelf) {
    $where[] = "p.location_id = ? AND p.status IN ('pending','overdue')";
    $params[] = $shelf;
}
if (isset(STATUS_LABEL[$status])) { $where[] = 'p.status = ?'; $params[] = $status; }
if ($carrier)  { $where[] = 'p.carrier_id = ?'; $params[] = $carrier; }
if ($building) { $where[] = 'rm.building_id = ?'; $params[] = $building; }
if ($q !== '') {
    // 取件碼只有住戶看得到，所以這裡不能用取件碼搜尋
    $where[] = '(r.name LIKE ? OR r.student_no LIKE ? OR p.tracking_no LIKE ? OR rm.room_no LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'p.arrived_at >= ?'; $params[] = $from; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $where[] = 'p.arrived_at < ? + INTERVAL 1 DAY'; $params[] = $to; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$base = "FROM packages p
         JOIN residents r         ON r.resident_id = p.resident_id
         JOIN rooms rm            ON rm.room_id = r.room_id
         JOIN buildings b         ON b.building_id = rm.building_id
         JOIN carriers c          ON c.carrier_id = p.carrier_id
         JOIN storage_locations l ON l.location_id = p.location_id
         LEFT JOIN pickup_records pr ON pr.package_id = p.package_id
         $whereSql";

$total = (int) db_value("SELECT COUNT(*) $base", $params);
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$rows = db_all(
    "SELECT p.*, r.name AS resident_name, r.student_no, b.name AS building_name, rm.room_no,
            c.name AS carrier_name, l.code AS location_code,
            pr.picked_at
     $base
     ORDER BY p.arrived_at DESC
     LIMIT $perPage OFFSET " . (($page - 1) * $perPage),
    $params
);

$counts = [];
foreach (db_all("SELECT status, COUNT(*) AS n FROM packages GROUP BY status") as $r) $counts[$r['status']] = (int) $r['n'];
$carriers = db_all("SELECT * FROM carriers ORDER BY carrier_id");
$buildings = db_all("SELECT * FROM buildings ORDER BY building_id");

$qs = $_GET;
unset($qs['page']);
$back = http_build_query($qs);
$link = function (array $change) use ($qs) {
    $n = array_filter(array_merge($qs, $change), fn($v) => $v !== '' && $v !== null && $v !== 0);
    return url('admin/packages.php' . ($n ? '?' . http_build_query($n) : ''));
};
$advanced = $carrier || $building || $from || $to;

$pageTitle = '包裹清單';
$active = 'packages';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m">包裹清單</h2>
    <p class="sub body-l"><?= $where ? '符合條件的有 ' . $total . ' 件' : '全部 ' . $total . ' 件包裹' ?></p>
  </div>
</div>

<section class="card">
  <form method="get" class="card-body" style="padding-top:16px" id="filter-form">
    <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif ?>
    <?php if ($shelf): ?><input type="hidden" name="shelf" value="<?= $shelf ?>"><?php endif ?>
    <label class="search">
      <md-icon>search</md-icon>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜尋姓名、學號、房號或追蹤號碼">
      <?php if ($q !== ''): ?><md-icon-button href="<?= $link(['q' => '', 'page' => '']) ?>" aria-label="清除搜尋"><md-icon>close</md-icon></md-icon-button><?php endif ?>
    </label>
    <div class="chips" style="margin-top:16px">
      <?php $allOn = $status === '' && !$shelf; ?>
      <a class="chip-link <?= $allOn ? 'on' : '' ?>" href="<?= $link(['status' => '', 'shelf' => '', 'page' => '']) ?>"><?php if ($allOn): ?><md-icon style="--md-icon-size:18px">check</md-icon><?php endif ?>全部</a>
      <?php foreach (STATUS_LABEL as $k => $v): ?>
        <a class="chip-link <?= $status === $k ? 'on' : '' ?>" href="<?= $link(['status' => $k, 'shelf' => '', 'page' => '']) ?>">
          <?php if ($status === $k): ?><md-icon style="--md-icon-size:18px">check</md-icon><?php endif ?>
          <?= $v ?> <span class="cnt"><?= $counts[$k] ?? 0 ?></span>
        </a>
      <?php endforeach ?>
      <span style="position:relative">
        <button type="button" class="chip-link <?= $shelf ? 'on' : '' ?>" id="shelf-chip" aria-haspopup="menu">
          <?php if ($shelf): ?><md-icon style="--md-icon-size:18px">check</md-icon><?php endif ?>
          貨架<?= $shelfRow ? ' ' . e($shelfRow['code']) : '' ?>
          <md-icon style="--md-icon-size:18px">arrow_drop_down</md-icon>
        </button>
        <md-menu id="shelf-menu" anchor="shelf-chip" positioning="popover">
          <?php foreach ($shelves as $s): ?>
            <md-menu-item href="<?= $link(['shelf' => $s['location_id'], 'status' => '', 'page' => '']) ?>" <?= $shelf === (int) $s['location_id'] ? 'selected' : '' ?>>
              <div slot="headline"><?= e($s['code']) ?>・<?= SIZE_LABEL[$s['size_type']] ?>件</div>
              <div slot="trailing-supporting-text"><?= (int) $s['used'] ?> / <?= (int) $s['capacity'] ?></div>
            </md-menu-item>
          <?php endforeach ?>
        </md-menu>
      </span>
    </div>
    <?php if ($shelfRow): ?>
      <p class="body-m variant" style="margin:12px 0 0">貨架 <?= e($shelfRow['code']) ?> 目前在架上 <?= (int) $shelfRow['used'] ?> 件（容量 <?= (int) $shelfRow['capacity'] ?>）</p>
    <?php endif ?>
  </form>
  <script type="module">
    const chip = document.getElementById('shelf-chip');
    const menu = document.getElementById('shelf-menu');
    chip.addEventListener('click', () => { menu.open = !menu.open; });
  </script>

  <details class="more" <?= $advanced ? 'open' : '' ?>>
    <summary><md-icon>expand_more</md-icon>更多篩選<?= $advanced ? '（使用中）' : '' ?></summary>
    <div class="more-body">
      <md-outlined-select label="物流商" name="carrier" form="filter-form">
        <md-select-option value="" <?= !$carrier ? 'selected' : '' ?>><div slot="headline">全部</div></md-select-option>
        <?php foreach ($carriers as $c): ?>
          <md-select-option value="<?= $c['carrier_id'] ?>" <?= $carrier === (int) $c['carrier_id'] ? 'selected' : '' ?>><div slot="headline"><?= e($c['name']) ?></div></md-select-option>
        <?php endforeach ?>
      </md-outlined-select>
      <md-outlined-select label="宿舍" name="building" form="filter-form">
        <md-select-option value="" <?= !$building ? 'selected' : '' ?>><div slot="headline">全部</div></md-select-option>
        <?php foreach ($buildings as $b): ?>
          <md-select-option value="<?= $b['building_id'] ?>" <?= $building === (int) $b['building_id'] ? 'selected' : '' ?>><div slot="headline"><?= e($b['name']) ?></div></md-select-option>
        <?php endforeach ?>
      </md-outlined-select>
      <md-outlined-text-field type="date" label="到件日期從" name="from" value="<?= e($from) ?>" form="filter-form"></md-outlined-text-field>
      <md-outlined-text-field type="date" label="到" name="to" value="<?= e($to) ?>" form="filter-form"></md-outlined-text-field>
      <div class="f-actions" style="grid-column:1/-1;margin:0">
        <md-filled-tonal-button type="submit" form="filter-form"><md-icon slot="icon">filter_list</md-icon>套用篩選</md-filled-tonal-button>
        <?php if ($advanced): ?><md-text-button href="<?= $link(['carrier' => '', 'building' => '', 'from' => '', 'to' => '', 'page' => '']) ?>">清除篩選</md-text-button><?php endif ?>
      </div>
    </div>
  </details>

  <?php if (!$rows): ?>
    <div class="empty" style="border-top:1px solid var(--md-sys-color-outline-variant)"><md-icon>inventory_2</md-icon><div class="body-l">沒有符合條件的包裹</div></div>
  <?php else: ?>
  <div class="dt-wrap" style="border-top:1px solid var(--md-sys-color-outline-variant)">
    <table class="dt stackable">
      <thead>
        <tr><th>貨架</th><th>收件人</th><th>物流</th><th>到件</th><th>狀態</th><th>領取</th><th></th></tr>
      </thead>
      <tbody data-stagger>
      <?php foreach ($rows as $p): $onShelf = in_array($p['status'], ['pending', 'overdue'], true); ?>
        <tr>
          <td data-l="貨架"><span class="shelf-tag"><?= e($p['location_code']) ?></span></td>
          <td data-l="收件人" class="nowrap"><?= e($p['resident_name']) ?><span class="sub"><?= e($p['building_name'] . ' ' . $p['room_no']) ?></span></td>
          <td data-l="物流"><?= e($p['carrier_name']) ?>・<?= SIZE_LABEL[$p['size']] ?>件<span class="sub"><?= e($p['tracking_no']) ?><?= $p['note'] ? '・' . e($p['note']) : '' ?></span></td>
          <td data-l="到件" class="nowrap"><?= e(fmt_time($p['arrived_at'])) ?></td>
          <td data-l="狀態"><?= status_badge($p['status']) ?></td>
          <td data-l="領取" class="nowrap">
            <?php if ($p['picked_at']): ?>
              <?= e(fmt_time($p['picked_at'])) ?>
            <?php else: ?><span class="variant">—</span><?php endif ?>
          </td>
          <td class="act">
            <?php if ($onShelf): ?>
              <?php if ($p['status'] === 'overdue'): ?>
              <form method="post" style="display:inline" data-confirm="退回這件包裹？" data-confirm-icon="assignment_return"
                    data-confirm-text="<?= e($p['resident_name']) ?> 的 <?= e($p['carrier_name']) ?> 包裹會標記為「已退回物流」，取件碼會失效。" data-confirm-ok="退回">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="return">
                <input type="hidden" name="package_id" value="<?= $p['package_id'] ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <md-icon-button type="submit" aria-label="退回物流" title="退回物流"><md-icon>assignment_return</md-icon></md-icon-button>
              </form>
              <?php endif ?>
            <?php endif ?>
          </td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
    <div class="card-head" style="border-top:1px solid var(--md-sys-color-outline-variant)">
      <span class="body-m variant">第 <?= $page ?> / <?= $pages ?> 頁</span>
      <div class="f-actions" style="margin:0">
        <md-icon-button <?= $page > 1 ? 'href="' . $link(['page' => $page - 1]) . '"' : 'disabled' ?> aria-label="上一頁"><md-icon>chevron_left</md-icon></md-icon-button>
        <md-icon-button <?= $page < $pages ? 'href="' . $link(['page' => $page + 1]) . '"' : 'disabled' ?> aria-label="下一頁"><md-icon>chevron_right</md-icon></md-icon-button>
      </div>
    </div>
  <?php endif ?>
  <?php endif ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
