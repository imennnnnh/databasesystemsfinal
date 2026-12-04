<?php
require_once __DIR__ . '/includes/functions.php';

$u = current_user();
if ($u) {
    redirect($u['role'] === 'admin' ? 'admin/dashboard.php' : 'resident/index.php');
}

$role = ($_POST['role'] ?? 'resident') === 'admin' ? 'admin' : 'resident';
$account = trim($_POST['account'] ?? '');
$error = '';

if (is_post()) {
    check_csrf();
    $password = $_POST['password'] ?? '';
    if ($role === 'admin') {
        $row = db_one("SELECT admin_id AS id, name, password_hash FROM admins WHERE username = ?", [$account]);
    } else {
        $row = db_one("SELECT resident_id AS id, name, password_hash, is_active FROM residents WHERE student_no = ?", [strtoupper($account)]);
        if ($row && !$row['is_active']) {
            $row = null;
            $error = '這個帳號已停用，請到櫃台詢問。';
        }
    }
    if ($row && password_verify($password, $row['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int) $row['id'], 'name' => $row['name'], 'role' => $role];
        flash('歡迎回來，' . $row['name']);
        redirect($role === 'admin' ? 'admin/dashboard.php' : 'resident/index.php');
    }
    $error = $error ?: '帳號或密碼不正確';
}

$sample = [
    'pickup_code' => '418205', 'location_code' => 'B-03', 'carrier_name' => '黑貓宅急便',
    'tracking_no' => 'HC9034521877', 'arrived_at' => date('Y-m-d H:i:s', strtotime('-3 hours')),
    'size' => 'M', 'status' => 'pending',
];

$pageTitle = '登入';
$bare = true;
require __DIR__ . '/includes/header.php';
?>
<div class="auth">
  <section class="auth-hero">
    <div class="logo"><md-icon>package_2</md-icon></div>
    <h1 class="display-s">宿舍包裹櫃台</h1>
    <p class="body-l">包裹到了不用再翻紙本登記簿。櫃台登記後，你會立刻收到取件碼和貨架位置。</p>
    <div class="auth-steps body-l">
      <div><md-icon>notifications_active</md-icon>包裹到件自動通知</div>
      <div><md-icon>pin</md-icon>報 6 碼取件碼就能領</div>
      <div><md-icon>inventory</md-icon>好幾件包裹一組碼，一次領走</div>
    </div>
    <?= parcel_card($sample) ?>
  </section>

  <section class="auth-form">
    <div class="auth-card">
      <div class="auth-brand title-m"><md-icon>package_2</md-icon>宿舍包裹櫃台</div>
      <h2 class="headline-m">登入</h2>
      <p class="body-m variant" style="margin:8px 0 28px">選擇你的身分，然後輸入帳號密碼。</p>

      <?php if ($error): ?>
        <div class="banner"><md-icon>error</md-icon><div><?= e($error) ?></div></div>
      <?php endif ?>

      <form method="post" id="login-form">
        <?= csrf_field() ?>
        <div class="seg full" role="radiogroup" aria-label="身分" style="margin-bottom:24px">
          <label><input type="radio" name="role" value="resident" <?= $role === 'resident' ? 'checked' : '' ?>><md-icon class="chk">check</md-icon>住戶</label>
          <label><input type="radio" name="role" value="admin" <?= $role === 'admin' ? 'checked' : '' ?>><md-icon class="chk">check</md-icon>櫃台管理員</label>
        </div>
        <div class="f-row">
          <md-outlined-text-field id="account" name="account" label="<?= $role === 'admin' ? '管理員帳號' : '學號' ?>"
            value="<?= e($account) ?>" required autocomplete="username" <?= $error ? 'error' : '' ?>>
            <md-icon slot="leading-icon">person</md-icon>
          </md-outlined-text-field>
        </div>
        <div class="f-row">
          <md-outlined-text-field id="password" name="password" label="密碼" type="password" required autocomplete="current-password" <?= $error ? 'error' : '' ?>>
            <md-icon slot="leading-icon">lock</md-icon>
            <md-icon-button toggle slot="trailing-icon" id="pw-toggle" type="button" aria-label="顯示密碼">
              <md-icon>visibility</md-icon><md-icon slot="selected">visibility_off</md-icon>
            </md-icon-button>
          </md-outlined-text-field>
        </div>
        <md-filled-button type="submit" style="width:100%;height:48px;margin-top:4px">登入</md-filled-button>
      </form>

      <div class="f-actions" style="justify-content:center;margin-top:16px">
        <span class="body-m variant">還沒有帳號？</span>
        <md-text-button href="<?= url('register.php') ?>">住戶註冊</md-text-button>
      </div>

      <div class="demo body-m">
        <div class="title-s" style="margin-bottom:6px;color:var(--md-sys-color-on-surface)">測試帳號（密碼 demo1234）</div>
        住戶 <button type="button" data-fill="resident:B11201001">B11201001</button>
        管理員 <button type="button" data-fill="admin:admin">admin</button>
      </div>
    </div>
  </section>
</div>
<script type="module">
  const acc = document.getElementById('account');
  const pw = document.getElementById('password');
  const setRole = (r) => {
    document.querySelector(`input[name=role][value=${r}]`).checked = true;
    acc.label = r === 'admin' ? '管理員帳號' : '學號';
  };
  document.querySelectorAll('input[name=role]').forEach((r) => r.addEventListener('change', () => { setRole(r.value); acc.focus(); }));
  document.getElementById('pw-toggle').addEventListener('click', (e) => {
    pw.type = e.currentTarget.selected ? 'text' : 'password';
  });
  // 點測試帳號直接帶入
  document.querySelectorAll('[data-fill]').forEach((b) => b.addEventListener('click', () => {
    const [r, a] = b.dataset.fill.split(':');
    setRole(r);
    acc.value = a;
    pw.value = 'demo1234';
    pw.focus();
  }));
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
