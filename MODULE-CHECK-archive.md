# XOOPS 模組修補追蹤（封存紀錄）

### 2026-12-04 13:06｜精簡

- 檢查範圍：僅整理追蹤檔，未檢查程式碼
- 新發現：無
- 已修正：無
- 已驗證：無
- 移動：MC-001～MC-007、MC-009、MC-012～MC-018（共 15 項）壓縮移入「已結案摘要」；稽核紀錄 1 筆（2026-11-25 11:00 全模組初檢）原文移至 `MODULE-CHECK-archive.md`；補上「下一個編號：MC-019」
- 重新開啟：無
- 未執行的驗證與原因：無
- 建議接手順序：必要時對 `MC-008`、`MC-010`、`MC-011` 做寫入型實測後結案。

### 2026-11-25 11:50｜第二批安全強化、InnoDB／索引升級、升版 3.9 與實機驗證

- 新發現：無
- 已修正：
  - `MC-006`、`MC-007`、`MC-009`、`MC-013`、`MC-017`、`MC-018`（`MC-005` 依使用者決定維持現狀）
  - 變更檔案：`admin/header.php`、`admin/main.php`、`admin/xoops.php`、`admin/spam.php`、`index.php`、`blocks/tad_adm_new.php`、`class/OnlineUpgrade.php`、`class/Update.php`、`include/onUpdate.php`、`sql/mysql.sql`、`js/delete_theme.js`、`templates/sub_ssh_login_form.tpl`、`templates/sub_modules_list.tpl`、`templates/tad_adm_adm_spam.tpl`、`xoops_version.php`、`README`；刪除廢棄檔：`admin/zip.php`、`admin/backup.php`、`move.php`
- 已驗證：
  - PHP 8.3.36 / 8.4.27 / 8.5.12 全模組 44 檔語法 lint 0 錯誤，4 支 `tests/*.php` 全數 exit=0
  - `ego-browser` 實機於本機 XOOPS 後台更新 `tad_adm` 至 `3.9.0-Stable` 成功（樣板重新編譯、`onUpdate.php` 執行成功）
  - `ego-browser` 實機驗證 7 個前後台頁面全數 `ok: true`、0 錯誤，表單 token 與 GET 破壞性操作阻擋皆生效
  - Adminer 實測 `ceag.x15f_tad_adm` 已升級為 `ENGINE=InnoDB`、`result smallint unsigned`、`KEY idx_result_uid (result, uid)`，`EXPLAIN` 命中 `idx_result_uid`（`type=range`、`rows=1`、`filtered=100%`）
- 重新開啟：無
- 未執行的驗證與原因：
  - `MC-008`、`MC-010`（`do_block()` 安裝）、`MC-011`（`clean.php` 刪檔）未於站台實際觸發寫入／刪除操作，維持「已修正但未驗證」。
- 建議接手順序：
  - 目前 18 項問題中 15 項已結案、3 項待必要時做寫入型實測；模組已升版至 `3.9`（`2026-11-25`）並記錄於 `README`，可檢視 `git diff` 後提交。

### 2026-11-25 11:36｜ego-browser 網站實機驗證、SSL 原生憑證庫補修與資料庫 EXPLAIN 實測

- 新發現：實測 `admin/main.php` 與 `admin/xoops.php` 時發現 Windows + UniServerZ 環境 cURL 未設 CA bundle 導致 `error 60 (unable to get local issuer certificate)`，已透過 `OnlineUpgrade::apply_curl_ssl_options()` 啟用 `CURLSSLOPT_NATIVE_CA` 解決（維持完整憑證驗證）。
- 已修正：`MC-003` 補充修補（變更檔案：`class/OnlineUpgrade.php`）。
- 已驗證：
  - `MC-003`、`MC-004`、`MC-012`、`MC-014`、`MC-015`、`MC-016`（結案）：以 `ego-browser` 登入本機站台（真實載入 **jQuery 4.0.0**），實測 `index.php`、`admin/main.php`（110 列）、`admin/xoops.php`（12 列）、`admin/phpini.php`、`admin/clean.php`（`clickAllCount=1`、全選切換 `0 -> 1`）、`admin/spam.php`（全選切換 `10 -> 0`）、`admin/spam.php?op=spam`，7 頁全數正常、0 錯誤；`adminer-plugins.php` 直接存取實測回傳 `403 Restricted access`。
  - `class/OnlineUpgrade.php` 重跑 PHP 8.3.36 / 8.4.27 / 8.5.12 lint 與 `tests/online_upgrade_permissions.php` 全數通過（exit=0）。
  - 資料庫實測（Adminer 連線 `ceag` 之 `x15f_tad_adm`）：`SHOW CREATE TABLE`、`SHOW INDEX` 與 `EXPLAIN` 證實為 `MyISAM`、僅 `PRIMARY(uid)`，查詢 `WHERE a.result=1 ORDER BY a.uid DESC` 為 `type=ALL`、`Using where; Using filesort`（佐證 `MC-017`）。
