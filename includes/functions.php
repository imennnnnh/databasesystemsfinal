<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ---------- 輸出 ---------- */
function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/* ---------- 訊息（下一頁顯示一次） ---------- */
function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'][] = ['msg' => $msg, 'type' => $type];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- CSRF ---------- */
function csrf_field(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('表單已過期，請重新整理頁面再送出一次。');
    }
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/* ---------- 登入 ---------- */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_role(string $role): array
{
    $u = current_user();
    if (!$u || $u['role'] !== $role) {
        flash('請先登入。', 'err');
        redirect('index.php');
    }
    return $u;
}

/* ---------- 顯示用 ---------- */
const STATUS_LABEL = [
    'pending'  => '待領',
    'picked'   => '已領取',
    'overdue'  => '逾期',
    'returned' => '已退回',
];

const SIZE_LABEL = ['S' => '小', 'M' => '中', 'L' => '大'];

function status_badge(string $s): string
{
    return '<span class="pill pill-' . e($s) . '">' . e(STATUS_LABEL[$s] ?? $s) . '</span>';
}

function fmt_time(?string $dt): string
{
    if (!$dt) return '—';
    $t = strtotime($dt);
    if (date('Y-m-d', $t) === date('Y-m-d')) return '今天 ' . date('H:i', $t);
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) return '昨天 ' . date('H:i', $t);
    return date('n/j H:i', $t);
}

function ago(?string $dt): string
{
    if (!$dt) return '';
    $diff = time() - strtotime($dt);
    if ($diff < 3600) return max(1, intdiv($diff, 60)) . ' 分鐘前';
    if ($diff < 86400) return intdiv($diff, 3600) . ' 小時前';
    return intdiv($diff, 86400) . ' 天前';
}

/** 輸出 md-outlined-text-field 的錯誤屬性 */
function err_attr(array $errors, string $k): string
{
    return isset($errors[$k]) ? ' error error-text="' . e($errors[$k]) . '"' : '';
}

const CARRIER_ICON = 'local_shipping';

/** 姓名縮寫（頭像用） */
function initial(string $name): string
{
    return preg_match('/^./us', $name, $m) ? $m[0] : '';   // 取第一個字（不需要 mbstring）
}

/** 取件碼分成兩段顯示：421 020 */
function code_html(string $code): string
{
    return e(substr($code, 0, 3)) . '<span class="g">' . e(substr($code, 3)) . '</span>';
}

/**
 * 包裹卡（取件碼 + 貨架）
 * $p 需要：pickup_code, location_code, carrier_name, tracking_no, arrived_at, size, status
 * 選填：note, resident_name, building_name, room_no
 * $hideCode = true：管理員畫面用，取件碼只有住戶看得到
 * $noCode = true：不顯示取件碼那一格（住戶首頁把取件碼放在最上面）
 */
