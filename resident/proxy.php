<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('resident');

$myShelf = db_all(
    "SELECT package_id, carrier_name, location_code, pickup_code FROM v_shelf_packages WHERE resident_id = ? ORDER BY arrived_at",
    [$me['id']]
);

$f = ['student_no' => '', 'package_id' => '', 'valid_until' => date('Y-m-d', strtotime('+14 days'))];
$errors = [];

if (is_post()) {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'revoke') {
        db_exec("DELETE FROM proxy_authorizations WHERE auth_id = ? AND owner_id = ?", [(int) $_POST['auth_id'], $me['id']]);
        flash('已取消授權');
        redirect('resident/proxy.php');
    }

    if ($action === 'add') {
        foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');
        $proxy = db_one("SELECT resident_id, name FROM residents WHERE student_no = ? AND is_active = 1", [strtoupper($f['student_no'])]);
        $packageId = $f['package_id'] === '' ? null : (int) $f['package_id'];

        if (!$proxy) $errors[] = '找不到這個學號的住戶';
        elseif ((int) $proxy['resident_id'] === $me['id']) $errors[] = '不能授權給自己';
        if ($packageId !== null && !in_array($packageId, array_map('intval', array_column($myShelf, 'package_id')), true)) {
            $errors[] = '只能指定你目前在櫃台的包裹';
        }
        $ts = strtotime($f['valid_until']);
        if (!$ts || $ts < strtotime('today') || $ts > strtotime('+90 days')) $errors[] = '有效期限要在今天到 90 天內';

        if (!$errors) {
            db_exec(
                "INSERT INTO proxy_authorizations (owner_id, proxy_id, package_id, valid_until) VALUES (?, ?, ?, ?)",
                [$me['id'], $proxy['resident_id'], $packageId, date('Y-m-d', $ts)]
            );
            db_exec(
                "INSERT INTO notifications (resident_id, package_id, type, message) VALUES (?, ?, 'proxy', ?)",
                [$proxy['resident_id'], $packageId,
                 $me['name'] . ' 授權你幫忙代領' . ($packageId ? '一件包裹' : '所有包裹') . '，到 ' . date('n/j', $ts) . ' 為止']
            );
            flash("已授權 {$proxy['name']} 代領");
            redirect('resident/proxy.php');
        }
    }
}

$given = db_all(
    "SELECT a.*, r.name, r.student_no, p.pickup_code, c.name AS carrier_name
     FROM proxy_authorizations a
     JOIN residents r ON r.resident_id = a.proxy_id
     LEFT JOIN packages p ON p.package_id = a.package_id
     LEFT JOIN carriers c ON c.carrier_id = p.carrier_id
     WHERE a.owner_id = ?
     ORDER BY a.valid_until >= CURDATE() DESC, a.valid_until DESC",
    [$me['id']]
);
$received = db_all(
    "SELECT a.*, r.name, r.student_no
     FROM proxy_authorizations a JOIN residents r ON r.resident_id = a.owner_id
     WHERE a.proxy_id = ? AND a.valid_until >= CURDATE()
     ORDER BY a.valid_until",
    [$me['id']]
);


$pageTitle = '代領授權';
$active = 'proxy';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m">代領授權</h2>
    <p class="sub body-l">沒空去櫃台時，可以讓室友或同學幫你領。櫃台會核對對方的學生證。</p>
  </div>
</div>