- 重新開啟：無
- 未執行的驗證與原因：
  - `MC-008`（批次停用/還原模組與區塊）、`MC-010`（`do_block()` 實際安裝區塊）、`MC-011`（`admin/clean.php` 實際刪除樣板）未執行破壞性寫入操作，暫維持「已修正但未驗證」。
- 建議接手順序：
  1. 確認是否處理第二批待決定項目（`MC-005`、`MC-006`、`MC-007`、`MC-009`、`MC-013`、`MC-017`、`MC-018`）與是否更新 `README`。

### 2026-11-25 11:15｜第一批安全與相容性修補及多版本 PHP 驗證

- 新發現：無
- 已修正：MC-001、MC-002、MC-003、MC-004、MC-008、MC-010、MC-011、MC-012、MC-014、MC-015、MC-016，以及 MC-013／MC-017／MC-018 中不影響權限與資料表結構的子項。變更檔案：`class/OnlineUpgrade.php`、`class/Update.php`、`class/UpgradeManifest.php`、`function.php`、`adminer-plugins.php`、`index.php`、`admin/clean.php`、`admin/spam.php`、`admin/phpini.php`、`admin/xoops.php`、`admin/header.php`、`admin/index.php`、`blocks/tad_adm_new.php`、`templates/sub_modules_list.tpl`、`templates/sub_patch_list.tpl`、`templates/sub_ssh_login_form.tpl`、`templates/tad_adm_adm_spam.tpl`、`templates/tad_adm_adm_clean.tpl`、`templates/tad_adm_adm_phpini.tpl`、`templates/tad_adm_adm_main.tpl`、`templates/tad_adm_adm_xoops.tpl`。
- 已驗證：
  - PHP 8.3.36 / 8.4.27 / 8.5.12 語法 lint（13 支修改 PHP 檔）：全數 0 語法錯誤
  - PHP 8.3.36 / 8.4.27 / 8.5.12 既有 CLI 測試（4 支 `tests/*.php`）：全數通過（exit=0），MC-001 結案
  - PHP 8.3.36 / 8.4.27 / 8.5.12 防禦性回歸測試（`resolve_package_download`、`sanitize_path`、`format_size`、`get_act_op`、`UpgradeManifest::resolve`）：全數通過（exit=0），MC-002 結案
- 重新開啟：無
- 未執行的驗證與原因：
  - 本機網站瀏覽器實測（`https://localhost` 前後台頁面渲染、Smarty 與 jQuery 互動）未執行：目前環境未安裝 `ego-browser` skill，且 `browser` 子代理回報 `chrome_devtools` MCP server 未連線（無可用瀏覽器控制工具）。
  - 本機資料庫 `SHOW INDEX` / `EXPLAIN` 未執行：無可用瀏覽器控制工具且尚未另行授權 CLI 連線。
- 建議接手順序：
  1. 待瀏覽器除錯連線恢復（或由您手動開啟前後台頁面）後，驗證標為「已修正但未驗證」的項目（MC-003、MC-004、MC-008、MC-010～MC-012、MC-014～MC-016）。
  2. 決定第二批項目（MC-005、MC-006、MC-007、MC-009、MC-013、MC-017、MC-018）的處理方向，並確認是否要更新 `README`。

### 2026-11-25 11:00｜全模組初檢（資安、PHP 8.3～8.5、Smarty 3～5、jQuery 4.0、MySQL）

- 新發現：MC-001～MC-018（共 18 項：高 10、中 7、低 1）
- 已修正：無（尚未修改程式碼，待使用者確認修正計畫與需決定項目）
- 已驗證：
  - PHP 8.3.36 / 8.4.27 / 8.5.12 語法 lint（48 檔，排除第三方套件與本地腳本）：全數 0 語法錯誤
  - PHP 8.3.36 / 8.4.27 既有 CLI 測試（4 支 `tests/*.php`）：全數通過
  - PHP 8.5.12 既有 CLI 測試：`upgrade_progress.php`、`upgrade_manifest_exclude.php`、`upgrade_manifest_chmod_php.php` 通過；`online_upgrade_permissions.php` 失敗（觸發 MC-001）
- 重新開啟：無
- 未執行的驗證與原因：
  - 本機資料庫 `SHOW INDEX` / `EXPLAIN` 稽核未執行：`$HOME\.config\xoops-module-check\local.json` 之 `activeProfile` 為 `ceag`（不含密碼），未獲本次連線授權且尚未確認與目前站台對應目標，故採靜態檢查。
  - Smarty 3/4/5 與 jQuery 4.0 瀏覽器端實機渲染與互動未執行：尚未啟動本機網站整合測試。
  - `tests/*.sh` 未執行：Windows PowerShell 環境未透過 bash 執行。
- 建議接手順序：
  1. 先修正可安全確認且不影響公開介面／權限的項目（優先 MC-001、MC-002、MC-003、MC-004、MC-008、MC-010、MC-011、MC-012、MC-014、MC-015、MC-016），並重跑 PHP 8.3/8.4/8.5 lint 與 CLI 測試驗證。
  2. 針對需決定的架構／權限／資料表項目（MC-005、MC-006、MC-007、MC-009、MC-013、MC-017、MC-018）取得使用者確認後分批實施。
