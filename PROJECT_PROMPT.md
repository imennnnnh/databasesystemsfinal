# 宿舍／租屋包裹代收與領取系統 — 開發 Prompt（草稿，確認後再開始寫程式）

## 0. 環境（不可更改）
- Windows 11、Apache 2.4（C:\Apache24）、PHP 8（C:\PHP，Thread Safe）、MySQL 8、phpMyAdmin
- 純 PHP + mysqli，不用框架、不用 Composer、不用 npm
- 程式碼放在 `C:\databasesystemsfinal\`，用資料夾連結（junction）讓 Apache 看得到：
  `C:\Apache24\htdocs\databasesystemsfinal` → `C:\databasesystemsfinal`
- 網址 `http://localhost/databasesystemsfinal/`
- 資料庫名稱也叫 `databasesystemsfinal`
- 介面：繁體中文，簡單乾淨的 HTML + CSS（可用 Bootstrap CDN），手機也看得懂
- 所有 SQL 一律用 prepared statement（防 SQL injection），密碼用 password_hash()

## 1. 系統目的（需求分析）
宿舍／租屋處每天有大量包裹，管理員用紙本登記容易遺失、住戶不知道包裹到了、被冒領也查不到。
本系統讓：
- **管理員（櫃台）**：登記包裹 → 系統自動產生取件碼並通知住戶 → 住戶來領時核對取件碼完成領取
- **住戶**：登入就能看到自己有哪些包裹、放在哪、取件碼是多少，也可以授權室友代領

## 2. 角色與功能
### 管理員 admin
1. 登入／登出
2. 登記新包裹：選收件住戶、物流商、追蹤號碼、包裹大小、存放位置（貨架），系統產生 6 碼取件碼
3. 包裹列表：依狀態（待領／已領／逾期／退回）、住戶、房號、物流商、日期搜尋篩選
4. 領取作業：輸入取件碼或搜尋住戶 → 確認領取人（本人或授權代領人）→ 記錄領取時間與經手管理員
5. 逾期處理：超過 7 天未領自動標示逾期，可標記「退回物流」
6. 住戶管理：新增／修改／停用住戶、房間
7. 統計報表：每日收件量、各物流商件數、平均領取天數、逾期率、目前各貨架佔用量

### 住戶 resident
1. 註冊（需綁定房號）／登入／登出
2. 我的包裹：待領清單（含取件碼、存放位置、到件時間）、歷史紀錄
3. 代領授權：指定某位住戶可以幫我領某一件或全部包裹
4. 站內通知：新包裹到件、快逾期提醒（存在 notifications 表，登入時顯示未讀數）

## 3. 資料庫設計（概念 → 邏輯）
### 實體與關係（ER）
- Building 1—N Room 1—N Resident
- Resident 1—N Package（收件人）
- Carrier 1—N Package
- StorageLocation 1—N Package
- Admin 1—N Package（登記人）
- Package 1—0..1 PickupRecord（領取紀錄，含領取人、經手管理員）
- Resident N—M Resident 透過 ProxyAuthorization（代領授權）
- Package 1—N Notification

### 資料表（至少 3NF）
| 表 | 主要欄位 |
|---|---|
| buildings | building_id PK, name, address |
| rooms | room_id PK, building_id FK, room_no, UNIQUE(building_id, room_no) |
| residents | resident_id PK, room_id FK, student_no UNIQUE, name, phone, email, password_hash, is_active, created_at |
| admins | admin_id PK, username UNIQUE, name, password_hash |
| carriers | carrier_id PK, name UNIQUE（黑貓、新竹物流、郵局、蝦皮店到店…） |
| storage_locations | location_id PK, code UNIQUE（A-01…）, size_type, capacity |
| packages | package_id PK, resident_id FK, carrier_id FK, location_id FK, received_by FK→admins, tracking_no, size ENUM(S,M,L), pickup_code CHAR(6), status ENUM(待領,已領,逾期,退回), arrived_at, note |
| pickup_records | pickup_id PK, package_id FK UNIQUE, picked_by FK→residents, handled_by FK→admins, picked_at, is_proxy |
| proxy_authorizations | auth_id PK, owner_id FK→residents, proxy_id FK→residents, package_id FK NULL(=全部), valid_until, CHECK(owner_id<>proxy_id) |
| notifications | notif_id PK, resident_id FK, package_id FK, type, message, is_read, created_at |

### 要展示的資料庫技術（報告加分點）
- PK / FK / UNIQUE / CHECK / ENUM / DEFAULT 約束
- 多表 JOIN（包裹列表要 JOIN 住戶、房間、宿舍、物流商、貨架）
- GROUP BY + 聚合函數（統計報表）
- VIEW：`v_pending_packages`（待領包裹完整資訊）
- TRANSACTION：領取作業同時「新增 pickup_records + 更新 packages.status」，失敗就 ROLLBACK
- TRIGGER：新增包裹時自動寫入一筆 notification
- （選用）EVENT 或頁面載入時更新逾期狀態

## 4. 檔案結構
```
databasesystemsfinal/
├─ sql/
│  ├─ schema.sql        建資料庫、建表、VIEW、TRIGGER
│  └─ seed.sql          假資料：2 棟、20 間房、30 位住戶、2 管理員、60 件包裹
├─ config.php           資料庫連線設定（帳號密碼只改這裡）
├─ includes/            header.php、footer.php、auth.php（登入檢查）、functions.php
├─ index.php            首頁／登入
├─ register.php  logout.php
├─ admin/               dashboard.php、package_new.php、packages.php、pickup.php、residents.php、reports.php
├─ resident/            my_packages.php、history.php、proxy.php、notifications.php
├─ assets/              style.css
└─ README.md            啟動方式（簡短版）
```

## 5. 交付順序（一步一步做，每步可以先 demo）
1. schema.sql + seed.sql，可以在 phpMyAdmin 一次匯入
2. config.php + 登入／登出 + 權限分流
3. 管理員：登記包裹、包裹列表
4. 管理員：領取作業（transaction）
5. 住戶：我的包裹、通知、代領授權
6. 統計報表
7. README（啟動方式 + 用 IP 連線 demo 的步驟）

## 6. 成果報告需要的東西（之後一起整理）
需求分析、ER 圖、關聯綱要（relational schema）、正規化說明、主要 SQL 範例、系統畫面截圖、分工
