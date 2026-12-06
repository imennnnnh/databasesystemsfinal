<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_role('admin');

$residents = db_all(
    "SELECT r.resident_id, r.student_no, r.name, b.name AS building, rm.room_no,
            (SELECT COUNT(*) FROM packages p WHERE p.resident_id = r.resident_id AND p.status IN ('pending','overdue')) AS on_shelf,
            IF(r.suspended_until > NOW(), r.suspended_until, NULL) AS suspended_until
     FROM residents r
     JOIN rooms rm ON rm.room_id = r.room_id
     JOIN buildings b ON b.building_id = rm.building_id
     WHERE r.is_active = 1
     ORDER BY r.student_no"
);
$carriers = db_all("SELECT * FROM carriers ORDER BY carrier_id");
$locations = db_all("SELECT * FROM v_location_usage ORDER BY code");

$f = ['who' => '', 'carrier_id' => '', 'tracking_no' => '', 'size' => 'M', 'location_id' => 'auto', 'note' => ''];
$errors = [];

if (is_post()) {
    check_csrf();
    foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? $f[$k]);
    $f['tracking_no'] = strtoupper($f['tracking_no']);

    $resident = db_one("SELECT resident_id, name, suspended_until FROM residents WHERE student_no = ? AND is_active = 1", [strtoupper($f['who'])]);
    if (!$resident) $errors['who'] = '請從清單選一位住戶';
    elseif ($sus = suspended_until((int) $resident['resident_id'])) {
        $errors['who'] = $resident['name'] . ' 停權中（到 ' . date('n/j H:i', strtotime($sus)) . '），不能登記新包裹';
    }
    if (!db_value("SELECT COUNT(*) FROM carriers WHERE carrier_id = ?", [(int) $f['carrier_id']])) $errors['carrier_id'] = '請選物流商';
    if (!preg_match('/^[A-Z0-9\-]{4,40}$/', $f['tracking_no'])) $errors['tracking_no'] = '只能有英文、數字和 -，至少 4 個字';
    if (!isset(SIZE_LABEL[$f['size']])) $errors['size'] = '請選包裹大小';

    // 決定貨架：自動 = 同尺寸、目前最空的那一格
    if (!$errors) {
        if ($f['location_id'] === 'auto') {
            $loc = db_one(
                "SELECT location_id, code FROM v_location_usage
                 WHERE size_type = ? AND used < capacity
                 ORDER BY used / capacity, code LIMIT 1",
                [$f['size']]
            );
            if (!$loc) $errors['location_id'] = SIZE_LABEL[$f['size']] . '件的貨架都滿了，請手動選一格';
        } else {
            $loc = db_one("SELECT location_id, code, size_type, used, capacity FROM v_location_usage WHERE location_id = ?", [(int) $f['location_id']]);
            if (!$loc) $errors['location_id'] = '請選貨架';
            elseif ($loc['size_type'] !== $f['size']) $errors['location_id'] = $loc['code'] . ' 是放' . SIZE_LABEL[$loc['size_type']] . '件的，' . SIZE_LABEL[$f['size']] . '件請換一格';
            elseif ($loc['used'] >= $loc['capacity']) $errors['location_id'] = $loc['code'] . ' 已經滿了，換一格吧';
        }
    }

    if (!$errors) {
        try {
            db_exec(
                "INSERT INTO packages (resident_id, carrier_id, location_id, received_by, tracking_no, size, pickup_code, note)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$resident['resident_id'], (int) $f['carrier_id'], $loc['location_id'], $me['id'],
                 $f['tracking_no'], $f['size'], new_pickup_code((int) $resident['resident_id']), $f['note'] ?: null]
            );
            // 到件通知由 trigger trg_package_arrived 自動產生
            redirect('admin/package_new.php?done=' . db_last_id());
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) $errors['tracking_no'] = '這個追蹤號碼已經登記過了';
            else throw $e;
        }
    }
}

$done = isset($_GET['done'])
    ? db_one("SELECT * FROM v_shelf_packages WHERE package_id = ?", [(int) $_GET['done']])
    : null;

