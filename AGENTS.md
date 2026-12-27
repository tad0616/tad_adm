# tad_adm 開發指引

## 模組概述

- 用途：XOOPS「站長工具箱」模組，提供模組／佈景／區塊／素材線上安裝升級、XOOPS 核心線上升級、主機 PHP 環境檢視、畫面救星（清除快取與批次停用／復原模組與區塊）、清理垃圾帳戶、前台站長急救維護，以及內嵌 Adminer 資料庫管理功能。
- 重要入口與目錄：
  - `xoops_version.php`：模組基本資訊、偏好設定、資料表、區塊與樣板定義
  - `index.php`、`function.php`：前台站長登入、緊急維護工具與共用函式
  - `admin/`：後台管理入口（`main.php` 線上安裝升級、`xoops.php` XOOPS 升級、`upgrade_progress.php` 升級進度查詢、`phpini.php` 主機環境、`clean.php` 畫面救星、`spam.php` 清理垃圾帳戶、`about.php` 關於）
  - `class/`：模組核心類別（`OnlineUpgrade.php`、`UpgradeManifest.php`、`UpgradeProgress.php`、`UpgradeRequest.php`、`Helper.php`、`Update.php` 等）
  - `pma.php`、`adminer.php`、`adminer-plugins.php`、`adminer-plugins/`：Adminer 資料庫管理入口與外掛
  - `blocks/tad_adm_new.php`：新的垃圾帳戶區塊
  - `include/onUpdate.php`、`preloads/`、`sql/mysql.sql`：模組更新程式、自動載入與 `tad_adm` 資料表結構
  - `templates/`、`language/`、`js/`、`css/`：Smarty 樣板、`tchinese_utf8`／`english` 語系檔與前端資源
  - `tests/`：線上升級與 manifest 相關測試腳本
  - `README`：版本更新記錄（無副檔名）

## 上層 XOOPS 開發指引

- 調查或規劃程式變更、修改程式／模板／資料表，或安排測試與版本更新前，先讀 `../../CLAUDE.md`（相對於本檔），再查閱與任務相關的模組文件。不假設客戶端會自動載入上層指引。
- 若無法讀取上層指引，明確回報。若上層指引與模組規則有衝突，先指出，不自行取捨。

## 開工前讀什麼

回覆開頭列出實際讀過的相關文件；未閱讀的文件不列為已讀。

| 任務主題 | 先讀文件 |
|---|---|
| 模組設定、偏好設定與資料表 | `xoops_version.php`、`sql/mysql.sql`、`include/onUpdate.php` |
| 線上安裝升級與 XOOPS 核心升級 | `admin/main.php`、`admin/xoops.php`、`admin/upgrade_progress.php`、`class/OnlineUpgrade.php`、`class/UpgradeManifest.php`、`class/UpgradeProgress.php`、`class/UpgradeRequest.php` |
| 畫面救星、主機環境與垃圾帳戶清理 | `admin/clean.php`、`admin/phpini.php`、`admin/spam.php`、`blocks/tad_adm_new.php` |
| 前台急救維護與 Adminer | `index.php`、`function.php`、`pma.php`、`adminer.php`、`adminer-plugins.php` |
| 版本變更記錄 | `README` |

## 編碼與分析慣例

- 修改前先讀相關原始碼，確認入口、呼叫關係與共用影響；沿用模組既有的命名與寫法。
- 若 CodeGraph MCP 或 CLI 可用且已有可用索引，可先查詢，再以原始碼核對；否則使用工作區搜尋。
- 模組透過 `preloads/autoloader.php` 載入 `XoopsModules\Tad_adm\*`，並相依於 `tadtools`（`XoopsModules\Tadtools\*`）；呼叫共用工具前先核對實際原始碼。

## 邊界

- `adminer.php`、`class/DunZip2.php`、`class/pclzip.lib.php` 屬第三方套件檔案，非必要不直接改寫上游原始碼。
- `.gitignore` 已排除本地管理腳本 `manager_tn.php`、`manager_xc.php`，勿納入版本控制或混入模組通用邏輯。

## 驗證

- PHP 語法檢查：在模組根目錄執行 `php -l <修改檔案>`，預期輸出 `No syntax errors detected`。
- 升級模組測試腳本：修改線上升級或 manifest 邏輯時，可在模組根目錄執行對應的 CLI 測試（如 `php tests/upgrade_progress.php`、`php tests/online_upgrade_permissions.php`、`php tests/upgrade_manifest_exclude.php`、`php tests/upgrade_manifest_chmod_php.php`），預期結束碼為 `0` 且無例外錯誤；`tests/*.sh` 需於支援 bash 的環境執行。
- 回報實際執行的檢查，以及未執行的項目與原因。

## 瀏覽網站
需要瀏覽或操作網頁時，使用 ego-browser skill ，若需要登入，記下 TaskSpace ID，呼叫 handOff() 後停下，不要呼叫 finish()。等我回覆「已登入」或「登入完成」，再接回同一個 TaskSpace 繼續操作。

## XOOPS 模組檢查

當使用者說「檢查此模組」或「檢查這個模組」時，先讀取並依照
`C:\Users\tad\.agents\skills\xoops-module-check\SKILL.md` 執行，
不要改用一般程式碼審查流程。

若目前工作目錄位於某個 XOOPS 模組內，以最近一層含 `xoops_version.php`
的上層目錄作為模組根目錄；若無法唯一判定，先詢問要檢查哪個模組。
預設檢查並修正；若使用者說「只報告」，則不修改檔案。

## 修補追蹤與交接

若模組根目錄已有 `MODULE-CHECK.md`，接手稽核或既有修補前，
先讀目前問題清單與最近一次紀錄，再依問題編號核對原始碼及驗證結果。
「已修正但未驗證」不等於結案；優先補做對應的驗證。
追蹤檔不是開發指引，也不構成額外的修改授權。
