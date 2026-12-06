<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('resident');

$rooms = db_all(
    "SELECT r.room_id, b.name AS building, r.room_no
     FROM rooms r JOIN buildings b ON b.building_id = r.building_id
     ORDER BY b.building_id, r.room_no"
);

$row = db_one(
    "SELECT student_no, name, phone, email, room_id, password_hash FROM residents WHERE resident_id = ?",
    [$me['id']]
);

$f = ['name' => $row['name'], 'phone' => $row['phone'], 'email' => (string) $row['email'], 'room_id' => (string) $row['room_id']];
$errors = [];

if (is_post()) {
    check_csrf();
    foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');
    $old = $_POST['old_password'] ?? '';
    $pw  = $_POST['password'] ?? '';
    $pw2 = $_POST['password2'] ?? '';

    if ($f['name'] === '') $errors['name'] = '請填姓名';
    if (!preg_match('/^[0-9\-]{8,20}$/', $f['phone'])) $errors['phone'] = '格式像 0912-345-678';
    if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Email 格式不對';
    if (!db_value("SELECT COUNT(*) FROM rooms WHERE room_id = ?", [(int) $f['room_id']])) $errors['room_id'] = '請選擇房間';

    // 有填新密碼才改密碼，而且要先確認目前的密碼
    $changePw = $pw !== '' || $pw2 !== '';
    if ($changePw) {
        if (!password_verify($old, $row['password_hash'])) $errors['old_password'] = '目前的密碼不正確';
        if (strlen($pw) < 6) $errors['password'] = '至少 6 個字';
        if ($pw !== $pw2) $errors['password2'] = '兩次輸入的密碼不一樣';
    }

    if (!$errors) {
        db_exec(
            "UPDATE residents SET name = ?, phone = ?, email = ?, room_id = ? WHERE resident_id = ?",
            [$f['name'], $f['phone'], $f['email'] ?: null, (int) $f['room_id'], $me['id']]
        );
        if ($changePw) {
            db_exec("UPDATE residents SET password_hash = ? WHERE resident_id = ?", [password_hash($pw, PASSWORD_DEFAULT), $me['id']]);
        }
        $_SESSION['user']['name'] = $f['name'];   // 右上角的名字跟著更新
        flash($changePw ? '已更新個人資料和密碼' : '已更新個人資料');
        redirect('resident/profile.php');
    }
}

$pageTitle = '個人資料';
$active = 'profile';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m">個人資料</h2>
    <p class="sub body-l">學號 <?= e($row['student_no']) ?>（學號不能改，有問題請找櫃台）</p>
  </div>
</div>

<form method="post" novalidate style="max-width:720px">
  <?= csrf_field() ?>
  <section class="card" style="margin-bottom:16px">
    <div class="card-head"><h2>基本資料</h2></div>
    <div class="card-body">
      <div class="f-grid">
        <div class="f-row">
          <md-outlined-text-field name="name" label="姓名" value="<?= e($f['name']) ?>" required<?= err_attr($errors, 'name') ?>></md-outlined-text-field>
        </div>
        <div class="f-row">
          <md-outlined-text-field name="phone" type="tel" label="手機" placeholder="0912-345-678" value="<?= e($f['phone']) ?>" required<?= err_attr($errors, 'phone') ?>></md-outlined-text-field>
        </div>
        <div class="f-row">
          <md-outlined-text-field name="email" type="email" label="Email（選填）" value="<?= e($f['email']) ?>"<?= err_attr($errors, 'email') ?>></md-outlined-text-field>
        </div>
        <div class="f-row">
          <md-outlined-select name="room_id" label="住哪一間" required<?= err_attr($errors, 'room_id') ?>>
            <md-icon slot="leading-icon">bed</md-icon>
            <?php foreach ($rooms as $r): ?>
              <md-select-option value="<?= $r['room_id'] ?>" <?= (string) $r['room_id'] === $f['room_id'] ? 'selected' : '' ?>>
                <div slot="headline"><?= e($r['building'] . ' ' . $r['room_no']) ?></div>
              </md-select-option>
            <?php endforeach ?>
          </md-outlined-select>
        </div>
      </div>
    </div>
  </section>

  <section class="card" style="margin-bottom:24px">
    <div class="card-head"><h2>修改密碼</h2><span class="body-s variant">不改就留空</span></div>
    <div class="card-body">
      <div class="f-row">
        <md-outlined-text-field name="old_password" type="password" label="目前的密碼" autocomplete="current-password"<?= err_attr($errors, 'old_password') ?>></md-outlined-text-field>
      </div>
      <div class="f-grid">
        <div class="f-row">
          <md-outlined-text-field name="password" type="password" label="新密碼" supporting-text="至少 6 個字" autocomplete="new-password"<?= err_attr($errors, 'password') ?>></md-outlined-text-field>
        </div>
        <div class="f-row">
          <md-outlined-text-field name="password2" type="password" label="再輸入一次新密碼" autocomplete="new-password"<?= err_attr($errors, 'password2') ?>></md-outlined-text-field>
        </div>
      </div>
    </div>
  </section>

  <md-filled-button type="submit" style="height:48px;min-width:160px">
    <md-icon slot="icon">save</md-icon>儲存
  </md-filled-button>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
