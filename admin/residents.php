<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('admin');

$rooms = db_all(
    "SELECT r.room_id, b.name AS building, r.room_no
     FROM rooms r JOIN buildings b ON b.building_id = r.building_id
     ORDER BY b.building_id, r.room_no"
);

$editId = (int) ($_GET['edit'] ?? 0);
$showForm = $editId || isset($_GET['new']);
$f = ['student_no' => '', 'name' => '', 'phone' => '', 'email' => '', 'room_id' => '', 'password' => ''];
$errors = [];

if ($editId && !is_post()) {
    $row = db_one("SELECT * FROM residents WHERE resident_id = ?", [$editId]);
    if (!$row) redirect('admin/residents.php');
    foreach ($f as $k => $_) $f[$k] = (string) ($row[$k] ?? '');
}

if (is_post()) {
    check_csrf();
    $action = $_POST['action'] ?? '';

    // 手動停權：跟逾期滿 3 次的自動停權完全一樣（停權 SUSPEND_DAYS 天、逾期次數歸零、寫停權通知）
    if ($action === 'suspend') {
        $rid = (int) $_POST['resident_id'];
        db()->begin_transaction();
        try {
            db_exec("UPDATE residents SET overdue_strikes = 0, suspended_until = NOW() + INTERVAL ? DAY WHERE resident_id = ?", [SUSPEND_DAYS, $rid]);
            $until = db_value("SELECT suspended_until FROM residents WHERE resident_id = ?", [$rid]);
            db_exec(
                "INSERT INTO notifications (resident_id, package_id, type, message) VALUES (?, NULL, 'suspended', ?)",
                [$rid, '帳號停權到 ' . date('n/j H:i', strtotime($until)) . '，這段期間櫃台不能幫你登記新包裹']
            );
            db()->commit();
        } catch (Throwable $ex) {
            db()->rollback();
            throw $ex;
        }
        flash('已停權 ' . SUSPEND_DAYS . ' 天');
        redirect('admin/residents.php?' . ($_POST['back'] ?? ''));
    }

    if ($action === 'unsuspend') {
        db_exec("UPDATE residents SET suspended_until = NULL WHERE resident_id = ?", [(int) $_POST['resident_id']]);
        flash('已解除停權');
        redirect('admin/residents.php?' . ($_POST['back'] ?? ''));
    }

    if ($action === 'save') {
        foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');
        $f['student_no'] = strtoupper($f['student_no']);
        if (!preg_match('/^[A-Z0-9]{6,20}$/', $f['student_no'])) $errors[] = '學號請填 6～20 個英文字母或數字。';
        if ($f['name'] === '') $errors[] = '請填姓名。';
        if (!preg_match('/^[0-9\-]{8,20}$/', $f['phone'])) $errors[] = '手機號碼格式不對。';
        if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Email 格式不對。';
        if (!db_value("SELECT COUNT(*) FROM rooms WHERE room_id = ?", [(int) $f['room_id']])) $errors[] = '請選擇房間。';
        if (!$editId && strlen($f['password']) < 6) $errors[] = '新住戶要設定至少 6 個字的密碼。';
        if ($editId && $f['password'] !== '' && strlen($f['password']) < 6) $errors[] = '新密碼至少 6 個字。';
        if (!$errors && db_value("SELECT COUNT(*) FROM residents WHERE student_no = ? AND resident_id <> ?", [$f['student_no'], $editId])) {
            $errors[] = '這個學號已經有人用了。';
        }

        if (!$errors) {
            if ($editId) {
                db_exec(
                    "UPDATE residents SET student_no = ?, name = ?, phone = ?, email = ?, room_id = ? WHERE resident_id = ?",
                    [$f['student_no'], $f['name'], $f['phone'], $f['email'] ?: null, (int) $f['room_id'], $editId]
                );
                if ($f['password'] !== '') {
                    db_exec("UPDATE residents SET password_hash = ? WHERE resident_id = ?", [password_hash($f['password'], PASSWORD_DEFAULT), $editId]);
                }
                flash("已更新 {$f['name']} 的資料");
            } else {
                db_exec(
                    "INSERT INTO residents (room_id, student_no, name, phone, email, password_hash) VALUES (?, ?, ?, ?, ?, ?)",
                    [(int) $f['room_id'], $f['student_no'], $f['name'], $f['phone'], $f['email'] ?: null, password_hash($f['password'], PASSWORD_DEFAULT)]
                );
                flash("已新增住戶 {$f['name']}");
            }
            redirect('admin/residents.php');
        }
        $showForm = true;
    }
}

