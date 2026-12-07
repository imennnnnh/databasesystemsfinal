# 宿舍包裹櫃台

宿舍／租屋的包裹代收與領取系統。管理員登記包裹 → 系統產生取件碼並通知住戶 → 住戶報取件碼領取；同一位住戶架上的包裹共用一組取件碼，可以一次領走。

包裹放超過 7 天沒領會變成「逾期」。同一位住戶逾期滿 3 次會**停權 14 天**：還是可以登入，但這段期間櫃台不能幫他登記新包裹，時間到自動解封。

**技術**：MySQL 8 + PHP 8（mysqli）+ Apache 2.4。

---

## 怎麼啟動

**需要先裝好**：Apache（`C:\Apache24`）、PHP（`C:\PHP`，並加進 PATH）、MySQL，照課程講義安裝就可以。

**第一次使用（每台電腦只做一次）**

1. 把專案放在 `C:\databasesystemsfinal`：

   ```powershell
   git clone https://github.com/imennnnnh/databasesystemsfinal.git C:\databasesystemsfinal
   ```

2. 讓 Apache 找得到專案：用「系統管理員」開 PowerShell，執行

   ```powershell
   cmd /c mklink /J C:\Apache24\htdocs\databasesystemsfinal C:\databasesystemsfinal
   ```

3. 點兩下 **`setup_database.bat`**，輸入**你自己的 MySQL root 密碼**，看到 `DONE!` 就好了。
4. 瀏覽器打開 <http://localhost/databasesystemsfinal/>

想把資料恢復成初始狀態，再點一次 `setup_database.bat` 就好。

**關於密碼**：GitHub 上沒有任何密碼。

- 你在 `setup_database.bat` 打的是自己的 MySQL root 密碼，不會被存起來。
- 網站連資料庫用的密碼由 `setup_database.bat` 自動產生，存在自己電腦的 `config.local.php`。這個檔案不會上傳，也不用記。

**測試帳號**（密碼都是 `demo1234`；登入頁點 `admin` 或 `B11201001` 會自動帶入）

| 身分 | 帳號 | 說明 |
|---|---|---|
| 管理員 | `admin` | 林怡君 |
| 住戶 | `B11201001` | 李承恩：架上有 2 件包裹（共用一組取件碼） |
| 住戶 | `B11201002` | 陳品妤 |
| 住戶 | `B11201003` | 黃柏翰：逾期滿 3 次，**停權中**（展示停權用） |

---

## Demo 當天

1. 筆電接上學校網路。⚠️ **一定要有網路**，畫面用的元件和字型是從網路載入的。
2. 筆電開 PowerShell 輸入 `ipconfig`，找 **IPv4 位址**（學校網路通常是 `140.138.` 開頭）。
3. 學校電腦的瀏覽器輸入 `http://那串IP/databasesystemsfinal/`
4. Demo 前點一次 `setup_database.bat`，讓資料回到乾淨的狀態。

**連不上？**
- 自己電腦打 `localhost` 也不行 → 到「服務」把 `Apache2.4`、`MySQL80` 啟動。
- 自己可以、別台不行 → 先確認 Windows 防火牆有允許 Apache（`httpd.exe`）；還是不行就是學校網路擋住了，改用網路線再試。

一定要在 demo 前一週先去教室試一次。

**15 分鐘 demo 建議流程**

1. 管理員登入 → **總覽**（今日數字、逾期包裹、貨架使用量）
2. **登記包裹**：收件人打「李承恩」→ 選物流商 → 右邊預覽即時更新 → 送出，產生取件碼
3. 換住戶登入（`B11201001`）→ 首頁最上面是取件碼，下面是每件包裹的貨架和最後領取期限，右上角顯示逾期次數；右上角鈴鐺有到件通知
4. 回管理員 → **領取**：輸入住戶報的 6 碼 → 列出他架上所有包裹 → 一次確認領取（有完成動畫）
5. **停權**：登記包裹時打「黃柏翰」→ 顯示停權中、選不了；**住戶**頁看得到「停權到 x/x」和逾期次數，也可以手動停權或解除
6. **報表**：每日到件、各物流商、住戶幾點來領
7. 縮小視窗或用手機打開，展示手機版

---

## 檔案在哪

| 檔案 | 用途 |
|---|---|
| `setup_database.bat` | 建立／重設資料庫（點兩下） |
| `sql/schema.sql` | 建資料表、VIEW、TRIGGER（含逾期 3 次自動停權） |
| `sql/app_user.php` | 建立網站用的資料庫帳號、產生 `config.local.php`（setup 時自動執行） |
| `sql/seed.sql` | 測試資料 |
| `config.php` | 資料庫連線設定（密碼讀自 `config.local.php`，不上傳） |
| `index.php`、`register.php`、`logout.php` | 登入、住戶註冊、登出 |
| `admin/` | 管理員：總覽、登記、領取、包裹、住戶（可手動停權／解除停權）、報表 |
| `resident/` | 住戶：我的包裹（含最後領取期限、逾期次數）、領取紀錄（可搜尋追蹤號碼）、個人資料（左側選單）、通知（右上角鈴鐺） |
| `includes/` | 共用程式（資料庫連線、登入檢查、頁首頁尾） |
| `assets/style.css`、`assets/app.js` | 樣式、共用互動 |
| `DATABASE.md` | 報告用的資料庫重點 |
| `PROJECT_PROMPT.md` | 一開始的需求規劃 |
