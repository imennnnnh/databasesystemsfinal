<?php
require_once __DIR__ . '/includes/functions.php';

$rooms = db_all(
    "SELECT r.room_id, b.name AS building, r.room_no
     FROM rooms r JOIN buildings b ON b.building_id = r.building_id
     ORDER BY b.building_id, r.room_no"
);

$f = ['student_no' => '', 'name' => '', 'phone' => '', 'email' => '', 'room_id' => ''];
$errors = [];

if (is_post()) {
    check_csrf();
    foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');
    $pw = $_POST['password'] ?? '';
    $pw2 = $_POST['password2'] ?? '';
    $f['student_no'] = strtoupper($f['student_no']);

    if (!preg_match('/^[A-Z0-9]{6,20}$/', $f['student_no'])) $errors['student_no'] = '請填 6～20 個英文字母或數字';
    if ($f['name'] === '') $errors['name'] = '請填姓名';
    if (!preg_match('/^[0-9\-]{8,20}$/', $f['phone'])) $errors['phone'] = '格式像 0912-345-678';
    if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Email 格式不對';
    if (!db_value("SELECT COUNT(*) FROM rooms WHERE room_id = ?", [(int) $f['room_id']])) $errors['room_id'] = '請選擇房間';
    if (strlen($pw) < 6) $errors['password'] = '至少 6 個字';
    if ($pw !== $pw2) $errors['password2'] = '兩次輸入的密碼不一樣';
    if (!$errors && db_value("SELECT COUNT(*) FROM residents WHERE student_no = ?", [$f['student_no']])) {
        $errors['student_no'] = '這個學號已經註冊過了，直接登入就好';
    }

    if (!$errors) {
        db_exec(
            "INSERT INTO residents (room_id, student_no, name, phone, email, password_hash) VALUES (?, ?, ?, ?, ?, ?)",
            [(int) $f['room_id'], $f['student_no'], $f['name'], $f['phone'], $f['email'] ?: null, password_hash($pw, PASSWORD_DEFAULT)]
        );
        flash('註冊完成，請用學號登入');
        redirect('index.php');
    }
}

$pageTitle = '住戶註冊';
$bare = true;
require __DIR__ . '/includes/header.php';
?>
<div class="auth-form" style="min-height:100vh">
  <div class="auth-card" style="max-width:560px">
    <md-text-button href="<?= url('index.php') ?>" style="margin-left:-12px;margin-bottom:16px">
      <md-icon slot="icon">arrow_back</md-icon>回到登入
    </md-text-button>
    <h1 class="headline-m">住戶註冊</h1>
    <p class="body-m variant" style="margin:8px 0 28px">註冊後，櫃台登記的包裹會自動出現在你的頁面。</p>

    <form method="post" novalidate>
      <?= csrf_field() ?>
      <div class="f-grid">
        <div class="f-row">
          <md-outlined-text-field name="student_no" label="學號" value="<?= e($f['student_no']) ?>" required<?= err_attr($errors, 'student_no') ?>></md-outlined-text-field>
        </div>
        <div class="f-row">
          <md-outlined-text-field name="name" label="姓名" value="<?= e($f['name']) ?>" required<?= err_attr($errors, 'name') ?>></md-outlined-text-field>
        </div>
        <div class="f-row">
          <md-outlined-text-field name="phone" type="tel" label="手機" placeholder="0912-345-678" value="<?= e($f['phone']) ?>" required<?= err_attr($errors, 'phone') ?>></md-outlined-text-field>
        </div>
        <div class="f-row">
          <md-outlined-text-field name="email" type="email" label="Email（選填）" value="<?= e($f['email']) ?>"<?= err_attr($errors, 'email') ?>></md-outlined-text-field>
        </div>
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
      <div class="f-grid">
        <div class="f-row">
          <md-outlined-text-field name="password" type="password" label="密碼" supporting-text="至少 6 個字" required<?= err_attr($errors, 'password') ?>></md-outlined-text-field>
        </div>
        <div class="f-row">
          <md-outlined-text-field name="password2" type="password" label="再輸入一次密碼" required<?= err_attr($errors, 'password2') ?>></md-outlined-text-field>
        </div>
      </div>
      <md-filled-button type="submit" style="width:100%;height:48px">註冊</md-filled-button>
    </form>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