$today = db_all(
    "SELECT p.package_id, p.status, p.arrived_at, r.name AS resident_name, c.name AS carrier_name, l.code AS location_code
     FROM packages p
     JOIN residents r ON r.resident_id = p.resident_id
     JOIN carriers c ON c.carrier_id = p.carrier_id
     JOIN storage_locations l ON l.location_id = p.location_id
     WHERE DATE(p.arrived_at) = CURDATE()
     ORDER BY p.arrived_at DESC LIMIT 6"
);
$todayCount = (int) db_value("SELECT COUNT(*) FROM packages WHERE DATE(arrived_at) = CURDATE()");

/** 右欄：今天登記的包裹 */
function today_card(array $today, int $todayCount, ?int $highlight = null): void
{ ?>
  <section class="card">
    <div class="card-head">
      <h2>今天登記的包裹</h2>
      <span class="body-s variant">共 <?= $todayCount ?> 件</span>
    </div>
    <?php if (!$today): ?>
      <div class="empty"><md-icon>inbox</md-icon>今天還沒有登記包裹</div>
    <?php else: ?>
    <div class="list">
      <?php foreach ($today as $t): ?>
        <div class="li<?= $highlight === (int) $t['package_id'] ? ' is-new' : '' ?>">
          <span class="lead shelf"><?= e($t['location_code']) ?></span>
          <span class="main-txt">
            <span class="hl" style="display:block"><?= e($t['resident_name']) ?></span>
            <span class="sp body-m"><?= e($t['carrier_name']) ?>・<?= e(date('H:i', strtotime($t['arrived_at']))) ?></span>
          </span>
          <span class="trail"><?= status_badge($t['status']) ?></span>
        </div>
      <?php endforeach ?>
    </div>
    <?php endif ?>
  </section>
<?php }

$acData = array_map(fn($r) => [
    'id' => $r['student_no'], 'name' => $r['name'],
    'room' => $r['building'] . ' ' . $r['room_no'], 'n' => (int) $r['on_shelf'],
    'sus' => $r['suspended_until'] ? date('n/j', strtotime($r['suspended_until'])) : null,
], $residents);
$picked = null;
foreach ($acData as $r) if ($r['id'] === strtoupper($f['who'])) $picked = $r;

$pageTitle = '登記包裹';
$active = 'new';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($done): ?>
  <div class="page-intro no-print">
    <div>
      <h2 class="headline-m">登記完成</h2>
      <p class="sub body-l">取件碼已經傳給 <?= e($done['resident_name']) ?>，請把包裹放到 <b style="color:var(--md-sys-color-on-surface)"><?= e($done['location_code']) ?></b>。
        <?php $n = (int) db_value("SELECT COUNT(*) FROM v_shelf_packages WHERE resident_id = ?", [$done['resident_id']]); ?>
        <?php if ($n > 1): ?><br>他現在有 <?= $n ?> 件在架上，共用同一組取件碼，來的時候可以一次領走。<?php endif ?></p>
    </div>
  </div>
  <div class="grid reg-grid">
    <div>
      <?= parcel_card($done, 0, true, 'hero', true) ?>
      <div class="f-actions no-print" style="margin-top:20px">
        <md-filled-button href="<?= url('admin/package_new.php') ?>" autofocus><md-icon slot="icon">add</md-icon>再登記一件</md-filled-button>
        <md-text-button href="<?= url('admin/dashboard.php') ?>">回總覽</md-text-button>
      </div>
    </div>
    <aside class="no-print"><?php today_card($today, $todayCount, (int) $done['package_id']); ?></aside>
  </div>
