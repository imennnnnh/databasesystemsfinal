<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('admin');
refresh_overdue();

/* ---------- 確認領取（TRANSACTION）：同一組取件碼的包裹可以一次領走 ---------- */
if (is_post()) {
    check_csrf();
    $code = preg_replace('/\D/', '', $_POST['code'] ?? '');
    $ids  = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['package_ids'] ?? [])))));

    $con = db();
    $con->begin_transaction();
    try {
        if (!$ids) throw new RuntimeException('請至少勾選一件包裹');
        $in = implode(',', array_fill(0, count($ids), '?'));

        // 一定要有住戶報的取件碼，而且要跟資料庫裡的一樣才能領（管理員看不到取件碼，不能自己領走）
        // FOR UPDATE 鎖住這些包裹，避免兩個櫃台同時按領取
        $rows = db_all(
            "SELECT package_id, resident_id FROM packages
             WHERE package_id IN ($in) AND pickup_code = ? AND status IN ('pending','overdue') FOR UPDATE",
            [...$ids, $code]
        );
        if (count($rows) !== count($ids)) throw new RuntimeException('取件碼不對，或有包裹已經被領走了');
        $residentId = (int) $rows[0]['resident_id'];
        foreach ($rows as $r) {
            if ((int) $r['resident_id'] !== $residentId) throw new RuntimeException('只能領同一位住戶的包裹');
        }

        foreach ($ids as $id) {
            db_exec("INSERT INTO pickup_records (package_id, handled_by) VALUES (?, ?)", [$id, $me['id']]);
        }
        db_exec("UPDATE packages SET status = 'picked' WHERE package_id IN ($in)", $ids);
        db_exec("UPDATE notifications SET is_read = 1 WHERE package_id IN ($in)", $ids);

        $n = count($ids);
        db_exec(
            "INSERT INTO notifications (resident_id, package_id, type, message, is_read) VALUES (?, ?, 'picked', ?, 1)",
            [$residentId, $n === 1 ? $ids[0] : null, "取件碼 {$code} 的 {$n} 件包裹已領取"]
        );

        $con->commit();
        $name = db_value("SELECT name FROM residents WHERE resident_id = ?", [$residentId]);
        flash("{$name} 領取完成・共 {$n} 件", 'done');
        $left = (int) db_value("SELECT COUNT(*) FROM packages WHERE resident_id = ? AND status IN ('pending','overdue')", [$residentId]);
        if ($left) flash("{$name} 還有 {$left} 件沒領，取件碼不變");
    } catch (RuntimeException $e) {
        $con->rollback();
        flash($e->getMessage(), 'err');
    } catch (Throwable $e) {
        $con->rollback();
        throw $e;
    }
    redirect('admin/pickup.php');
}

/* ---------- 查詢：只能用住戶報的取件碼查，會列出這位住戶架上所有的包裹 ---------- */
$code = preg_replace('/\D/', '', $_GET['code'] ?? '');
$pkgs = [];
$msg  = '';

if (strlen($code) === 6) {
    $pkgs = db_all("SELECT * FROM v_shelf_packages WHERE pickup_code = ? ORDER BY arrived_at", [$code]);
    if (!$pkgs) $msg = "找不到取件碼 {$code}：可能打錯了，或已經領走";
}

