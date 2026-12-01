<?php
// 資料庫連線與查詢小工具（全部使用 prepared statement）
require_once __DIR__ . '/../config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);date_default_timezone_set('Asia/Taipei');

function db(): mysqli
{
    static $con = null;
    if ($con === null) {
        try {
            $con = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        } catch (mysqli_sql_exception $e) {
            http_response_code(500);
            exit('<p style="font-family:sans-serif;padding:2rem">無法連線到資料庫：' . htmlspecialchars($e->getMessage())
                . '<br>請確認 MySQL 服務有啟動，並且已經匯入 sql/schema.sql。</p>');
        }
        $con->set_charset('utf8mb4');
        $con->query("SET time_zone = '+08:00'");
    }
    return $con;
}

/** 執行 SQL，回傳 mysqli_stmt */
function db_run(string $sql, array $params = []): mysqli_stmt
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params ?: null);
    return $stmt;
}

/** 取多筆 */
function db_all(string $sql, array $params = []): array
{
    $res = db_run($sql, $params)->get_result();
    return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

/** 取一筆（沒有就回傳 null） */
function db_one(string $sql, array $params = []): ?array
{
    $res = db_run($sql, $params)->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    return $row ?: null;
}

/** 取單一值 */
function db_value(string $sql, array $params = [])
{
    $row = db_one($sql, $params);
    return $row ? array_values($row)[0] : null;
}

/** INSERT / UPDATE / DELETE，回傳影響筆數 */
function db_exec(string $sql, array $params = []): int
{
    return db_run($sql, $params)->affected_rows;
}

function db_last_id(): int
{
    return (int) db()->insert_id;
}