$q = trim($_GET['q'] ?? '');
$params = [];
$whereSql = '';
if ($q !== '') {
    $whereSql = 'WHERE r.name LIKE ? OR r.student_no LIKE ? OR rm.room_no LIKE ? OR r.phone LIKE ?';
    $params = ["%$q%", "%$q%", "%$q%", "%$q%"];
}
$list = db_all(
    "SELECT r.*, b.name AS building_name, rm.room_no,
            (SELECT COUNT(*) FROM packages p WHERE p.resident_id = r.resident_id AND p.status IN ('pending','overdue')) AS on_shelf,
            (SELECT COUNT(*) FROM packages p WHERE p.resident_id = r.resident_id) AS total,
            r.suspended_until > NOW() AS is_suspended
     FROM residents r
     JOIN rooms rm ON rm.room_id = r.room_id
     JOIN buildings b ON b.building_id = rm.building_id
     $whereSql
     ORDER BY b.building_id, rm.room_no, r.name",
    $params
);
$back = http_build_query(['q' => $q]);

$pageTitle = '住戶';
$active = 'residents';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m">住戶</h2>
    <p class="sub body-l"><?= $q !== '' ? '符合「' . e($q) . '」的有 ' . count($list) . ' 位' : '共 ' . count($list) . ' 位住戶' ?></p>
  </div>
  <div class="actions">
    <md-filled-button id="btn-new"><md-icon slot="icon">person_add</md-icon>新增住戶</md-filled-button>
  </div>
</div>

<section class="card">
  <form method="get" class="card-body" style="padding-top:16px">
    <label class="search">
      <md-icon>search</md-icon>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜尋姓名、學號、房號或電話">
      <?php if ($q !== ''): ?><md-icon-button href="<?= url('admin/residents.php') ?>" aria-label="清除搜尋"><md-icon>close</md-icon></md-icon-button><?php endif ?>
    </label>
  </form>
  <?php if (!$list): ?>
    <div class="empty"><md-icon>person_search</md-icon><div class="body-l">沒有找到住戶</div></div>
  <?php else: ?>
  <div class="dt-wrap" style="border-top:1px solid var(--md-sys-color-outline-variant)">
    <table class="dt stackable">
      <thead><tr><th>住戶</th><th>房間</th><th>手機</th><th class="num">架上</th><th class="num">累計</th><th>帳號</th><th></th></tr></thead>
      <tbody data-stagger>
      <?php foreach ($list as $r):
        $json = json_encode(['id' => (int) $r['resident_id'], 'student_no' => $r['student_no'], 'name' => $r['name'],
                             'phone' => $r['phone'], 'email' => (string) $r['email'], 'room_id' => (string) $r['room_id']], JSON_UNESCAPED_UNICODE); ?>
        <tr>
          <td data-l="住戶">
            <span style="display:inline-flex;align-items:center;gap:12px;text-align:left">
              <span class="av-sm"><?= e(initial($r['name'])) ?></span>
              <span><?= e($r['name']) ?><span class="sub"><?= e($r['student_no']) ?></span></span>
            </span>
          </td>
          <td data-l="房間" class="nowrap"><?= e($r['building_name'] . ' ' . $r['room_no']) ?></td>
          <td data-l="手機" class="nowrap"><?= e($r['phone']) ?></td>
          <td data-l="架上" class="num"><?= $r['on_shelf'] ? '<a href="' . url('admin/packages.php?q=' . urlencode($r['student_no'])) . '"><span class="pill pill-pending">' . (int) $r['on_shelf'] . ' 件</span></a>' : '0' ?></td>
          <td data-l="累計" class="num"><?= (int) $r['total'] ?></td>
          <td data-l="帳號">
            <?php if ($r['is_suspended']): ?><span class="pill pill-overdue">停權到 <?= e(date('n/j', strtotime($r['suspended_until']))) ?></span>
            <?php else: ?><span class="pill pill-picked">使用中</span><?php endif ?>
            <?php if ($r['overdue_strikes'] > 0): ?><span class="sub">逾期 <?= (int) $r['overdue_strikes'] ?>／<?= SUSPEND_STRIKES ?> 次</span><?php endif ?>
          </td>
          <td class="act">
            <?php if ($r['is_suspended']): ?>
            <form method="post" style="display:inline" data-confirm="解除 <?= e($r['name']) ?> 的停權？" data-confirm-icon="lock_open"
                  data-confirm-text="解除後櫃台馬上可以幫他登記新包裹。" data-confirm-ok="解除停權">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="unsuspend">
              <input type="hidden" name="resident_id" value="<?= $r['resident_id'] ?>">
              <input type="hidden" name="back" value="<?= e($back) ?>">
              <md-icon-button type="submit" aria-label="解除停權" title="解除停權"><md-icon>lock_open</md-icon></md-icon-button>
            </form>
            <?php else: ?>
            <form method="post" style="display:inline" data-confirm="停權 <?= e($r['name']) ?> <?= SUSPEND_DAYS ?> 天？" data-confirm-icon="block"
                  data-confirm-text="跟逾期未領滿 <?= SUSPEND_STRIKES ?> 次一樣：停權期間櫃台不能幫他登記新包裹，時間到自動解封。" data-confirm-ok="停權">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="suspend">
              <input type="hidden" name="resident_id" value="<?= $r['resident_id'] ?>">
              <input type="hidden" name="back" value="<?= e($back) ?>">
              <md-icon-button type="submit" aria-label="停權 <?= e($r['name']) ?>" title="停權"><md-icon>block</md-icon></md-icon-button>
            </form>
            <?php endif ?>
            <md-icon-button class="btn-edit" data-r="<?= e($json) ?>" aria-label="修改 <?= e($r['name']) ?>" title="修改"><md-icon>edit</md-icon></md-icon-button>
          </td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <?php endif ?>
