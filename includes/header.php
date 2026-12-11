<?php
/**
 * 共用頁首（Material 3 版面）
 * 使用前設定：$pageTitle（頂部列標題）、$active（目前選單 key）
 * $bare = true 時不顯示選單（登入、註冊頁）
 */
$u = current_user();
$pageTitle = $pageTitle ?? '包裹櫃台';
$active = $active ?? '';
$bare = $bare ?? false;

$nav = [];
$fab = null;
$badge = [];
if ($u && $u['role'] === 'admin') {
    $fab = ['admin/package_new.php', '登記包裹', 'add'];
    $nav = [
        'dashboard' => ['admin/dashboard.php', '總覽', 'dashboard'],
        'pickup'    => ['admin/pickup.php', '領取', 'outbox'],
        'packages'  => ['admin/packages.php', '包裹', 'inventory_2'],
        'residents' => ['admin/residents.php', '住戶', 'group'],
        'reports'   => ['admin/reports.php', '報表', 'bar_chart'],
    ];
    $badge['dashboard'] = (int) db_value("SELECT COUNT(*) FROM packages WHERE status = 'overdue'");
} elseif ($u && $u['role'] === 'resident') {
    $nav = [
        'mine'    => ['resident/index.php', '我的包裹', 'inventory_2'],
        'history' => ['resident/history.php', '紀錄', 'history'],
        'profile' => ['resident/profile.php', '個人資料', 'manage_accounts'],
    ];
    // 通知放在右上角（鈴鐺），不放在左側選單
    $notifCount = (int) db_value("SELECT COUNT(*) FROM notifications WHERE resident_id = ? AND is_read = 0", [$u['id']]);
    $suspendedUntil = suspended_until($u['id']);
}

function nav_items(array $nav, string $active, array $badge, string $indName): void
{
    foreach ($nav as $key => [$href, $label, $icon]) {
        $on = $key === $active;
        echo '<a class="rail-item' . ($on ? ' is-active' : '') . '" href="' . url($href) . '"' . ($on ? ' aria-current="page"' : '') . '>';
        echo '<span class="nav-ind"' . ($on ? ' style="view-transition-name:' . $indName . '"' : '') . '><md-ripple></md-ripple><md-icon>' . $icon . '</md-icon></span>';
        if (!empty($badge[$key])) echo '<span class="nav-badge">' . ($badge[$key] > 99 ? '99+' : $badge[$key]) . '</span>';
        echo '<span class="nav-label">' . e($label) . '</span></a>';
    }
}
$flashes = take_flash();
?>
<!doctype html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="view-transition" content="same-origin">
<title><?= e($pageTitle) ?>｜包裹櫃台</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@100..900&family=Noto+Sans+TC:wght@100..900&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,0..1,0&display=block" rel="stylesheet">
<link rel="stylesheet" href="<?= url('assets/style.css') ?>?v=21">
<?php if (array_filter($flashes, fn($f) => $f['type'] === 'done')): ?>
<!-- 有「完成」動畫的頁面不做換頁淡入，不然打勾會被淡入中的內容蓋住 -->
<style>@view-transition { navigation: none; }</style>
<?php endif ?>
<script type="module" blocking="render" src="https://cdn.jsdelivr.net/npm/@material/web@2.3.0/all.js/+esm"></script>
<script type="module" src="<?= url('assets/app.js') ?>?v=20"></script>
<?php if ($u): ?>
<!-- 滑鼠停在連結上時先在背景載入下一頁，點下去幾乎瞬間換頁。
     會改資料的頁面（登出、通知會標成已讀）不預先載入 -->
<script type="speculationrules">
{"prerender": [{"where": {"and": [
  {"href_matches": "<?= BASE_URL ?>/*"},
  {"not": {"href_matches": "<?= BASE_URL ?>/logout.php"}},
  {"not": {"href_matches": "<?= BASE_URL ?>/resident/notifications.php"}}
]}, "eagerness": "moderate"}]}
</script>
<?php endif ?>
</head>
<body>
<md-linear-progress class="nav-progress" indeterminate></md-linear-progress>
<?php if ($bare || !$u): ?>
<div class="app">
<?php else: ?>
<div class="app">
  <nav class="rail" aria-label="主選單">
    <div class="rail-brand" title="包裹櫃台"><md-icon>package_2</md-icon></div>
    <?php if ($fab): ?>
      <a class="rail-fab" href="<?= url($fab[0]) ?>" title="<?= e($fab[1]) ?>" aria-label="<?= e($fab[1]) ?>"><md-ripple></md-ripple><md-icon><?= $fab[2] ?></md-icon></a>
    <?php endif ?>
    <div class="rail-items"><?php nav_items($nav, $active, $badge, 'rail-ind'); ?></div>
  </nav>

  <div class="main">
    <header class="appbar" id="appbar">
     <div class="appbar-inner">
      <h1 class="appbar-title"><?= e($pageTitle) ?></h1>
      <div class="appbar-actions">
        <?php if ($u['role'] === 'resident'): ?>
        <a class="appbar-bell<?= $active === 'notif' ? ' is-active' : '' ?>" href="<?= url('resident/notifications.php') ?>"
           title="通知" aria-label="通知<?= $notifCount ? "（{$notifCount} 則未讀）" : '' ?>"<?= $active === 'notif' ? ' aria-current="page"' : '' ?>>
          <md-ripple></md-ripple><md-icon>notifications</md-icon>
          <?php if ($notifCount): ?><span class="nav-badge"><?= $notifCount > 99 ? '99+' : $notifCount ?></span><?php endif ?>
        </a>
        <?php endif ?>
        <span class="appbar-who body-m variant"><?= e($u['name']) ?>・<?= $u['role'] === 'admin' ? '管理員' : '住戶' ?></span>
        <span style="position:relative">
          <button class="avatar-btn" id="user-btn" aria-label="帳號選單" aria-haspopup="menu">
            <md-ripple></md-ripple><?= e(initial($u['name'])) ?>
          </button>
          <md-menu id="user-menu" anchor="user-btn" positioning="popover" anchor-corner="end-end" menu-corner="start-end">
            <div class="user-menu-head">
              <div class="title-m"><?= e($u['name']) ?></div>
              <div class="body-m variant"><?= $u['role'] === 'admin' ? '櫃台管理員' : '住戶' ?></div>
            </div>
            <md-divider></md-divider>
            <md-menu-item href="<?= url('logout.php') ?>">
              <md-icon slot="start">logout</md-icon>
              <div slot="headline">登出</div>
            </md-menu-item>
          </md-menu>
        </span>
      </div>
     </div>
    </header>
<?php endif ?>
    <main class="content<?= ($bare || !$u) ? ' bare' : '' ?>" id="content">
<?php if (!empty($suspendedUntil)): ?>
      <div class="banner" role="alert">
        <md-icon>block</md-icon>
        <div class="body-m"><b>帳號停權中，<?= e(date('n/j H:i', strtotime($suspendedUntil))) ?> 自動解封。</b><br>
          停權期間櫃台不能幫你登記新包裹；架上的包裹還是可以照常來領。</div>
      </div>
<?php endif ?>
<?php if ($flashes): ?>
<script type="application/json" id="flash-data"><?= json_encode($flashes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<?php endif ?>
