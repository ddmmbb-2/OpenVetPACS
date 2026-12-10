# OpenVet PACS

**免費、本地端 DICOM 醫療影像儲存、查詢、閱片及分享系統。**

OpenVet PACS 以醫院實際影像管理需求為出發點，基於 Apache、PHP、SQLite、DCMTK、GDCM、OHIF 與 WinSW，提供可獨立部署的 PACS Server。無須另外架設 MySQL、Node.js 或 Docker，也不需依賴付費雲端儲存服務。

**下載、解壓縮、執行 INSTALL.bat，即可開始部署。**

- 目前發行版本：**v0.1.1（程式版本 v0.1.1-alpha.4）**
- 主要平台：Windows x64
- 主要用途：X-RAY（DX/CR）2D 醫療影像管理
- 已完成 Windows 實機安裝、背景服務及區網 DICOM 傳輸測試（2026-12-10）

> 本版本仍屬 Alpha 開發測試版，尚未完成全部臨床、安全、長期運行及災難復原驗收，亦未宣稱具備醫療器材認證或正式診斷用途資格。請保留原有 PACS 與獨立備份，不應將本版作為唯一的臨床影像儲存系統。

## 下載與快速開始

### [下載 Windows 一鍵部署完整版（ZIP）](https://github.com/ddmmbb-2/OpenVetPACS/releases/download/v0.1.1/OpenVet-PACS-v0.1.1-alpha.4.zip)

