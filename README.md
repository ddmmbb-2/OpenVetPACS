# OpenVet PACS

**專為動物醫院設計的免費、本地端 DICOM 影像儲存、查詢、閱片及分享系統。**

OpenVet PACS 基於 PHP、SQLite、DCMTK、GDCM、OHIF 與 WinSW，讓中小型動物醫院可以利用既有 Windows + Apache/PHP 環境自行部署 PACS，不需另外架設 MySQL、Node.js 或 Docker，也不需依賴付費雲端儲存服務。

- 發行版本：**v0.1.0**（程式版本 v0.1.0-alpha.7.11）
- 主要平台：Windows x64
- 主要用途：動物醫院 X-RAY（DX/CR）2D 影像管理
- 已由開發者完成 Windows 實機安裝測試（2026-12-10）

> 目前仍為 Alpha 開發測試版。首次安裝測試通過不代表已完成所有臨床、安全、長期運行及災難復原驗收。請保留原有 PACS 與獨立備份，不應將本版作為唯一的臨床影像儲存系統。

## 下載與快速開始

### [下載 Windows 完整安裝包（ZIP）](https://github.com/ddmmbb-2/OpenVetPACS/releases/download/v0.1.0/OpenVet-PACS-v0.1.0-alpha.7.11.zip)

