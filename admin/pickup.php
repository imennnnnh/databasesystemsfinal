<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('admin');
refresh_overdue();

/* ---------- 確認領取（TRANSACTION） ---------- */
if (is_post()) {
    check_csrf();
    $packageId = (int) ($_POST['package_id'] ?? 0);
    $pickedBy  = (int) ($_POST['picked_by'] ?? 0);

    $con = db();
    $con->begin_transaction();
    try {
        // 鎖住這筆包裹，避免兩個櫃台同時按領取
        $p = db_one(
            "SELECT package_id, resident_id, pickup_code, status FROM packages
             WHERE package_id = ? AND status IN ('pending','overdue') FOR UPDATE",
            [$packageId]
        );
        if (!$p) throw new RuntimeException('這件包裹已經被領走或退回了');

        $isProxy = $pickedBy !== (int) $p['resident_id'];
        if ($isProxy) {
            $ok = db_value(
                "SELECT COUNT(*) FROM proxy_authorizations
                 WHERE owner_id = ? AND proxy_id = ? AND valid_until >= CURDATE()
                   AND (package_id IS NULL OR package_id = ?)",
                [$p['resident_id'], $pickedBy, $packageId]
            );
            if (!$ok) throw new RuntimeException('這個人沒有代領授權，不能幫忙領');
        }

        db_exec(
            "INSERT INTO pickup_records (package_id, picked_by, handled_by, is_proxy) VALUES (?, ?, ?, ?)",
            [$packageId, $pickedBy, $me['id'], $isProxy ? 1 : 0]
        );
        db_exec("UPDATE packages SET status = 'picked' WHERE package_id = ?", [$packageId]);
        db_exec("UPDATE notifications SET is_read = 1 WHERE package_id = ?", [$packageId]);

        $byName = db_value("SELECT name FROM residents WHERE resident_id = ?", [$pickedBy]);
        db_exec(
            "INSERT INTO notifications (resident_id, package_id, type, message, is_read) VALUES (?, ?, 'picked', ?, ?)",
            [$p['resident_id'], $packageId,
             $isProxy ? "取件碼 {$p['pickup_code']} 的包裹已由 {$byName} 代領" : "取件碼 {$p['pickup_code']} 的包裹已領取",
             $isProxy ? 0 : 1]
        );

        $con->commit();
        flash(($isProxy ? "{$byName} 代領完成" : "{$byName} 領取完成") . "・取件碼 {$p['pickup_code']}", 'done');
    } catch (RuntimeException $e) {
        $con->rollback();
        flash($e->getMessage(), 'err');
    } catch (Throwable $e) {
        $con->rollback();
        throw $e;
    }
    redirect('admin/pickup.php');
}

/* ---------- 查詢 ---------- */
$code = preg_replace('/\D/', '', $_GET['code'] ?? '');
$q    = trim($_GET['q'] ?? '');
$id   = (int) ($_GET['id'] ?? 0);
$pkg  = null;
$list = [];
$msg  = '';

if ($code !== '') {
    $pkg = db_one("SELECT * FROM v_shelf_packages WHERE pickup_code = ?", [$code]);
    if (!$pkg) $msg = "找不到取件碼 {$code}：可能打錯了，或已經領走";
} elseif ($id) {
    $pkg = db_one("SELECT * FROM v_shelf_packages WHERE package_id = ?", [$id]);
    if (!$pkg) $msg = '這件包裹已經不在架上';
} elseif ($q !== '') {
    $like = '%' . $q . '%';
    $list = db_all(
        "SELECT * FROM v_shelf_packages
         WHERE student_no LIKE ? OR resident_name LIKE ? OR room_no LIKE ? OR phone LIKE ?
         ORDER BY resident_name, arrived_at",
        [$like, $like, $like, $like]
    );
    if (!$list) $msg = "「{$q}」目前沒有待領的包裹";
}

// 誰可以領：本人 + 有效的代領人
$pickers = [];
if ($pkg) {
    $pickers = db_all(
        "SELECT r.resident_id, r.name, r.student_no, 0 AS is_proxy
         FROM residents r WHERE r.resident_id = ?
         UNION
         SELECT r.resident_id, r.name, r.student_no, 1
         FROM proxy_authorizations a JOIN residents r ON r.resident_id = a.proxy_id
         WHERE a.owner_id = ? AND a.valid_until >= CURDATE()
           AND (a.package_id IS NULL OR a.package_id = ?)",
        [$pkg['resident_id'], $pkg['resident_id'], $pkg['package_id']]
    );
}