function parcel_card(array $p, int $i = 0, bool $showOwner = false, string $cls = '', bool $hideCode = false, bool $noCode = false): string
{
    $overdue = ($p['status'] ?? '') === 'overdue';
    $sub = $overdue
        ? '<span style="color:var(--md-sys-color-error)">已放 ' . (int) ((time() - strtotime($p['arrived_at'])) / 86400) . ' 天，請盡快領取</span>'
        : e(ago($p['arrived_at'])) . '到件';
    $h  = '<article class="parcel' . ($overdue ? ' is-overdue' : '') . ($cls ? ' ' . $cls : '') . '" style="--i:' . $i . '">';
    $h .= '<div class="parcel-head"><span class="lead"><md-icon>' . ($overdue ? 'schedule' : CARRIER_ICON) . '</md-icon></span>';
    $h .= '<div class="main-txt"><div class="title-m">' . e($p['carrier_name']) . '</div><div class="body-m variant">' . $sub . '</div></div>';
    $h .= status_badge($p['status']) . '</div>';
    $code = $hideCode
        ? '<span class="label-m variant">取件碼（只有住戶看得到）</span><span class="code masked">●●●<span class="g">●●●</span></span>'
        : '<span class="label-m variant">取件碼</span><span class="code">' . code_html($p['pickup_code']) . '</span>';
    if ($noCode) {
        // 住戶首頁：取件碼另外放在最上面，卡片顯示貨架和最後領取期限（到件 + OVERDUE_DAYS 天）
        $due = strtotime($p['arrived_at']) + OVERDUE_DAYS * 86400;
        $left = (int) floor(($due - time()) / 86400);
        $dueTxt = $overdue ? '已過期限，請盡快領取' : ($left < 1 ? '剩不到 1 天' : "還有 {$left} 天");
        $h .= '<div class="parcel-body">';
        $h .= '<div class="parcel-shelf"><span class="label-m">貨架</span><span class="shelf-code">' . e($p['location_code']) . '</span></div>';
        $h .= '<div class="parcel-due' . ($overdue ? ' is-late' : ($left < 2 ? ' is-soon' : '')) . '"><span class="label-m">最後領取期限</span>'
            . '<span class="due-date">' . date('n/j', $due) . '<small>' . date('H:i', $due) . '</small></span>'
            . '<span class="body-s">' . $dueTxt . '</span></div></div>';
    } else {
        $h .= '<div class="parcel-body"><div class="parcel-code">' . $code . '</div>';
        $h .= '<div class="parcel-shelf"><span class="label-m">貨架</span><span class="shelf-code">' . e($p['location_code']) . '</span></div></div>';
    }
    if (!empty($p['note'])) {
        $h .= '<div class="parcel-note"><md-icon>sticky_note_2</md-icon><span class="body-m">' . e($p['note']) . '</span></div>';
    }
    $h .= '<div class="parcel-foot">';
    if ($showOwner && isset($p['resident_name'])) {
        $h .= '<span><md-icon>person</md-icon>' . e($p['resident_name'] . '・' . $p['building_name'] . ' ' . $p['room_no']) . '</span>';
    }
    $h .= '<span><md-icon>package_2</md-icon>' . e(SIZE_LABEL[$p['size']] ?? '') . '件</span>';
    $h .= '<span><md-icon>tag</md-icon>' . e($p['tracking_no']) . '</span>';
    $h .= '<span><md-icon>schedule</md-icon>' . e(fmt_time($p['arrived_at'])) . '</span>';
    return $h . '</div></article>';
}

/* ---------- 業務邏輯 ---------- */

/**
 * 住戶停權狀態：停權中回傳解封時間，沒停權回傳 null
 * （逾期滿 3 次由 trigger trg_package_overdue 設定 suspended_until，時間過了就自動解封）
 */
function suspended_until(int $residentId): ?string
{
    return db_value("SELECT suspended_until FROM residents WHERE resident_id = ? AND suspended_until > NOW()", [$residentId]);
}

/**
 * 決定新包裹的取件碼：
 * 這位住戶還有包裹在架上 → 沿用同一組（一次報碼就能全部領走）
 * 沒有 → 產生一組目前沒人在用的 6 位數取件碼
 * （資料庫的 trg_package_code 也會再檢查一次）
 */
function new_pickup_code(int $residentId): string
{
    $same = db_value("SELECT active_code FROM packages WHERE resident_id = ? AND active_code IS NOT NULL LIMIT 1", [$residentId]);
    if ($same) return $same;
    do {
        $code = sprintf('%06d', random_int(0, 999999));
        $used = db_value("SELECT COUNT(*) FROM packages WHERE active_code = ?", [$code]);
    } while ($used > 0);
    return $code;
}

/**
 * 把放超過 OVERDUE_DAYS 天的待領包裹改成逾期，並通知住戶。
 * 每次開頁面時呼叫，用 transaction 確保通知跟狀態一起改。
 */
function refresh_overdue(): void
{
    $con = db();
    $con->begin_transaction();
    try {
        $rows = db_all(
            "SELECT package_id, resident_id, pickup_code FROM packages
             WHERE status = 'pending' AND arrived_at < NOW() - INTERVAL ? DAY FOR UPDATE",
            [OVERDUE_DAYS]
        );
        foreach ($rows as $r) {
            db_exec("UPDATE packages SET status = 'overdue' WHERE package_id = ?", [$r['package_id']]);
            db_exec(
                "INSERT INTO notifications (resident_id, package_id, type, message) VALUES (?, ?, 'overdue', ?)",
                [$r['resident_id'], $r['package_id'], '取件碼 ' . $r['pickup_code'] . ' 的包裹已放超過 ' . OVERDUE_DAYS . ' 天，請盡快領取']
            );
        }
        $con->commit();
    } catch (Throwable $e) {
        $con->rollback();
        throw $e;
    }
}