<?php else: ?>
  <div class="page-intro">
    <div>
      <h2 class="headline-m">登記新包裹</h2>
      <p class="sub body-l">存檔後系統會隨機產生取件碼，只傳給住戶。</p>
    </div>
  </div>

  <div class="grid reg-grid">
  <form method="post" class="card" novalidate id="pkg-form">
    <div class="card-body" style="padding-top:24px">
      <?= csrf_field() ?>

      <!-- 收件人 -->
      <div class="f-row">
        <span class="f-label">收件人</span>
        <input type="hidden" name="who" id="who" value="<?= e($picked['id'] ?? '') ?>">
        <div class="ac" id="ac" <?= $picked ? 'hidden' : '' ?>>
          <md-outlined-text-field id="ac-input" label="打學號、姓名或房號" autocomplete="off"<?= err_attr($errors, 'who') ?>>
            <md-icon slot="leading-icon">search</md-icon>
          </md-outlined-text-field>
          <div class="ac-menu" id="ac-menu" role="listbox" hidden></div>
        </div>
        <div class="ac-picked" id="ac-picked" <?= $picked ? '' : 'hidden' ?>>
          <span class="lead" id="ap-lead"><?= e($picked ? initial($picked['name']) : '') ?></span>
          <span class="main-txt">
            <span class="title-m" id="ap-name" style="display:block"><?= e($picked['name'] ?? '') ?></span>
            <span class="body-m" id="ap-sub"><?= e($picked ? $picked['id'] . '・' . $picked['room'] : '') ?></span>
          </span>
          <md-icon-button type="button" id="ap-clear" aria-label="換一位"><md-icon>close</md-icon></md-icon-button>
        </div>
      </div>

      <!-- 物流商 -->
      <div class="f-row">
        <span class="f-label">物流商<?php if (isset($errors['carrier_id'])): ?><span style="color:var(--md-sys-color-error)">・<?= e($errors['carrier_id']) ?></span><?php endif ?></span>
        <div class="chips" role="radiogroup" aria-label="物流商">
          <?php foreach ($carriers as $c): ?>
            <label class="chip"><input type="radio" name="carrier_id" value="<?= $c['carrier_id'] ?>" <?= (string) $c['carrier_id'] === $f['carrier_id'] ? 'checked' : '' ?>><span><?= e($c['name']) ?></span></label>
          <?php endforeach ?>
        </div>
      </div>

      <div class="f-row">
        <md-outlined-text-field name="tracking_no" id="tracking_no" label="追蹤號碼" value="<?= e($f['tracking_no']) ?>" required<?= err_attr($errors, 'tracking_no') ?>>
          <md-icon slot="leading-icon">tag</md-icon>
        </md-outlined-text-field>
      </div>

      <!-- 大小 -->
      <div class="f-row">
        <span class="f-label">包裹大小</span>
        <div class="size-opts" role="radiogroup" aria-label="包裹大小">
          <?php foreach (['S' => '鞋盒以內', 'M' => '一般紙箱', 'L' => '要兩手抱'] as $k => $desc): ?>
            <label class="<?= strtolower($k) ?>">
              <input type="radio" name="size" value="<?= $k ?>" <?= $f['size'] === $k ? 'checked' : '' ?>>
              <md-icon>package_2</md-icon>
              <span class="title-s"><?= SIZE_LABEL[$k] ?>件</span>
              <span class="body-s variant"><?= $desc ?></span>
            </label>
          <?php endforeach ?>
        </div>
      </div>

      <div class="f-grid">
        <div class="f-row">
          <md-outlined-select name="location_id" label="放哪一格"<?= err_attr($errors, 'location_id') ?>>
            <md-icon slot="leading-icon">shelves</md-icon>
            <md-select-option value="auto" <?= $f['location_id'] === 'auto' ? 'selected' : '' ?>>
              <div slot="headline">自動選最空的一格</div>
              <div slot="supporting-text" id="auto-hint">只會從<?= SIZE_LABEL[$f['size']] ?>件的貨架挑</div>
            </md-select-option>
            <?php // 只列出跟包裹大小一樣的貨架，其他的先藏起來，換大小時再由 JS 切換
            foreach ($locations as $l): $full = $l['used'] >= $l['capacity']; $other = $l['size_type'] !== $f['size']; ?>
              <md-select-option value="<?= $l['location_id'] ?>" data-size="<?= $l['size_type'] ?>" data-full="<?= $full ? 1 : 0 ?>"<?= $full || $other ? ' disabled' : '' ?><?= $other ? ' hidden style="display:none"' : '' ?> <?= (string) $l['location_id'] === $f['location_id'] ? 'selected' : '' ?>>
                <div slot="headline"><?= e($l['code']) ?></div>
                <div slot="supporting-text"><?= SIZE_LABEL[$l['size_type']] ?>件・<?= $full ? '已滿' : '剩 ' . ($l['capacity'] - $l['used']) . ' 格' ?></div>
              </md-select-option>
            <?php endforeach ?>
          </md-outlined-select>
        </div>
        <div class="f-row">
          <md-outlined-text-field name="note" label="備註（選填）" value="<?= e($f['note']) ?>" maxlength="100" placeholder="易碎、藥品…">
            <md-icon slot="leading-icon">sticky_note_2</md-icon>
          </md-outlined-text-field>
        </div>
      </div>

      <div class="f-actions">
        <md-filled-button type="submit" style="height:48px;padding:0 8px"><md-icon slot="icon">send</md-icon>登記並通知住戶</md-filled-button>
      </div>
    </div>
  </form>

  <aside class="stack reg-side">
    <section class="card">
      <div class="card-head">
        <h2>標籤預覽</h2>
        <span class="body-s variant">取件碼只有住戶看得到</span>
      </div>
      <div class="card-body">
        <article class="parcel preview" id="pv">
          <div class="parcel-head">
            <span class="lead"><md-icon>local_shipping</md-icon></span>
            <div class="main-txt">
              <div class="title-m" id="pv-carrier">還沒選物流商</div>
              <div class="body-m variant" id="pv-who">還沒選收件人</div>
            </div>
            <span class="pill pill-pending">待領</span>
          </div>
          <div class="parcel-body">
            <div class="parcel-code"><span class="label-m variant">取件碼</span><span class="code variant masked">●●●<span class="g">●●●</span></span></div>
            <div class="parcel-shelf"><span class="label-m">貨架</span><span class="shelf-code" id="pv-shelf">—</span></div>
          </div>
          <div class="parcel-foot">
            <span><md-icon>package_2</md-icon><span id="pv-size">中件</span></span>
            <span><md-icon>tag</md-icon><span id="pv-track">追蹤號碼</span></span>
          </div>
        </article>
      </div>
    </section>
    <?php today_card($today, $todayCount); ?>
  </aside>
  </div>