/* ---------- 結果區塊（AJAX 與一般載入共用） ---------- */
function pickup_result(array $pkgs, string $msg, string $code): void
{
    if ($msg): ?>
      <div class="card result-in"><div class="empty"><md-icon>search_off</md-icon><div class="body-l"><?= e($msg) ?></div></div></div>
    <?php elseif ($pkgs): $o = $pkgs[0]; ?>
      <div class="result-in" data-found="1">
      <form method="post" class="card" id="pick-form">
        <?= csrf_field() ?>
        <input type="hidden" name="code" value="<?= e($code) ?>">
        <div class="ac-picked" style="margin:16px 16px 0">
          <span class="lead"><?= e(initial($o['resident_name'])) ?></span>
          <span class="main-txt">
            <span class="title-m" style="display:block"><?= e($o['resident_name']) ?></span>
            <span class="body-m"><?= e($o['student_no'] . '・' . $o['building_name'] . ' ' . $o['room_no']) ?></span>
          </span>
          <span class="pill pill-picked">請核對學生證</span>
        </div>
        <div class="card-head" style="padding-bottom:0"><h2>架上有 <?= count($pkgs) ?> 件</h2><span class="body-s variant">取消勾選就先不領</span></div>
        <div class="list pick-list">
          <?php foreach ($pkgs as $p): ?>
            <label class="li">
              <md-checkbox name="package_ids[]" value="<?= $p['package_id'] ?>" checked touch-target="wrapper"></md-checkbox>
              <span class="lead shelf"><?= e($p['location_code']) ?></span>
              <span class="main-txt">
                <span class="hl" style="display:block"><?= e($p['carrier_name']) ?>・<?= SIZE_LABEL[$p['size']] ?>件<?= $p['note'] ? '・' . e($p['note']) : '' ?></span>
                <span class="sp body-m"><?= e($p['tracking_no']) ?></span>
              </span>
              <span class="trail"><?= e(fmt_time($p['arrived_at'])) ?> 到件<?= status_badge($p['status']) ?></span>
            </label>
          <?php endforeach ?>
        </div>
        <div class="card-body">
          <div class="f-actions" style="margin-top:8px">
            <md-filled-button type="submit" style="height:48px;flex:1" id="pick-ok"><md-icon slot="icon">check</md-icon>確認領取 <span id="pick-n"><?= count($pkgs) ?></span> 件</md-filled-button>
            <md-text-button type="button" id="pick-cancel">取消</md-text-button>
          </div>
          <p class="body-s variant" style="margin-top:8px">按 Enter 也可以確認</p>
        </div>
      </form>
      </div>
    <?php else: ?>
      <div class="card"><div class="empty"><md-icon>pin</md-icon><div class="body-l">輸入 6 碼取件碼，這位住戶架上的包裹都會出現在這裡</div></div></div>
    <?php endif;
}

if (isset($_GET['partial'])) {
    pickup_result($pkgs, $msg, $code);
    exit;
}

$pageTitle = '領取';
$active = 'pickup';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-intro">
  <div>
    <h2 class="headline-m">領取包裹</h2>
    <p class="sub body-l">請住戶報取件碼，打滿 6 碼會自動核對，對了才能領取；同一位住戶的包裹可以一次領走。</p>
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

    <section class="card">
      <div class="card-body" style="padding-top:20px">
        <span class="f-label">住戶忘記取件碼？</span>
        <p class="body-m variant" style="margin:0">取件碼只有住戶看得到，櫃台查不到。請住戶登入系統，在「我的包裹」查看。</p>
      </div>
    </section>
  </div>

  <div class="result-slot" id="result" aria-live="polite">
    <?php pickup_result($pkgs, $msg, $code); ?>
  </div>
</div>

<script type="module">
  const code = document.getElementById('code');
  const box = document.getElementById('code-box');
  const cells = [...box.querySelectorAll('.code-cells span')];
  const result = document.getElementById('result');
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
      // 勾選幾件就顯示「確認領取 N 件」，全部取消就不能按
      const boxes = [...form.querySelectorAll('md-checkbox')];
      const count = () => {
        const n = boxes.filter((b) => b.checked).length;
        document.getElementById('pick-n').textContent = n;
        document.getElementById('pick-ok').disabled = n === 0;
      };
      boxes.forEach((b) => b.addEventListener('change', count));
      document.getElementById('pick-cancel').addEventListener('click', reset);
    }
  }

  function reset() {
    code.value = '';
    box.classList.remove('err');
    paint();
    load(new URLSearchParams());
    code.focus();
  }

  code.addEventListener('input', () => {
    code.value = code.value.replace(/\D/g, '').slice(0, 6);
    box.classList.remove('err');
    paint();
    if (code.value.length === 6) load(new URLSearchParams({ code: code.value }));
  });
  code.addEventListener('keydown', (e) => { if (e.key === 'Escape') reset(); });
  document.getElementById('code-form').addEventListener('submit', (e) => e.preventDefault());
  document.getElementById('code-clear').addEventListener('click', reset);

  // 包裹出來後按 Enter 直接確認領取
  document.addEventListener('keydown', (e) => {
    const form = document.getElementById('pick-form');
    if (e.key === 'Enter' && form && !e.target.closest('md-text-button')) {
      e.preventDefault();
      form.requestSubmit();
    }
  });

  paint();
  bind();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