/* ---------- 結果區塊（AJAX 與一般載入共用） ---------- */
function pickup_result(?array $pkg, array $pickers, array $list, string $msg, string $code): void
{
    if ($msg): ?>
      <div class="card result-in"><div class="empty"><md-icon><?= $code !== '' ? 'search_off' : 'person_search' ?></md-icon><div class="body-l"><?= e($msg) ?></div></div></div>
    <?php elseif ($pkg): ?>
      <div class="result-in" data-found="1">
        <?= parcel_card($pkg, 0, true) ?>
        <form method="post" class="card" style="margin-top:12px" id="pick-form">
          <div class="card-body" style="padding-top:20px">
            <?= csrf_field() ?>
            <input type="hidden" name="package_id" value="<?= $pkg['package_id'] ?>">
            <span class="f-label">誰來領？請核對學生證</span>
            <div class="picker" role="radiogroup">
              <?php foreach ($pickers as $i => $pk): ?>
                <label class="<?= $i === 0 ? 'on' : '' ?>">
                  <md-radio name="picked_by" value="<?= $pk['resident_id'] ?>" <?= $i === 0 ? 'checked' : '' ?>></md-radio>
                  <span class="lead av"><?= e(initial($pk['name'])) ?></span>
                  <span style="flex:1"><span class="body-l" style="display:block"><?= e($pk['name']) ?></span><span class="body-m variant"><?= e($pk['student_no']) ?></span></span>
                  <span class="pill <?= $pk['is_proxy'] ? 'pill-pending' : 'pill-picked' ?>"><?= $pk['is_proxy'] ? '代領人' : '本人' ?></span>
                </label>
              <?php endforeach ?>
            </div>
            <div class="f-actions" style="margin-top:20px">
              <md-filled-button type="submit" style="height:48px;flex:1"><md-icon slot="icon">check</md-icon>確認領取</md-filled-button>
              <md-text-button type="button" id="pick-cancel">取消</md-text-button>
            </div>
            <p class="body-s variant" style="margin-top:8px">按 Enter 也可以確認</p>
          </div>
        </form>
      </div>
    <?php elseif ($list): ?>
      <section class="card result-in">
        <div class="card-head"><h2>找到 <?= count($list) ?> 件待領</h2></div>
        <div class="list">
          <?php foreach ($list as $p): ?>
            <a class="li go" href="<?= url('admin/pickup.php?id=' . $p['package_id']) ?>" data-id="<?= $p['package_id'] ?>">
              <md-ripple></md-ripple>
              <span class="lead shelf"><?= e($p['location_code']) ?></span>
              <span class="main-txt">
                <span class="hl" style="display:block"><?= e($p['resident_name']) ?></span>
                <span class="sp body-m"><?= e($p['student_no'] . '・' . $p['carrier_name']) ?></span>
              </span>
              <span class="trail"><span class="code-txt" style="color:var(--md-sys-color-on-surface)"><?= e($p['pickup_code']) ?></span><?= status_badge($p['status']) ?></span>
            </a>
          <?php endforeach ?>
        </div>
      </section>
    <?php else: ?>
      <div class="card"><div class="empty"><md-icon>pin</md-icon><div class="body-l">輸入 6 碼取件碼，包裹就會出現在這裡</div></div></div>
    <?php endif;
}

if (isset($_GET['partial'])) {
    pickup_result($pkg, $pickers, $list, $msg, $code);
    exit;
}

$pageTitle = '領取';
$active = 'pickup';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m">領取包裹</h2>
    <p class="sub body-l">請住戶報取件碼，打滿 6 碼會自動查詢。</p>
  </div>
</div>