[查看 v0.1.1 發行頁](https://github.com/ddmmbb-2/OpenVetPACS/releases/tag/v0.1.1) · [所有 Releases](https://github.com/ddmmbb-2/OpenVetPACS/releases)

**一般使用者請下載 Releases 附件 `OpenVet-PACS-v0.1.1-alpha.4.zip`，而非 GitHub 自動產生的 Source code (zip) 或 Code → Download ZIP。**

完整部署包已包含 Apache、PHP、SQLite、DCMTK、GDCM、OHIF 及 WinSW，無須逐一下載、編譯或另外架設 Apache/PHP。若 Windows 缺少必要的 Microsoft Visual C++ Redistributable，仍須依提示補充安裝。

## 主要功能

- DICOM C-STORE 自動收件、索引、去重及 UID 衝突隔離。
- 遠端 PACS C-ECHO、C-FIND、C-GET 查詢與勾選批次匯入。
- 依病歷號碼、病患名稱及檢查日期搜尋影像。
- 內建 OHIF 網頁閱片，支援單張 DICOM 及整筆檢查 ZIP 下載。
- JPEG 2000 Lossless 無損壓縮、完整資料集往返驗證及容量統計。
- QR Code 一鍵分享、期限設定、撤銷與指定紀錄重新列印；訪客可免登入閱片及下載指定檢查。
- 管理員可修改病歷號碼，同步 DICOM 與 SQLite 索引，或安全刪除檢查後允許設備重新傳送。
- Windows Service 獨立背景運作，無須保持瀏覽器或命令視窗開啟。
- SQLite 單一影像索引與 SHA-256 分層檔案儲存，無須 index.dat。
- Windows 自動部署、連接埠衝突偵測、區網配置及選配防火牆規則。

CT/MRI 可嘗試收存、索引及下載（依工具與傳輸協商相容性），但目前不提供 CT/MRI 專用閱片、MPR 或 3D 功能。

## 1. 系統需求與內建環境

| 項目 | 說明 |
| --- | --- |
| 作業系統 | Windows x64，以 Windows 10 為主要開發測試環境 |
| Web Server | Apache 2.4.71 x64（VS18），完整包內附 |
| PHP | PHP 8.5.13 x64 Thread Safe（VS17），完整包內附 |
| 資料庫 | SQLite，由網頁安裝精靈自動建立 |
| DICOM 工具 | DCMTK、GDCM，完整包內附 |
| 網頁閱片 | OHIF 1.03，完整包內附 |
| 背景服務 | WinSW，完整包內附 |
| 瀏覽器 | 建議 Chrome 或 Edge |
| 磁碟 | 本機磁碟，預留影像、暫存、壓縮與備份空間 |
| 安裝權限 | Windows 本機系統管理員 |

各執行環境集中於專案目錄內。安裝器依實際路徑建立獨立 Apache/PHP 設定，不修改既有網站的 php.ini 或 Windows 全域 PATH。

## 2. Windows 一鍵部署

1. 下載完整 ZIP，解壓縮至預定長期使用的目錄，例如 `C:\OpenVetPACS`。
2. 對 `INSTALL.bat` 按右鍵，選擇「以系統管理員身分執行」。
3. 依提示確認 HTTP Port、必要權限與執行環境。
4. 安裝器啟動 Apache 並自動開啟瀏覽器。
5. 在網頁安裝精靈設定 AE Title、DICOM Port、管理員帳密及一般使用者共用密碼（兩組不同，各 12–72 bytes），建立 SQLite 資料庫。既有初始化資料則直接沿用。
6. 保持安裝視窗開啟，回到 BAT 繼續選擇區網 IPv4 及防火牆設定。
7. 安裝器註冊 Worker 與 Receiver，完成服務心跳、HTTP/PHP 及 DICOM C-ECHO 驗證。
8. 顯示最終 `INSTALL PASS` 後登入 PACS，實際測試影像傳送、入庫及閱片。

安裝程式會自動建立必要設定及 NTFS 權限，以低權限服務帳號執行。若安裝於 Desktop 等使用者目錄，可能詢問是否授予 LocalService 必要的上層目錄讀取／通過權限；請確認路徑與權限範圍後再同意。

**安裝完成後請勿直接搬移程式目錄。**

### 區網與防火牆設定

| 用途 | 預設值 |
| --- | --- |
| 本機網頁 | http://127.0.0.1:8080/ |
| HTTP Port | TCP 8080 |
| DICOM Port | TCP 11112 |
| AE Title | OPENVET |

安裝時會列出本機 IPv4 位址。若需要其他電腦存取 PACS，請輸入實際區網 IP 對應的編號（例如 `1`），不要直接按 Enter 選擇預設 `0`；`0` 表示僅本機網頁存取。

Windows 網路類型須為私人網路（Private）或網域網路（Domain），才能啟用本版本的區網部署及自動防火牆設定。若顯示 Public，且確認為可信任的院內網路，請先在 Windows 網路設定中將該網路調整為 Private，再重新執行安裝。

選擇同意後，安裝器可建立本套 PACS 專屬 HTTP 與 DICOM 入站防火牆規則，依實際 Port、程式及區網範圍限制連線。不會關閉 Windows 防火牆或修改路由器。建議使用固定 IP 或 DHCP 保留位址；IP 改變後需重新配置。

例如主機 IP 為 192.168.1.100，區網網頁網址即為 `http://192.168.1.100:8080/`。請以實際安裝設定為準。

## 3. Windows Service 與管理工具

| 服務 | 用途 |
| --- | --- |
| Apache | 網頁服務及 PHP 執行環境 |
| Worker | 影像入庫、索引、遠端匯入、壓縮及維護 |
| Receiver | 監督 DCMTK storescp，接收 DICOM 影像 |

三個服務設計為開機自動啟動，配置異常復原機制，日常不需登入 Windows 桌面或保持瀏覽器開啟。

| 管理腳本 | 功能 |
| --- | --- |
| `INSTALL.bat` | 安裝或重新安裝服務 |
| `START.bat` | 啟動服務 |
| `STOP.bat` | 停止服務 |
| `RESTART.bat` | 重新啟動服務 |
| `STATUS.bat` | 查看服務、監聽及防火牆資訊 |
| `UNINSTALL.bat` | 解除服務註冊，可選擇移除專屬防火牆規則 |

請以系統管理員身分執行管理工具。

服務註冊成功或 SCM 顯示 RUNNING 並不等同影像已正常入庫。請確認實際背景程序心跳、C-ECHO，並測試影像傳送及閱片。

### 常見安裝問題

| 問題 | 處理方式 |
| --- | --- |
| HTTP 或 DICOM Port 已占用 | 依安裝器顯示的程序與服務路徑確認來源；更換 Port 或經確認停止舊版 PACS |
| 無法載入 PHP DLL | 確認完整解壓縮、VC++ Runtime 與獨立 PHP 環境 |
| 服務無法啟動或心跳 False | 查看安裝器日誌、Windows 事件檢視器及 LocalService 路徑權限 |
| 本機可開啟但區網無法連線 | 確認選擇區網 IPv4、Private/Domain 網路、實際監聽及防火牆規則 |
| DICOM 可連線但影像未出現 | 檢查 Worker 心跳、收件索引及實際檢查日期 |

Apache 安裝日誌位於 `scripts/service-runtime/state/logs/`，PACS 背景日誌預設位於 `OpenVet-PACS-data/logs/`。

## 4. 設定 X-RAY 與遠端 PACS

### X-RAY 設備

在管理員「系統狀態」確認 Receiver 正常，將下列設定填入設備的 DICOM 傳送目的地：

| 欄位 | 預設／範例 |
| --- | --- |
| Destination AE Title | OPENVET |
| IP Address | PACS 主機實際區網 IPv4 |
| DICOM Port | 11112 |

先測 C-ECHO，再實際傳送一筆檢查，依拍攝日期或選擇全部日期確認入庫。DICOM Port 與網站 HTTP/HTTPS Port 不同。

預設不限制來源 AE/IP；應透過防火牆及院內網路管理限制可信設備。不要將 DICOM Port 暴露於公網。

### 遠端 PACS 匯入

管理員進入「來源設定」，新增來源名稱、IP、PORT、遠端 AE Title、本機 Calling AE Title 並執行 C-ECHO。接著在「遠端匯入」搜尋並勾選檢查，按下載匯入。

透過 C-GET 在背景取得影像，不會修改或刪除來源 PACS 資料。來源須支援 C-GET 及相應傳輸協商；C-ECHO 成功不代表 C-GET 一定成功，仍需核對匯入結果。

## 5. JPEG 2000 無損壓縮

管理員進入「影像壓縮」，確認 GDCM、DCMTK 及背景程序可用，再將新影像儲存方式切換為 JPEG 2000 Lossless Only。

- 預設停用，啟用後只自動處理符合條件的新影像。
- 支援未壓縮、單影格、單色 DX/CR（8/16-bit），單檔最大 256 MiB。
- 採 Transfer Syntax UID 1.2.840.10008.1.2.4.90，不進行有損重新壓縮。
- 先正常入庫，再由獨立程序壓縮；完整資料集往返驗證通過且容量變小才替換正式檔案。
- 失敗時保留原始格式，管理員可重試；OHIF 可選伺服器按需無損解壓模式。
- 歷史影像批次壓縮尚未提供。

開發測試中兩張 11.12 MiB X-RAY 影像分別壓縮至 7.17、7.41 MiB，合計節省約 34.4%；實際壓縮率依設備與影像內容而異。

## 6. 院內操作及權限

| 功能 | 一般使用者 | 管理員 |
| --- | --- | --- |
| 影像查詢、閱片、下載 | ✓ | ✓ |
| QR Code 建立、重印、修改期限、撤銷 | ✓ | ✓ |
| QR Code 分享設定 | — | ✓ |
| 遠端匯入、傳輸管理 | — | ✓ |
| 檢查維護、修改病歷號碼、刪除 | — | ✓ |
| 來源設定、系統狀態、影像壓縮 | — | ✓ |

一般使用者使用全院共用密碼，管理員另有帳號與密碼。後端驗證管理操作權限；共用帳號無法精確追溯個別操作人員。

管理員修改病歷號碼會同步 DICOM Patient ID 與 SQLite 索引。刪除檢查後，影像保留在私有 quarantine/study-maintenance/，可讓設備重新傳送相同 UID。修改／刪除會撤銷既有分享。刪除封存尚無自動清除期限或網頁還原功能。

## 7. QR Code 影像分享

管理員先設定 HTTPS 分享入口、院所名稱及預設期限（預設四個月）。一般使用者在影像查詢點選 QR Code，即依預設期限建立新連結並跳至列印頁，不需逐筆勾選同意。

分享列表可選擇有效紀錄重印、修改期限及撤銷。訪客掃描 QR Code 即可免登入閱片或下載指定檢查 DICOM ZIP。新分享限指定檢查的 1–200 張單影格 DX/CR，需 OHIF 與 PHP ZipArchive。舊版僅保存雜湊的分享可能需要重新建立才能重印。

**分享不是去識別化。** DICOM 可能包含個人資料、病歷號及影像內文字。持有有效連結者可存取，已下載副本無法撤回，院方應確認分享授權。

本版不會自動開放公網或設定 HTTPS。OHIF 1.03 為舊版，尚未完成對外安全審查；對外分享須另行配置 HTTPS、獨立訪客路由隔離、限流並完成安全驗收，不建議直接公開整個 PACS。

## 8. 更新、搬移及解除安裝

### Full 完整部署版

更新前先暫停影像傳輸與背景作業，執行 `STOP.bat`，確認服務停止並離線備份完整資料及設定。依各版本更新說明覆蓋原安裝目錄，再執行 `INSTALL.bat` 或指定的更新程序。

務必保留：

- `scripts/full-config/`：Full 版私有設定。
- `OpenVet-PACS-data/`：SQLite、storage、incoming、quarantine、work、logs 及分享金鑰等資料。
- 必要執行環境與第三方工具。

重複安裝應沿用既有初始化資料。不得重新初始化既有資料庫或用新版本的空白資料取代舊資料。

`UNINSTALL.bat` 僅解除本套服務註冊，可選擇移除本套防火牆規則，不刪除資料、設定或分享金鑰。既有 ACL 不會自動撤銷。搬移目錄前應先解除服務，再核對資料及設定路徑並重新註冊。

### Core 自訂環境部署

已有 Apache/PHP、EasyWebRS 或其他自訂網站環境的使用者，可參考 [v0.1.0 Core 發行頁](https://github.com/ddmmbb-2/OpenVetPACS/releases/tag/v0.1.0) 及 [Windows Service 技術文件](OpenVet-PACS-v0.1.1-alpha.4/docs/Windows-Service.md)。

Core 沿用既有網站伺服器，僅公開 `public/`，網頁初始化後以管理員身分執行 `service/install-services.cmd` 安裝 Worker 與 Receiver。須自行確認 Web/CLI PHP、PDO_SQLite、Session、proc_open、ZipArchive、PATH_INFO 與 Windows 權限設定。

Core 使用 `config.local.php`，目前 Full 版不提供自動移轉既有 Core 安裝的功能。請勿直接以 Full 新安裝覆蓋正在使用的 Core 資料；移轉前須先完整備份及在獨立環境驗證。

正式備份還原、完整索引對帳與歷史影像批次壓縮仍在開發規劃中。請自行建立離線一致性備份並測試還原，不要只複製仍在寫入的 SQLite 主檔。

## 9. 目錄結構與第三方工具

```text
OpenVetPACS/
├─ apache/
├─ php/
├─ dcmtk/bin/
├─ gdcm/bin/
├─ app/
├─ core/
├─ docs/
├─ public/                       唯一 HTTP 公開目錄
│  ├─ index.php
│  └─ ohif/ohif1.03_min.js
├─ service/
│  └─ WinSW-x64.exe
├─ scripts/
│  ├─ full-config/              Full 版私有設定
│  └─ service-runtime/
├─ config.example.php
├─ INSTALL.bat
├─ START.bat
├─ STOP.bat
├─ RESTART.bat
├─ STATUS.bat
├─ UNINSTALL.bat
└─ OpenVet-PACS-data/            初始化產生，禁止公開
   ├─ pacs.sqlite
   ├─ storage/
   ├─ incoming/
   ├─ quarantine/
   ├─ logs/
   ├─ work/
   └─ share-print.key
```

**安全提醒：DocumentRoot 必須指向 public/，不可將整個專案、私有設定、資料庫、影像儲存目錄或金鑰直接公開。**

完整 Release 已附必要工具。以下連結供開發、原始碼部署或維護使用：

| 工具 | 用途 |
| --- | --- |
| [Apache Lounge](https://www.apachelounge.com/download/) | Windows Apache |
| [PHP for Windows](https://windows.php.net/download/) | PHP x64 Thread Safe |
| [DCMTK](https://dcmtk.org/en/dcmtk/dcmtk-tools/) | DICOM 通訊、解析及維護 |
| [GDCM](https://github.com/malaterre/GDCM/releases) | JPEG 2000 無損壓縮 |
| [WinSW 2.12.0](https://github.com/winsw/winsw/releases/tag/v2.12.0) | Windows Service |
| [OHIF 1.03（Conquest 單檔）](https://github.com/marcelvanherk/Conquest-DICOM-Server/blob/master/webserver/htdocs/app/ohif/ohif1.03_min.js) | 網頁閱片 |

如從原始碼部署，須保留第三方工具的 DLL、字典與其他相依資源，勿只複製個別 EXE。選擇具適當安全修補且經驗證的版本。

## 10. 詳細文件與版本紀錄

- [v0.1.1-alpha.4 原始碼](OpenVet-PACS-v0.1.1-alpha.4/)
- [Windows Full 第四階段部署及驗收](OpenVet-PACS-v0.1.1-alpha.4/docs/Windows-Full-Phase4.md)
- [Windows Full 第三階段初始化與背景服務](OpenVet-PACS-v0.1.1-alpha.4/docs/Windows-Full-Phase3.md)
- [Windows Service 技術文件](OpenVet-PACS-v0.1.1-alpha.4/docs/Windows-Service.md)
- [PHP CLI 環境相容性](OpenVet-PACS-v0.1.1-alpha.4/docs/alpha.7.9-php-runtime.md)
- [權限與 QR Code 分享](OpenVet-PACS-v0.1.1-alpha.4/docs/alpha.7.8-web-sharing.md)
- [檢查維護](OpenVet-PACS-v0.1.1-alpha.4/docs/alpha.7.7-study-maintenance.md)
- [JPEG 2000 壓縮](OpenVet-PACS-v0.1.1-alpha.4/docs/alpha.7.5-jpeg2000.md)
- [OHIF 整合](OpenVet-PACS-v0.1.1-alpha.4/docs/OHIF.md)
- [CHANGELOG](OpenVet-PACS-v0.1.1-alpha.4/CHANGELOG.md)
- [v0.1.0-alpha.7.11 原始碼](OpenVet-PACS-v0.1.0-alpha.7.11/)

部分技術文件保留歷史版本的安裝方式，一般新安裝請以本頁及最新完整 Release 為準。

## 授權及第三方專案

本專案自行開發且有權授權的程式碼與文件採用 **[MIT License](LICENSE)**，允許免費使用、修改、商業使用及重新散布，但須保留原有著作權及授權聲明。

Apache、PHP、SQLite、DCMTK、GDCM、WinSW、OHIF、QR Code 等第三方元件仍依各自授權條款使用與散布，不因本專案而變更授權。詳見 [第三方授權聲明](THIRD-PARTY-NOTICES.md)；發行包須保留各上游要求的完整授權及其他必要聲明。

本版本仍為 Alpha 開發測試版，未宣稱取得醫療器材認證或正式臨床診斷用途資格。請參閱 [醫療用途及部署免責聲明](DISCLAIMER.md)。

歡迎醫院、醫療人員及開發者參與測試與回報問題：[GitHub Issues](https://github.com/ddmmbb-2/OpenVetPACS/issues)。請勿在公開 Issue 上傳含個人或病患資料的 DICOM、資料庫、金鑰或未去除敏感資訊的日誌。