<script type="application/json" id="loc-data"><?= json_encode(array_map(fn($l) => ['id' => (string) $l['location_id'], 'code' => $l['code'], 'size' => $l['size_type'], 'used' => (int) $l['used'], 'cap' => (int) $l['capacity']], $locations), JSON_HEX_TAG) ?></script>
<script type="application/json" id="ac-data"><?= json_encode($acData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script type="module">
  // ---------- 收件人自動完成 ----------
  const data = JSON.parse(document.getElementById('ac-data').textContent);
  const input = document.getElementById('ac-input');
  const menu = document.getElementById('ac-menu');
  const box = document.getElementById('ac');
  const picked = document.getElementById('ac-picked');
  const who = document.getElementById('who');
  let items = [], cur = 0;

  const esc = (s) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const hl = (s, q) => q ? esc(s).replace(new RegExp(q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'ig'), (m) => `<mark>${m}</mark>`) : esc(s);

  function render() {
    const q = input.value.trim();
    if (!q) { menu.hidden = true; return; }
    const ql = q.toLowerCase();
    items = data.filter((r) => (r.id + r.name + r.room).toLowerCase().includes(ql)).slice(0, 8);
    cur = 0;
    menu.innerHTML = items.length
      ? items.map((r, i) => `<div class="ac-opt${r.sus ? ' is-sus' : ''}" role="option" data-i="${i}" aria-selected="${i === 0}"${r.sus ? ' aria-disabled="true"' : ''}>
           <span class="lead">${esc(r.name[0])}</span>
           <span style="flex:1"><span class="body-l" style="display:block">${hl(r.name, q)}</span>
           <span class="body-m variant">${hl(r.id, q)}・${hl(r.room, q)}</span></span>
           ${r.sus ? `<span class="pill pill-overdue">停權到 ${esc(r.sus)}</span>` : r.n ? `<span class="pill pill-pending">架上 ${r.n}</span>` : ''}</div>`).join('')
      : '<div class="ac-opt variant">找不到符合的住戶</div>';
    menu.hidden = false;
  }
  function move(d) {
    if (!items.length) return;
    cur = (cur + d + items.length) % items.length;
    menu.querySelectorAll('.ac-opt').forEach((o, i) => o.setAttribute('aria-selected', i === cur));
    menu.children[cur].scrollIntoView({ block: 'nearest' });
  }
  function choose(r) {
    if (r.sus) {   // 停權中的住戶不能登記新包裹
      input.error = true;
      input.errorText = `${r.name} 停權中（到 ${r.sus}），不能登記新包裹`;
      menu.hidden = true;
      return;
    }
    who.value = r.id;
    document.getElementById('ap-lead').textContent = r.name[0];
    document.getElementById('ap-name').textContent = r.name;
    document.getElementById('ap-sub').textContent = `${r.id}・${r.room}`;
    box.hidden = true; picked.hidden = false; menu.hidden = true;
    window.dispatchEvent(new Event('ac-picked'));
    input.error = false;
    document.querySelector('input[name=carrier_id]:checked, input[name=carrier_id]').focus();
  }
  input.addEventListener('input', render);
  input.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
    else if (e.key === 'Enter') { e.preventDefault(); if (items[cur]) choose(items[cur]); }
    else if (e.key === 'Escape') menu.hidden = true;
  });
  menu.addEventListener('mousedown', (e) => {
    const o = e.target.closest('[data-i]');
    if (o) { e.preventDefault(); choose(items[+o.dataset.i]); }
  });
  input.addEventListener('blur', () => setTimeout(() => (menu.hidden = true), 120));
  document.getElementById('ap-clear').addEventListener('click', () => {
    who.value = ''; input.value = ''; picked.hidden = true; box.hidden = false; input.focus();
  });
  if (!who.value) customElements.whenDefined('md-outlined-text-field').then(() => setTimeout(() => input.focus(), 50));

  // ---------- 即時標籤預覽 ----------
  const locs = JSON.parse(document.getElementById('loc-data').textContent);
  const SIZE = { S: '小件', M: '中件', L: '大件' };
  const form = document.getElementById('pkg-form');
  const pv = (id) => document.getElementById(id);
  function bump(el, text) {
    if (el.textContent === text) return;
    el.textContent = text;
    el.classList.remove('pop'); void el.offsetWidth; el.classList.add('pop');
  }
  function preview() {
    const who = data.find((r) => r.id === document.getElementById('who').value);
    const carrier = form.querySelector('input[name=carrier_id]:checked');
    const size = form.querySelector('input[name=size]:checked')?.value || 'M';
    const locSel = form.querySelector('[name=location_id]').value || 'auto';
    const track = form.querySelector('[name=tracking_no]').value.trim().toUpperCase();
    let loc;
    if (locSel === 'auto') {
      loc = locs.filter((l) => l.size === size && l.used < l.cap)
                .sort((a, b) => a.used / a.cap - b.used / b.cap || a.code.localeCompare(b.code))[0];
    } else loc = locs.find((l) => l.id === locSel);
    bump(pv('pv-carrier'), carrier ? carrier.nextElementSibling.textContent : '還沒選物流商');
    bump(pv('pv-who'), who ? `${who.name}・${who.room}` : '還沒選收件人');
    bump(pv('pv-shelf'), loc ? loc.code : '已滿');
    bump(pv('pv-size'), SIZE[size]);
    bump(pv('pv-track'), track || '追蹤號碼');
  }
  // ---------- 貨架選單只留跟包裹一樣大小的格子 ----------
  const locSelect = form.querySelector('[name=location_id]');
  function filterShelves() {
    const size = form.querySelector('input[name=size]:checked')?.value || 'M';
    locSelect.querySelectorAll('md-select-option[data-size]').forEach((o) => {
      const other = o.dataset.size !== size;
      o.hidden = other;
      o.style.display = other ? 'none' : '';
      o.disabled = other || o.dataset.full === '1';
    });
    const cur = locSelect.querySelector(`md-select-option[value="${locSelect.value}"]`);
    if (cur && cur.dataset.size && cur.dataset.size !== size) locSelect.value = 'auto';   // 原本選的格子尺寸不對 → 改回自動
    pv('auto-hint').textContent = `只會從${SIZE[size]}的貨架挑`;
  }
  form.querySelectorAll('input[name=size]').forEach((r) => r.addEventListener('change', () => { filterShelves(); preview(); }));

  form.addEventListener('change', preview);
  form.addEventListener('input', preview);
  document.getElementById('ap-clear').addEventListener('click', preview);
  window.addEventListener('ac-picked', preview);
  customElements.whenDefined('md-outlined-select').then(() => setTimeout(preview, 0));

  // 沒選人就送出 → 不送，直接提示
  document.getElementById('pkg-form').addEventListener('submit', (e) => {
    if (!who.value) { e.preventDefault(); input.error = true; input.errorText = '請從清單選一位住戶'; input.focus(); }
  });
</script>
<?php endif ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
