# 報告可以講的資料庫重點

- **9 張表**：buildings、rooms、residents、admins、carriers、storage_locations、packages、pickup_records、notifications
- **約束**：PK、FK、UNIQUE、CHECK（取件碼要 6 位數字、貨架容量 > 0）、ENUM
- **Generated column**：`packages.active_code`，只有還在架上的包裹才有值，已領走的取件碼可以再給別人用
- **VIEW**：`v_shelf_packages`（架上包裹，5 張表 JOIN）、`v_location_usage`（每格貨架用量）
- **TRIGGER**：`trg_package_code`，新增包裹前檢查取件碼：同一位住戶架上還有包裹就沿用同一組碼，不同住戶撞碼就用 SIGNAL 擋下；`trg_package_arrived`，新增包裹後自動寫入到件通知
- **TRANSACTION**：`admin/pickup.php` 領取時，一次領多件：比對取件碼、每件新增領取紀錄、改狀態、寫通知，要嘛全部成功、要嘛全部取消；`SELECT ... FOR UPDATE` 避免兩個櫃台同時領同一件
- **GROUP BY / 聚合**：`admin/reports.php`（每日到件、各物流商、平均領取時間、逾期比例）
- **安全**：全部用 prepared statement 防 SQL injection、`password_hash` 存密碼、表單有 CSRF token、程式用的資料庫帳號 `dbfinal_app` 只有這個資料庫的權限，不用 root
