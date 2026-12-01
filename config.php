<?php
// 資料庫連線設定
// 密碼不放在這裡：放在 config.local.php（不會上傳到 GitHub）
// config.local.php 會在執行 setup_database.bat 時自動產生

$local = __DIR__ . '/config.local.php';
if (!is_file($local)) {
    http_response_code(500);
    exit('<p style="font-family:sans-serif;padding:2rem">找不到 config.local.php。<br>請先點兩下專案資料夾裡的 <b>setup_database.bat</b>，它會建立資料庫並自動產生這個檔案。</p>');
}
require $local;   // 定義 DB_PASS

const DB_HOST = 'localhost';
const DB_USER = 'dbfinal_app';
const DB_NAME = 'databasesystemsfinal';

// 包裹放幾天以上算逾期
const OVERDUE_DAYS = 7;

// 網站在 Apache 底下的路徑（http://IP/databasesystemsfinal/）
const BASE_URL = '/databasesystemsfinal';