<div class="grid cols-2 stretch">
  <div class="stack">
    <form class="card" method="get" id="code-form">
      <div class="card-body" style="padding-top:20px">
        <span class="f-label">取件碼</span>
        <div class="code-box" id="code-box">
          <input type="text" name="code" id="code" inputmode="numeric" maxlength="6" autocomplete="off"
                 value="<?= e($code) ?>" aria-label="取件碼" autofocus>
          <div class="code-cells" aria-hidden="true"><?php for ($i = 0; $i < 6; $i++): ?><span></span><?php endfor ?></div>
        </div>
        <div class="f-actions" style="margin-top:12px;justify-content:space-between">
          <span class="body-s variant">直接用鍵盤輸入，Esc 清除</span>
          <md-text-button type="button" id="code-clear"><md-icon slot="icon">backspace</md-icon>清除</md-text-button>
        </div>
      </div>
    </form>

    <form class="card" method="get" id="q-form">
      <div class="card-body" style="padding-top:20px">
        <span class="f-label">忘記取件碼？</span>
        <label class="search">
          <md-icon>search</md-icon>
          <input type="search" name="q" id="q" value="<?= e($q) ?>" placeholder="學號、姓名、房號或電話" autocomplete="off">
        </label>
      </div>
    </form>
  </div>

  <div class="result-slot" id="result" aria-live="polite">
    <?php pickup_result($pkg, $pickers, $list, $msg, $code); ?>
  </div>
</div>

<script type="module">
  const code = document.getElementById('code');
  const box = document.getElementById('code-box');
  const cells = [...box.querySelectorAll('.code-cells span')];
  const result = document.getElementById('result');
  const q = document.getElementById('q');
  const base = location.pathname;
  let lastQuery = new URLSearchParams(location.search).toString();

  function paint() {
    const v = code.value;
    cells.forEach((c, i) => {
      const before = c.textContent;
      c.textContent = v[i] || '';
      c.classList.toggle('filled', !!v[i]);
      if (v[i] && before !== v[i]) { c.style.animation = 'none'; void c.offsetWidth; c.style.animation = ''; }
      c.classList.toggle('cur', i === v.length);
    });
  }

  async function load(params) {
    const key = params.toString();
    if (key === lastQuery) return;
    lastQuery = key;
    const url = base + (key ? '?' + key : '');
    const html = await (await fetch(base + '?' + key + (key ? '&' : '') + 'partial=1')).text();
    if (key !== lastQuery) return;            // 已經有更新的查詢
    result.innerHTML = html;   // 新內容自帶 .result-in 進場動畫
    bind();
    history.replaceState(null, '', url);
    if (params.get('code') && !html.includes('data-found')) {
      box.classList.remove('err'); void box.offsetWidth; box.classList.add('err');
    }
  }

  function bind() {
    const form = document.getElementById('pick-form');
    if (form) {
      const labels = [...form.querySelectorAll('.picker label')];
      form.querySelectorAll('md-radio').forEach((r) => r.addEventListener('change', () => {
        labels.forEach((l) => l.classList.toggle('on', l.contains(r)));
      }));
      document.getElementById('pick-cancel').addEventListener('click', reset);
    }
    result.querySelectorAll('[data-id]').forEach((a) => a.addEventListener('click', (e) => {
      e.preventDefault();
      load(new URLSearchParams({ id: a.dataset.id }));
    }));
  }

  function reset() {
    code.value = ''; q.value = '';
    box.classList.remove('err');
    paint();
    load(new URLSearchParams());
    code.focus();
  }

  code.addEventListener('input', () => {
    code.value = code.value.replace(/\D/g, '').slice(0, 6);
    box.classList.remove('err');
    paint();
    if (code.value.length === 6) { q.value = ''; load(new URLSearchParams({ code: code.value })); }
  });
  code.addEventListener('keydown', (e) => { if (e.key === 'Escape') reset(); });
  document.getElementById('code-form').addEventListener('submit', (e) => e.preventDefault());
  document.getElementById('code-clear').addEventListener('click', reset);

  let timer;
  q.addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      const v = q.value.trim();
      if (v) { code.value = ''; paint(); }
      load(new URLSearchParams(v ? { q: v } : {}));
    }, 250);
  });
  q.addEventListener('keydown', (e) => { if (e.key === 'Escape') reset(); });
  document.getElementById('q-form').addEventListener('submit', (e) => e.preventDefault());

  // 包裹出來後按 Enter 直接確認領取
  document.addEventListener('keydown', (e) => {
    const form = document.getElementById('pick-form');
    if (e.key === 'Enter' && form && document.activeElement !== q && !e.target.closest('md-text-button')) {
      e.preventDefault();
      form.requestSubmit();
    }
  });

  paint();
  bind();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