<div class="grid cols-2">
  <div class="stack">
    <section class="card">
      <div class="card-head"><h2>我授權的人</h2></div>
      <?php if (!$given): ?>
        <div class="empty"><md-icon>group_add</md-icon><div class="body-l">還沒有授權任何人</div></div>
      <?php else: ?>
      <div class="list">
        <?php foreach ($given as $a): $valid = $a['valid_until'] >= date('Y-m-d'); ?>
          <div class="li" style="<?= $valid ? '' : 'opacity:.6' ?>">
            <span class="lead"><?= e(initial($a['name'])) ?></span>
            <span class="main-txt">
              <span class="hl" style="display:block"><?= e($a['name']) ?> <span class="body-m variant"><?= e($a['student_no']) ?></span></span>
              <span class="sp body-m"><?= $a['package_id'] ? e($a['carrier_name']) . ' 包裹（取件碼 ' . e($a['pickup_code']) . '）' : '我所有的包裹' ?>・<?= $valid ? '到 ' . e(date('n/j', strtotime($a['valid_until']))) . ' 為止' : '已過期' ?></span>
            </span>
            <form method="post" data-confirm="<?= $valid ? '取消對 ' . e($a['name']) . ' 的授權？' : '刪除這筆過期授權？' ?>" data-confirm-icon="person_remove"
                  data-confirm-text="<?= $valid ? '取消後對方就不能再幫你領包裹。' : '' ?>" data-confirm-ok="<?= $valid ? '取消授權' : '刪除' ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="revoke">
              <input type="hidden" name="auth_id" value="<?= $a['auth_id'] ?>">
              <md-icon-button type="submit" aria-label="取消授權" title="<?= $valid ? '取消授權' : '刪除' ?>"><md-icon><?= $valid ? 'person_remove' : 'delete' ?></md-icon></md-icon-button>
            </form>
          </div>
        <?php endforeach ?>
      </div>
      <?php endif ?>
    </section>

    <section class="card">
      <div class="card-head"><h2>授權我代領的人</h2></div>
      <?php if (!$received): ?>
        <div class="empty"><md-icon>handshake</md-icon><div class="body-l">目前沒有人授權你代領</div></div>
      <?php else: ?>
      <div class="list">
        <?php foreach ($received as $a): ?>
          <a class="li go" href="<?= url('resident/index.php') ?>">
            <md-ripple></md-ripple>
            <span class="lead"><?= e(initial($a['name'])) ?></span>
            <span class="main-txt">
              <span class="hl" style="display:block"><?= e($a['name']) ?></span>
              <span class="sp body-m"><?= $a['package_id'] ? '指定一件包裹' : '所有包裹' ?>・到 <?= e(date('n/j', strtotime($a['valid_until']))) ?> 為止</span>
            </span>
          </a>
        <?php endforeach ?>
      </div>
      <?php endif ?>
    </section>
  </div>

  <form method="post" class="card" novalidate>
    <div class="card-head"><h2>新增授權</h2></div>
    <div class="card-body">
      <?php if ($errors): ?>
        <div class="banner"><md-icon>error</md-icon><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach ?></ul></div>
      <?php endif ?>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="f-row">
        <md-outlined-text-field name="student_no" label="對方的學號" value="<?= e($f['student_no']) ?>" required>
          <md-icon slot="leading-icon">badge</md-icon>
        </md-outlined-text-field>
      </div>
      <div class="f-row">
        <md-outlined-select name="package_id" label="可以領哪些">
          <md-select-option value="" <?= $f['package_id'] === '' ? 'selected' : '' ?>>
            <div slot="headline">我所有的包裹</div><div slot="supporting-text">包含之後才到的</div>
          </md-select-option>
          <?php foreach ($myShelf as $p): ?>
            <md-select-option value="<?= $p['package_id'] ?>" <?= (string) $p['package_id'] === $f['package_id'] ? 'selected' : '' ?>>
              <div slot="headline">只有這件：<?= e($p['carrier_name']) ?></div>
              <div slot="supporting-text"><?= e($p['location_code']) ?>・取件碼 <?= e($p['pickup_code']) ?></div>
            </md-select-option>
          <?php endforeach ?>
        </md-outlined-select>
      </div>
      <div class="f-row">
        <span class="f-label">有效多久</span>
        <div class="chips" style="margin-bottom:12px" id="quick-days">
          <?php foreach ([3 => '3 天', 7 => '1 週', 14 => '2 週', 30 => '1 個月'] as $d => $lbl): ?>
            <label class="chip"><input type="radio" name="_q" value="<?= $d ?>" <?= $f['valid_until'] === date('Y-m-d', strtotime("+$d days")) ? 'checked' : '' ?>><span><?= $lbl ?></span></label>
          <?php endforeach ?>
        </div>
        <md-outlined-text-field type="date" name="valid_until" id="valid_until" label="有效到" value="<?= e($f['valid_until']) ?>"
          min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+90 days')) ?>" required></md-outlined-text-field>
      </div>
      <md-filled-button type="submit" style="width:100%;height:48px"><md-icon slot="icon">handshake</md-icon>授權</md-filled-button>
    </div>
  </form>
</div>
<script type="module">
  const until = document.getElementById('valid_until');
  const fmt = (d) => d.toISOString().slice(0, 10);
  document.querySelectorAll('#quick-days input').forEach((r) => r.addEventListener('change', () => {
    const d = new Date(); d.setDate(d.getDate() + +r.value);
    until.value = fmt(new Date(d.getTime() - d.getTimezoneOffset() * 60000));
  }));
  until.addEventListener('input', () => document.querySelectorAll('#quick-days input').forEach((r) => (r.checked = false)));
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