[查看 v0.1.0 發行頁](https://github.com/ddmmbb-2/OpenVetPACS/releases/tag/v0.1.0) · [所有 Releases](https://github.com/ddmmbb-2/OpenVetPACS/releases)

**一般使用者請下載 Releases 中自行上傳的完整 ZIP，而不是 GitHub 自動產生的 Source code (zip)，也不是 Code → Download ZIP。**

完整安裝包已整合 DCMTK、GDCM、WinSW 與 OHIF 1.03 等 PACS 所需第三方工具，無須再逐一下載或自行編譯。Apache 與 PHP 執行環境仍需自行準備（可沿用既有網站環境）。

安裝順序：解壓縮 → 設定網站指向 public/ → 開啟網頁完成初始化 → 以管理員身分執行服務安裝程式 → 確認兩個背景服務心跳 → 實際傳送 DICOM 測試。

## 主要功能

- DICOM C-STORE 自動收件、索引、去重與 UID 衝突隔離。
- 遠端 PACS C-ECHO、C-FIND、C-GET 查詢與勾選批次匯入。
- 依病歷號碼、動物名稱、檢查日期搜尋影像。
- 內建 OHIF 網頁閱片，支援單張 DICOM 及整筆檢查 ZIP 下載。
- JPEG 2000 Lossless 無損壓縮、完整資料集往返驗證及容量統計。
- QR Code 一鍵分享、期限設定、撤銷及指定紀錄重新列印；飼主可免登入閱片及下載指定檢查。
- 管理員修改病歷號碼並同步 DICOM 與索引；安全刪除檢查後允許設備重新傳送。
- Windows Service 獨立背景接收及工作程序，關閉瀏覽器仍可執行。
- SQLite 單一影像索引與 SHA-256 分層檔案儲存，無須 index.dat。

CT/MRI 可嘗試收存、索引及下載（依工具及傳輸協商相容性），但本系統不提供 CT/MRI 專用閱片、MPR 或 3D 功能。

## 1. 系統需求

| 項目 | 說明 |
| --- | --- |
| 作業系統 | Windows x64，以 Windows 10 為主要開發測試環境 |
| Web Server | 既有 Apache，支援 PHP 及 PATH_INFO |
| PHP | 建議 PHP 8.4 / 8.5，須有 WEB PHP 及 CLI（php.exe）；已測 PHP 8.5.13 |
| PHP 功能 | PDO_SQLite、Session、proc_open；DICOM ZIP 及新版 QR 分享需 ZipArchive（zip extension） |
| 資料庫 | SQLite，由網頁安裝精靈自動建立 |
| 瀏覽器 | 建議 Chrome 或 Edge |
| 磁碟 | 本機磁碟，預留影像、暫存、壓縮及備份空間 |
| 安裝權限 | 首次 Windows Service 註冊須有本機系統管理員權限 |

本專案不安裝或修改 Apache/PHP，不修改原有 php.ini，也不建立 Windows 全域環境變數。WEB 與 CLI 可能使用不同 INI，須分別滿足功能需求。

可沿用 EasyWebRS 或其他既有 Apache/PHP 環境，同一台主機可部署不同 PHP 版本；每套 PACS 須有獨立專案、資料目錄及 DICOM Port。

## 2. 首次安裝：網頁初始化

1. 下載上方 Release 完整 ZIP，解壓縮至預定長期使用的安裝位置。建議使用專用服務目錄，例如 `C:\OpenVetPACS`。
2. 使用既有 Apache 網站管理器建立站台或 Alias，指向 PACS 的 **public/**，並確認 PATH_INFO 可用。
3. 在伺服器本機開啟網站，例如 `http://127.0.0.1:8080/`（實際網址及 Port 依 Apache 設定）。
4. 依網頁安裝精靈檢查環境，設定 AE Title、DICOM Port、管理員帳密與一般使用者共用密碼（兩組不同，各 12–72 bytes）。
5. 完成後系統自動建立 `config.local.php`、SQLite 與資料目錄，使用管理員登入。
6. **網頁初始化完成後，繼續第 3 節註冊 Windows Service。** 尚未安裝服務時，背景 Worker 或 Receiver 未啟動屬正常情況。

**安全提醒：只公開 public/，不可將整個專案直接公開於 HTTP。** app、core、service、dcmtk、gdcm、資料、設定檔及金鑰須禁止 HTTP 直接存取。建議將專案根目錄放在其他網站根目錄以外；不可僅依賴 .htaccess。首次初始化限制他人存取；遠端初始化需依技術文件使用私有 install-key.txt 與 HTTPS。

## 3. 安裝 Windows 背景服務（必要）

網頁初始化與 Windows Service 安裝為兩個獨立步驟。首次服務註冊需在伺服器本機操作，完成後日常啟停及重啟可由 PACS 網頁管理。

### 3.1 執行安裝程式

1. 開啟 PACS 的 `service/` 資料夾，確認 `WinSW-x64.exe` 存在（完整包已附）。
2. 對 `install-services.cmd` 按右鍵，選擇「以系統管理員身分執行」。無須自行輸入 PowerShell 指令。
3. 出現 `PHP CLI full path` 時，輸入實際 php.exe 完整路徑，例如 `C:\php\php.exe`。若顯示的預設值正確，直接按 Enter。不要填 php-cgi.exe 或 php.ini。
4. 安裝器會自動辨識 php-cli.ini（優先）或 php.ini、ext/，並使用該 PHP 目錄下的 conf.d（選用）。確認畫面列出的路徑正確，且出現 `PDO_SQLite and proc_open child preflight passed.`。
5. 出現 `WEB Windows account` 時，填入實際 Apache/PHP 執行程序的 Windows 帳號（不是 PACS 網頁登入帳號），以授予網頁日常啟停服務的必要權限。
6. 若安裝器列出必要上層目錄並詢問 `Apply these ancestor ACLs? (Y/N; N skips additional grants)`，確認路徑與權限範圍後，輸入 Y 套用。若現有權限已足夠可選 N；若不足，服務可能仍無法啟動。
7. 安裝器自動註冊並啟動 Worker 與 Receiver，設定開機自啟及異常復原，並檢查實際子程序心跳。

WEB Windows account 填寫範例：

| Apache/PHP 實際執行帳號 | 填寫方式 |
| --- | --- |
| LocalSystem | 留空按 Enter，無須額外委派 |
| Local Service | `NT AUTHORITY\LOCAL SERVICE` |
| Network Service | `NT AUTHORITY\NETWORK SERVICE` |
| 本機使用者 | `COMPUTER\username`（換成實際電腦名稱與帳號） |

若由桌面網站管理器啟動 Apache，可從 Windows 工作管理員「詳細資料」查看 httpd.exe 或 PHP 程序的使用者名稱；若確定使用目前登入帳號，也可用 CMD 的 `whoami` 取得完整名稱。不要授權 Everyone 或 Users。

### 3.2 確認服務安裝成功

安裝程式預期顯示：

```text
Checking actual service child heartbeats...
worker heartbeat verified: True
receiver heartbeat verified: True
```

兩個心跳皆為 True 才表示初始服務驗證通過。接著進入 PACS 管理員 → 系統狀態，確認各背景程序狀態，並測試網頁重啟及實際 DICOM 傳送。SCM 顯示 RUNNING 或服務註冊成功，不等同影像已可正常入庫。

| Windows Service | 用途 |
| --- | --- |
| OpenVet PACS worker | 本機自動入庫、索引、遠端 C-GET、影像壓縮及維護 |
| OpenVet PACS receiver | 監督 DCMTK storescp，接收設備傳送的 DICOM |

也可透過 Windows 的 `services.msc` 檢查服務。關閉瀏覽器不需停止服務；開機、登出 Windows、停止 Apache、異常復原及長期運行等情境仍應逐一驗收。

### 3.3 PHP 與 Windows 權限設計

- 安裝器及所有 PHP 背景子程序使用明確的 `-c` INI 路徑及 `-d extension_dir` 設定，避免不同 PHP 版本的設定互相干擾。
- EasyWebRS 環境變數僅設定於安裝器程序與個別 WinSW 服務，不修改 Windows 全域環境或原 php.ini。若有自訂額外 INI 目錄，須確認必要設定已納入該 PHP 的 INI 或 conf.d。
- 預設服務帳號為低權限 LocalService，不需要改成 LocalSystem。
- 若 PHP 或 PACS 安裝在 Desktop 等使用者目錄，LocalService 可能無法解析上層路徑。alpha.7.11 安裝器可補授必要上層目錄的讀取／執行權限（僅該目錄、不新增向子目錄繼承的權限、不修改磁碟根目錄）。
- 此授權允許列出上層目錄項目名稱，解除服務時不會自動撤銷。若不希望服務帳號能列出個人目錄，建議改用專用服務目錄。

### 3.4 常見安裝問題

| 問題 | 處理方式 |
| --- | --- |
| PHP Startup：找不到 curl、fileinfo 等 DLL | 檢查安裝器辨識的 php.exe、INI、ext 及 DLL 相依性；不要為 PACS 任意修改全域 PHP 環境 |
| Service already installed | 先停止舊服務，再以管理員身分執行 uninstall-services.cmd，之後重新安裝 |
| Windows 錯誤 1067 / 心跳 False | 檢查最新 Watchdog 日誌、LocalService 目錄權限、PHP open_basedir、外部工具及監聽埠 |
| proc_open() 的 cwd 為 false | 舊版工作目錄問題，請更新至 alpha.7.11 並重新註冊服務 |
| 背景工作目錄不存在或無法存取 | 確認實際目錄存在；檢查 LocalService 上層目錄權限及 open_basedir |
| 網頁無法啟停服務 / 錯誤 5 | 確認 WEB Windows account 是 Apache/PHP 實際程序帳號及服務 ACL |
| 主機區網 IPv4 留空 | 此欄位僅供設備連線參考，不是 Worker 或 Receiver 的必要啟動條件 |

日誌位於資料目錄（預設 `OpenVet-PACS-data/logs/`），優先查看 worker-watch-error.log、receiver-watch-error.log、worker.wrapper.log、receiver.wrapper.log 及相應 err.log。安裝器驗證失敗時亦會顯示近期日誌。

## 4. 設定 X-RAY 與遠端 PACS

### X-RAY 設備

管理員在「系統狀態」確認 Receiver 正常，將以下資料填入 X-RAY 設備的 DICOM 傳送目的地：

| 欄位 | 預設／範例 |
| --- | --- |
| Destination AE Title | OPENVET |
| IP Address | PACS 主機實際區網 IPv4，例如 192.168.1.100 |
| DICOM Port | 11112 |

請依實際設定修改。DICOM Port 與網站 HTTP/HTTPS Port 不同。先測 C-ECHO，再實際傳送一筆檢查，依拍攝日期或選擇全部日期確認入庫。

預設不限制來源 AE/IP，請使用 Windows 防火牆限制可信院內設備的連線範圍，不要將 DICOM Port 暴露於公網。本專案不自動修改防火牆或路由器。

### 遠端 PACS 匯入

管理員進入「來源設定」，新增來源名稱、IP、PORT、遠端 AE Title、本機 Calling AE Title 並執行 C-ECHO。接著在「遠端匯入」搜尋並勾選檢查，按下載匯入。

透過 C-GET 在背景取得影像，不會修改或刪除來源 PACS 資料。來源須支援 C-GET 及相應傳輸協商；C-ECHO 成功不代表 C-GET 一定成功。

## 5. JPEG 2000 無損壓縮

管理員進入「影像壓縮」，確認 GDCM、DCMTK 及背景程序可用，再將新影像儲存方式切換為 JPEG 2000 Lossless Only。

- 預設停用；啟用後只自動處理符合條件的新影像。
- 支援未壓縮、單影格、單色 DX/CR（8/16-bit），單檔最大 256 MiB。
- 採 Transfer Syntax UID 1.2.840.10008.1.2.4.90，不進行有損重新壓縮。
- 先正常入庫，再由獨立程序壓縮；完整資料集往返驗證通過且容量變小才替換正式檔案。
- 失敗時保留原始格式，管理員可重試；OHIF 可選伺服器按需無損解壓模式。
- 歷史影像批次壓縮尚未提供。

開發測試中兩張 11.12 MiB X-RAY 影像分別壓縮至 7.17、7.41 MiB，合計節省約 34.4%；實際壓縮率依設備及影像內容而異。

## 6. 院內操作及權限

| 功能 | 一般使用者 | 管理員 |
| --- | --- | --- |
| 影像查詢、閱片、下載 | ✓ | ✓ |
| QR Code 建立、重印、修改期限、撤銷 | ✓ | ✓ |
| QR Code 分享設定 | — | ✓ |
| 遠端匯入、傳輸管理 | — | ✓ |
| 檢查維護、修改病歷號碼、刪除 | — | ✓ |
| 來源設定、系統狀態、影像壓縮 | — | ✓ |

一般使用者使用全院共用密碼，管理員另有帳號與密碼。後端會驗證管理操作權限；共用帳號無法精確追溯個別操作人員。

管理員修改病歷號碼會同步 DICOM Patient ID 與 SQLite 索引；刪除檢查後影像保留在私有 quarantine/study-maintenance/，可讓設備重新傳送相同 UID。修改／刪除會撤銷既有分享。刪除封存尚無自動清除期限或網頁還原功能。

## 7. QR Code 分享

管理員先設定 HTTPS 分享入口、院所名稱及預設期限（預設四個月）。一般使用者在影像查詢點選 QR Code，即依預設期限建立新連結並跳至列印頁，不需逐筆勾選同意。

分享列表可選擇任意有效紀錄重印、修改期限及撤銷。飼主掃描 QR Code 即可免登入閱片或下載指定檢查 DICOM ZIP。新分享限指定檢查的 1–200 張單影格 DX/CR，需 OHIF 與 PHP ZipArchive。舊版僅保存雜湊的分享可能需要重新建立才能重印。

**分享不是去識別化。** DICOM 可能包含飼主資料、病歷號及影像內文字。持有有效連結者可存取，已下載副本無法撤回；院方應確認授權。OHIF 1.03 為舊版，尚未完成對外安全審查。對外部署須先完成 HTTPS、獨立訪客路由隔離、限流與安全驗收，不建議直接公開整個 PACS。

## 8. 更新、搬移及解除服務

由 alpha.7.8 或更早版本、或其他未套用 alpha.7.11 服務設定的版本升級時，建議重新註冊兩個服務：

1. 暫停影像傳輸與背景工作，停止 Worker、Receiver 並確認程序退出。
2. 確認無 WEB 寫入，離線備份設定及完整資料目錄。
3. 以管理員身分執行既有 `service/uninstall-services.cmd`。
4. 覆蓋新版程式到原安裝目錄，保留資料與設定。
5. 以管理員身分執行新版 `service/install-services.cmd`，確認兩個心跳為 True，並實測收件與閱片。

務必保留 `config.local.php`、完整資料目錄（SQLite、storage、incoming、quarantine、work、logs、share-print.key）、DCMTK/GDCM/OHIF 及 WinSW 等必要工具。不要重新初始化資料庫。重新註冊時由新版安裝器產生服務 EXE/XML，不要用舊 XML 覆蓋新設定。

解除安裝 Windows Service 不等於移除 PACS，不會刪除影像或資料庫。搬移 PACS 或更換 PHP 路徑前先解除服務註冊；搬移後核對設定與資料路徑並重新註冊。

未來僅 WEB 更新通常不必重新註冊服務；涉及 PHP 執行環境、服務 XML 或 ACL 的更新須依該版說明辦理。

目前正式備份還原、完整索引對帳及歷史影像批次壓縮仍在開發規劃中。請自行建立離線一致性備份並測試還原，不要只複製仍在寫入的 SQLite 主檔。

## 9. 目錄結構與第三方工具

完整 Release 已附所需 PACS 工具，下表主要供原始碼部署、維護或補齊缺漏使用。

| 工具 | 放置位置 | 用途 |
| --- | --- | --- |
| [DCMTK](https://dcmtk.org/en/dcmtk/dcmtk-tools/) | `dcmtk/bin/` | DICOM 通訊、解析及維護（必要） |
| [WinSW 2.12.0](https://github.com/winsw/winsw/releases/tag/v2.12.0) | `service/WinSW-x64.exe` | Windows Service（必要） |
| [GDCM](https://github.com/malaterre/GDCM/releases) | `gdcm/bin/` | JPEG 2000 無損壓縮及相容閱片 |
| [OHIF 1.03（Conquest 單檔）](https://github.com/marcelvanherk/Conquest-DICOM-Server/blob/master/webserver/htdocs/app/ohif/ohif1.03_min.js) | `public/ohif/ohif1.03_min.js` | 網頁閱片 |

如從原始碼自行部署，請選擇經驗證且具安全修補的 Windows x64 Binary，保留 DLL、字典及其他相依資源；不要只複製個別 EXE。DCMTK 至少需 echoscu.exe、findscu.exe、getscu.exe、storescp.exe、dcmdump.exe、dcm2json.exe、dcmodify.exe、dcmconv.exe；舊版 QR PNG 預覽另需支援 PNG 的 dcmj2pnm.exe。GDCM 壓縮使用 gdcmconv.exe。必要時依上游文件安裝 Visual C++ Runtime 等執行環境。

```text
OpenVetPACS/
├─ app/
├─ core/
├─ docs/
├─ dcmtk/bin/
├─ gdcm/bin/
├─ public/                     唯一 HTTP 公開目錄
│  ├─ index.php
│  └─ ohif/ohif1.03_min.js
├─ service/
│  ├─ WinSW-x64.exe
│  ├─ install-services.cmd
│  └─ uninstall-services.cmd
├─ config.example.php
├─ config.local.php            初始化產生
└─ OpenVet-PACS-data/          初始化產生，禁止公開
   ├─ pacs.sqlite
   ├─ storage/
   ├─ incoming/
   ├─ quarantine/
   ├─ logs/
   ├─ work/
   └─ share-print.key          首次建立新版分享時產生
```

## 10. 詳細文件與版本紀錄

以下為原始碼目錄中的開發及技術文件，部分保留歷史版本的安裝方式；一般新安裝請以本頁與完整 Release 為準。

- [alpha.7.11 原始碼](OpenVet-PACS-v0.1.0-alpha.7.11/)
- [Windows Service 上層目錄權限修正](OpenVet-PACS-v0.1.0-alpha.7.11/docs/alpha.7.11-service-acl.md)
- [Windows Service 工作目錄修正](OpenVet-PACS-v0.1.0-alpha.7.11/docs/alpha.7.10-service-cwd.md)
- [PHP CLI 環境相容性](OpenVet-PACS-v0.1.0-alpha.7.11/docs/alpha.7.9-php-runtime.md)
- [Windows Service 技術文件](OpenVet-PACS-v0.1.0-alpha.7.11/docs/Windows-Service.md)
- [權限與 QR Code 分享](OpenVet-PACS-v0.1.0-alpha.7.11/docs/alpha.7.8-web-sharing.md)
- [檢查維護](OpenVet-PACS-v0.1.0-alpha.7.11/docs/alpha.7.7-study-maintenance.md)
- [JPEG 2000 壓縮](OpenVet-PACS-v0.1.0-alpha.7.11/docs/alpha.7.5-jpeg2000.md)
- [JPEG 2000 單影格相容修正](OpenVet-PACS-v0.1.0-alpha.7.11/docs/alpha.7.6-jpeg2000.md)
- [OHIF 整合](OpenVet-PACS-v0.1.0-alpha.7.11/docs/OHIF.md)
- [CHANGELOG](OpenVet-PACS-v0.1.0-alpha.7.11/CHANGELOG.md)

## 授權及第三方專案

本專案以免費、開源分享為目標；本專案正式授權以後續公布的 LICENSE 為準。DCMTK、GDCM、WinSW、OHIF、QR Code 等第三方元件仍依各自授權條款使用與散布，不因本專案而變更授權。發行包應依各上游授權保留必要的授權聲明及其他散布義務。

歡迎動物醫院、獸醫師及開發者參與測試與回報問題：[GitHub Issues](https://github.com/ddmmbb-2/OpenVetPACS/issues)。請勿在公開 Issue 上傳含飼主或病患資料的 DICOM、資料庫、金鑰或未去除敏感資訊的日誌。
