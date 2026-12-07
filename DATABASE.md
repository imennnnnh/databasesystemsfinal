# 報告可以講的資料庫重點

- **9 張表**：buildings、rooms、residents、admins、carriers、storage_locations、packages、pickup_records、notifications
- **約束**：PK、FK、UNIQUE、CHECK（取件碼要 6 位數字、貨架容量 > 0、逾期次數只能是 0～2）、ENUM、DEFAULT
- **Generated column**：`packages.active_code`，只有還在架上的包裹才有值，已領走的取件碼可以再給別人用
- **VIEW**：`v_shelf_packages`（架上包裹，5 張表 JOIN）、`v_location_usage`（每格貨架用量）
- **TRIGGER**：`trg_package_code`，新增包裹前檢查取件碼：同一位住戶架上還有包裹就沿用同一組碼，不同住戶撞碼就用 SIGNAL 擋下；`trg_package_arrived`，新增包裹後自動寫入到件通知；`trg_package_overdue`，包裹從待領變逾期時把住戶的逾期次數 +1，滿 3 次就停權 14 天並寫入停權通知（見下面）
- **TRANSACTION**：`includes/functions.php` 的 `refresh_overdue()` 把超過 7 天的包裹改成逾期，狀態、逾期通知、trigger 算的逾期次數和停權一起成功或一起取消；`admin/pickup.php` 領取時，一次領多件：比對取件碼、每件新增領取紀錄、改狀態、寫通知，要嘛全部成功、要嘛全部取消；`SELECT ... FOR UPDATE` 避免兩個櫃台同時領同一件
- **GROUP BY / 聚合**：`admin/reports.php`（每日到件、各物流商、平均領取時間、逾期比例）
- **安全**：全部用 prepared statement 防 SQL injection、`password_hash` 存密碼、表單有 CSRF token、程式用的資料庫帳號 `dbfinal_app` 只有這個資料庫的權限，不用 root

## 逾期停權

- **欄位**：`residents.overdue_strikes`（逾期次數，滿 3 次停權後歸零）、`residents.suspended_until`（停權到什麼時候，NULL 代表沒停權）
- **規則寫在資料庫**：`trg_package_overdue` 是 `AFTER UPDATE ON packages` 的 trigger，只在 `OLD.status = 'pending' AND NEW.status = 'overdue'` 時動作，不管是哪支程式改的狀態都會被算到
- **自動解封**：不用排程，查詢時用 `suspended_until > NOW()` 判斷是否還在停權，時間一過就自動恢復
- **停權的限制**：住戶還是可以登入（每頁顯示停權提示），但 `admin/package_new.php` 登記包裹時會擋下停權中的住戶；`admin/residents.php` 可以手動停權（跟自動停權一樣：停 14 天、逾期次數歸零、寫停權通知，用 TRANSACTION 一起完成）或解除停權（把 `suspended_until` 設成 NULL）
- **測試資料**：`B11201003` 黃柏翰預設停權中，可以直接展示