</section>

<!-- 新增 / 修改住戶 -->
<md-dialog id="res-dlg" <?= $showForm ? 'open' : '' ?> style="max-width:560px;width:calc(100vw - 32px)">
  <md-icon slot="icon" id="res-icon"><?= $editId ? 'edit' : 'person_add' ?></md-icon>
  <div slot="headline" id="res-title"><?= $editId ? '修改住戶資料' : '新增住戶' ?></div>
  <form slot="content" method="post" id="res-form" action="<?= url('admin/residents.php' . ($editId ? '?edit=' . $editId : '')) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <?php if ($errors): ?>
      <div class="banner"><md-icon>error</md-icon><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach ?></ul></div>
    <?php endif ?>
    <div class="f-grid" style="padding-top:8px">
      <div class="f-row"><md-outlined-text-field name="student_no" label="學號" value="<?= e($f['student_no']) ?>" required></md-outlined-text-field></div>
      <div class="f-row"><md-outlined-text-field name="name" label="姓名" value="<?= e($f['name']) ?>" required></md-outlined-text-field></div>
      <div class="f-row"><md-outlined-text-field name="phone" type="tel" label="手機" value="<?= e($f['phone']) ?>" required></md-outlined-text-field></div>
      <div class="f-row"><md-outlined-text-field name="email" type="email" label="Email（選填）" value="<?= e($f['email']) ?>"></md-outlined-text-field></div>
    </div>
    <div class="f-row">
      <md-outlined-select name="room_id" label="房間" required>
        <?php foreach ($rooms as $rm): ?>
          <md-select-option value="<?= $rm['room_id'] ?>" <?= (string) $rm['room_id'] === $f['room_id'] ? 'selected' : '' ?>><div slot="headline"><?= e($rm['building'] . ' ' . $rm['room_no']) ?></div></md-select-option>
        <?php endforeach ?>
      </md-outlined-select>
    </div>
    <div class="f-row" style="margin-bottom:0">
      <md-outlined-text-field name="password" type="password" id="res-pw" autocomplete="new-password"
        label="<?= $editId ? '重設密碼' : '密碼' ?>" supporting-text="<?= $editId ? '不改就留空' : '至少 6 個字' ?>"></md-outlined-text-field>
    </div>
  </form>
  <div slot="actions">
    <md-text-button id="res-cancel">取消</md-text-button>
    <md-filled-button type="submit" form="res-form" id="res-save"><?= $editId ? '儲存修改' : '新增住戶' ?></md-filled-button>
  </div>
</md-dialog>

<script type="module">
  await customElements.whenDefined('md-dialog');
  const dlg = document.getElementById('res-dlg');
  const form = document.getElementById('res-form');
  const set = (n, v) => { form.querySelector(`[name=${n}]`).value = v; };
  const base = '<?= url('admin/residents.php') ?>';

  function open(r) {
    form.querySelector('.banner')?.remove();
    set('student_no', r?.student_no ?? '');
    set('name', r?.name ?? '');
    set('phone', r?.phone ?? '');
    set('email', r?.email ?? '');
    set('room_id', r?.room_id ?? '');
    set('password', '');
    const pw = document.getElementById('res-pw');
    pw.label = r ? '重設密碼' : '密碼';
    pw.supportingText = r ? '不改就留空' : '至少 6 個字';
    document.getElementById('res-title').textContent = r ? '修改住戶資料' : '新增住戶';
    document.getElementById('res-icon').textContent = r ? 'edit' : 'person_add';
    document.getElementById('res-save').textContent = r ? '儲存修改' : '新增住戶';
    form.action = base + (r ? '?edit=' + r.id : '');
    dlg.show();
  }
  document.getElementById('btn-new').addEventListener('click', () => open(null));
  document.querySelectorAll('.btn-edit').forEach((b) => b.addEventListener('click', () => open(JSON.parse(b.dataset.r))));
  document.getElementById('res-cancel').addEventListener('click', () => dlg.close());
  <?php if (isset($_GET['new'])): ?>if (!dlg.open) open(null);<?php endif ?>
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
