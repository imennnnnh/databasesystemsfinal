<?php
/**
 * 由 setup_database.bat 呼叫：輸出「建立程式用資料庫帳號」的 SQL
 *
 * - 第一次執行：產生一組隨機密碼，寫進 config.local.php（這個檔案不會上傳到 GitHub）
 * - 之後執行：沿用 config.local.php 裡的密碼
 */
$local = __DIR__ . '/../config.local.php';

if (is_file($local)) {
    require $local;
    $pass = DB_PASS;
} else {
    $pass = bin2hex(random_bytes(12));
    file_put_contents($local, "<?php\n// 自動產生，請勿上傳（已列在 .gitignore）\nconst DB_PASS = '{$pass}';\n");
}

echo "\n-- 程式連線用的帳號（只能從本機連線、只能存取這個資料庫）\n";
echo "DROP USER IF EXISTS 'dbfinal_app'@'localhost';\n";
echo "CREATE USER 'dbfinal_app'@'localhost' IDENTIFIED BY '{$pass}';\n";
echo "GRANT SELECT, INSERT, UPDATE, DELETE ON databasesystemsfinal.* TO 'dbfinal_app'@'localhost';\n";
echo "FLUSH PRIVILEGES;\n";
