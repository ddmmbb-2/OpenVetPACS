# OpenVet PACS

**專為動物醫院設計的本地端 DICOM 影像儲存、查詢、閱片及分享系統。**

基於 PHP、SQLite、DCMTK、GDCM 與 OHIF，提供中小型動物醫院可自行部署的 PACS 方案。沿用既有 Apache/PHP 網站環境，不需另行架設 MySQL、Node.js 或 Docker。

目前版本：**v0.1.0-alpha.7.8**（WEB），背景程序 alpha.7.7。以 Windows x64 與一般 X-RAY（DX/CR）2D 閱片為主要開發目標。

> 目前為 Alpha 開發測試版，尚未完成正式臨床、安全及災難復原驗收。請先在測試環境使用，保留既有 PACS 及獨立備份，不應作為唯一的臨床影像儲存系統。

## 主要功能

- DICOM C-STORE 自動收件、索引及去重。
- 遠端 PACS C-ECHO、C-FIND、C-GET 查詢及批次匯入。
- 依病歷號碼、動物名稱、檢查日期查詢影像。
- OHIF 網頁閱片、單張 DICOM 及整筆檢查 ZIP 下載。
- JPEG 2000 Lossless 無損壓縮、完整資料集往返驗證及容量統計。
- QR Code 一鍵分享、有效期限、撤銷、指定紀錄重新列印；飼主免登入閱片及下載指定檢查。
- 管理員修改病歷號碼、同步 DICOM 與索引；安全刪除檢查後允許設備重新傳送。
- Windows Service 獨立背景接收及工作程序，關閉瀏覽器仍可執行。
- SQLite 索引與 SHA-256 分層儲存、UID 衝突隔離。

CT/MRI 可嘗試收存、索引、下載（視工具及傳輸協商相容性），但不提供 CT/MRI 專用閱片、MPR 或 3D 功能。

## 1. 系統需求

| 項目 | 說明 |
| --- | --- |
| 作業系統 | Windows x64，目前以 Windows 10 實機開發測試 |
| Web Server | 既有 Apache，支援 PHP、PATH_INFO |
| PHP | 建議 PHP 8.4 / 8.5，需 WEB PHP 及 CLI（php.exe） |
| PHP 功能 | PDO_SQLite、Session、proc_open；ZIP 下載及新版 QR 分享需 ZipArchive（zip extension） |
| 資料庫 | SQLite，安裝精靈自動建立，不需另裝資料庫伺服器 |
| 瀏覽器 | 建議 Chrome 或 Edge |
| 磁碟 | 本機磁碟，預留影像、收件、轉碼、下載暫存及備份空間 |

Apache/PHP 須自行準備，本專案不會安裝或修改既有網站伺服器。WEB 與 CLI 可能使用不同 php.ini，請分別確認所需功能已啟用。

## 2. 另外下載的工具

請使用 Windows x64 **已編譯的執行版本（Binary）**，不要下載 Source Code 原始碼。

| 工具 | 下載位置 | 放置位置 | 用途 |
| --- | --- | --- | --- |
| DCMTK | [OFFIS 官方下載](https://dcmtk.org/en/dcmtk/dcmtk-tools/) | `dcmtk/bin/` | 必要，DICOM 通訊及解析 |
| WinSW 2.12.0 | [WinSW-x64.exe](https://github.com/winsw/winsw/releases/download/v2.12.0/WinSW-x64.exe) | `service/WinSW-x64.exe` | 必要，Windows 服務 |
| GDCM | [3.2.7 Windows x64 ZIP](https://github.com/malaterre/GDCM/releases/download/v3.2.7/GDCM-3.2.7-Windows-x86_64.zip) | `gdcm/bin/` | 選配，JPEG 2000 無損壓縮 |

OHIF 1.03 單檔預計隨專案附上，一般安裝者不需另行下載或編譯；若下載的版本尚未包含該檔，請參考 2.4 節補齊。

以下路徑皆相對於 PACS 專案根目錄（內含 app、core、public、service），而非 GitHub 儲存庫外層。

### 2.1 DCMTK

前往 [官方下載頁](https://dcmtk.org/en/dcmtk/dcmtk-tools/)，選擇具安全修補的 Windows 64-bit binary package。解壓縮後將 bin 目錄完整放入 dcmtk/，並保留全部 DLL、字典及其他相依資源的原始目錄結構。

至少確認以下工具存在：

| 執行檔 | 用途 |
| --- | --- |
| echoscu.exe | DICOM 連線測試 |
| findscu.exe | 遠端 C-FIND 查詢 |
| getscu.exe | 遠端 C-GET 下載 |
| storescp.exe | DICOM C-STORE 接收 |
| dcmdump.exe、dcm2json.exe | DICOM Metadata 解析 |
| dcmodify.exe | 修改病歷號碼 |
| dcmconv.exe | 無損壓縮往返驗證 |
| dcmj2pnm.exe | 舊版 QR PNG 預覽（需 PNG 支援） |

若發行包需要 Visual C++ Runtime，請依其官方說明安裝。不要只複製個別 EXE 而遺漏 DLL。

### 2.2 WinSW

由 [WinSW 2.12.0 官方發行頁](https://github.com/winsw/winsw/releases/tag/v2.12.0) 下載 [WinSW-x64.exe](https://github.com/winsw/winsw/releases/download/v2.12.0/WinSW-x64.exe)，保留原檔名，放入：

`service/WinSW-x64.exe`

無須自行編寫 XML 或手動建立服務，專案已附服務安裝腳本。

### 2.3 GDCM（選配）

若需自動 JPEG 2000 無損壓縮，請下載 [GDCM 3.2.7 Windows x64 ZIP](https://github.com/malaterre/GDCM/releases/download/v3.2.7/GDCM-3.2.7-Windows-x86_64.zip)，或其他經驗證相容且具安全修補的版本。

解壓縮後，將 bin 目錄內容完整放入 `gdcm/bin/`，至少包含 gdcmconv.exe 及相關 DLL。確認 DCMTK 的 dcmconv.exe 也已備妥。

可在 PACS 根目錄開啟 CMD 測試：

```cmd
gdcm\bin\gdcmconv.exe --version
gdcm\bin\gdcmconv.exe --help
dcmtk\bin\dcmconv.exe --version
```

不啟用壓縮時可不安裝 GDCM；若已有本系統壓縮的影像，建議保留 GDCM 供相容閱片使用。

### 2.4 OHIF 1.03（預計隨附）

本版使用既有 Conquest OHIF 1.03 單檔，不需要 npm、pnpm 或自行編譯。

預定放置位置：`public/ohif/ohif1.03_min.js`

若檔案已隨專案提供，直接使用即可。若缺檔，可從 [Conquest 原始檔案頁](https://github.com/marcelvanherk/Conquest-DICOM-Server/blob/master/webserver/htdocs/app/ohif/ohif1.03_min.js) 或 [原始 JS](https://raw.githubusercontent.com/marcelvanherk/Conquest-DICOM-Server/master/webserver/htdocs/app/ohif/ohif1.03_min.js) 補齊。請確認下載的是真正 JS，不是 GitHub HTML 頁面。

散布前應確認該單檔版本、來源、授權及第三方授權聲明。OHIF 1.03 並非現行維護版本，僅建議在受控環境測試。

### 2.5 目錄結構

```text
OpenVet-PACS-v0.1.0-alpha.7.8/
├─ app/
├─ core/
├─ docs/
├─ dcmtk/                      自行準備
│  └─ bin/
│     ├─ storescp.exe
│     ├─ echoscu.exe
│     ├─ findscu.exe
│     ├─ getscu.exe
│     ├─ dcmdump.exe
│     ├─ dcm2json.exe
│     ├─ dcmodify.exe
│     ├─ dcmconv.exe
│     └─ 其他 EXE、DLL、相依資源
├─ gdcm/                       選配，自行準備
│  └─ bin/
│     ├─ gdcmconv.exe
│     └─ 相關 DLL
├─ public/                     唯一 HTTP 公開目錄
│  ├─ index.php
│  └─ ohif/
│     ├─ viewer.php
│     └─ ohif1.03_min.js       預計隨附
├─ service/
│  ├─ WinSW-x64.exe            自行準備
│  ├─ install-services.cmd
│  ├─ install-services.ps1
│  ├─ uninstall-services.cmd
│  └─ uninstall-services.ps1
├─ config.example.php
├─ config.local.php            安裝時產生
└─ OpenVet-PACS-data/          安裝時產生，禁止公開
   ├─ pacs.sqlite
   ├─ storage/
   ├─ incoming/
   ├─ quarantine/
   ├─ logs/
   ├─ work/
   └─ share-print.key          首次建立新版分享時產生
```

## 3. 首次 WEB 安裝

1. GitHub 選 Code → Download ZIP，解壓縮後將 [OpenVet-PACS-v0.1.0-alpha.7.8](OpenVet-PACS-v0.1.0-alpha.7.8/) 放到預定的永久安裝位置。
2. 按第 2 節放入第三方工具，確認 OHIF 單檔存在。
3. 使用既有 Apache 網站管理器，將 DocumentRoot 或 Alias 指向 PACS 的 **public/**，確認支援 PATH_INFO。建議專案根目錄位於其他網站根目錄以外。
4. 在伺服器本機開啟網站（例如 http://127.0.0.1:8080/ ，實際 port 依 Apache 設定），由安裝精靈檢查環境及路徑。初始化期間限制他人存取。
5. 設定 AE Title、DICOM Port、管理員帳密及一般使用者共用密碼（兩組不同，各 12–72 bytes）。
6. 完成後自動建立 config.local.php、SQLite 及資料目錄，以管理員登入。

**不可將整個 PACS 專案直接公開於 HTTP。** app、core、service、dcmtk、gdcm、資料目錄、設定與金鑰均須禁止直接存取。GitHub 下載內容可能缺少原部署的隱藏防護檔，不能只依賴 .htaccess；請由 Apache 實際限制公開範圍。遠端初始化須依既有技術文件使用私有 install-key.txt 與 HTTPS。

## 4. 安裝 Windows 背景服務（重要）

完成 WEB 初始化後，還需於伺服器本機安裝兩個 Windows Service，才能讓接收及工作程序常駐。首次註冊需 Windows 系統管理員權限，日常啟停可由 PACS 網頁操作。

### 4.1 首次註冊

1. 確認 WinSW-x64.exe 已放在 service/。若使用過舊版，先暫停影像傳送及遠端工作，停止舊 Worker 和 Receiver，確認無舊程序占用 DICOM Port。
2. 開啟 service 資料夾，對 **install-services.cmd 按右鍵 → 以系統管理員身分執行**。不必另外開啟 PowerShell。
3. 出現 PHP CLI full path 提示時，輸入實際 php.exe 完整路徑，例如：

   ```text
   C:\php\php.exe
   ```

   若 PHP 已在 PATH 且顯示正確預設路徑，可直接按 Enter。不要填 php-cgi.exe 或 php.ini。

4. 出現 WEB Windows account 提示時，輸入 Apache/PHP 的實際 **Windows 程序帳號**，不是 PACS 網頁登入帳號。腳本會列出可偵測的服務帳號；若由桌面網站管理器啟動 Apache，可從工作管理員「詳細資料」查看 httpd.exe 或 PHP 程序的使用者名稱。

   | 實際帳號 | 輸入範例 |
   | --- | --- |
   | LocalSystem | 留空按 Enter，無須額外委派 |
   | Local Service | NT AUTHORITY\LOCAL SERVICE |
   | Network Service | NT AUTHORITY\NETWORK SERVICE |
   | 本機使用者 | COMPUTER\username（改成實際電腦名稱與帳號） |

   不要授權 Everyone 或 Users。腳本只委派必要的查詢、啟停服務權限。

5. 腳本自動建立 worker.exe/xml、receiver.exe/xml，註冊並啟動兩個 Windows Service，設定開機自動啟動及異常重啟。預設服務身分為 LocalService，並設定必要的 NTFS 權限。
6. 回到 PACS 管理員 → **系統狀態**，確認服務、Watchdog、各子程序及心跳正常。

### 4.2 背景服務分工

| 服務 | 工作內容 |
| --- | --- |
| Receiver | 監督 DCMTK storescp，接收 X-RAY 傳入影像 |
| Worker | 自動入庫與索引、遠端匯入、JPEG 2000 壓縮、檢查維護等背景工作 |

也可執行 Windows 的 `services.msc`，確認以 OpenVet PACS worker、OpenVet PACS receiver 開頭的服務。關閉瀏覽器不需停止背景服務；重新開機、無人登入、異常復原等情境仍需實機驗收。

### 4.3 日常啟停與解除安裝

管理員可在「系統狀態」啟動、停止、重新啟動服務。請先確認無正在傳送的影像及重要背景工作。

若出現 Windows 錯誤 5（Access denied），檢查實際 Apache/PHP 帳號及服務 ACL，不要將 Apache 改成管理員執行。

若需解除安裝服務、搬移 PACS 或更換 PHP 路徑，先暫停工作，再對 `service/uninstall-services.cmd` 按右鍵 → 以系統管理員身分執行。解除註冊不會刪除影像；搬移後須重新註冊。一般程式更新不必重新安裝服務。

詳細文件：[Windows Service 安裝與驗收](OpenVet-PACS-v0.1.0-alpha.7.8/docs/Windows-Service.md)。

## 5. 設定 X-RAY 與遠端 PACS

### X-RAY 設備

在管理員「系統狀態」確認 Receiver 已啟動，將 PACS 設定填入 X-RAY 設備的 DICOM 傳送目的地：

| 欄位 | 預設／範例 |
| --- | --- |
| Destination AE Title | OPENVET |
| IP Address | PACS 主機的區網 IP，例如 192.168.1.100 |
| DICOM Port | 11112 |

以上為預設值及範例，請以實際設定為準。DICOM Port 與網站 HTTP/HTTPS Port 不同。

預設不限制來源 AE/IP，請由 Windows 防火牆限制為可信任院內設備可連線，不要將 DICOM Port 暴露於公網。本專案不會自動修改防火牆或路由器設定。

先測 C-ECHO，再實際傳送一筆檢查；於影像查詢依拍攝日期或選擇全部日期確認入庫。

### 遠端 PACS

管理員進入「來源設定」，新增來源名稱、IP、PORT、遠端 AE Title、本機 Calling AE Title，執行 C-ECHO 測試。接著進入「遠端匯入」，搜尋、勾選檢查並下載匯入。透過 C-GET 背景取得影像，不會修改或刪除來源 PACS 資料。來源伺服器必須支援所需協商及 C-GET；C-ECHO 成功不代表 C-GET 一定成功。

## 6. JPEG 2000 無損壓縮（選配）

放妥 GDCM 後，管理員進入「影像壓縮」，確認工具及背景心跳正常，將新接收影像儲存方式改為 JPEG 2000 Lossless Only。

- 預設停用，啟用後只自動處理符合條件的新影像。
- 支援未壓縮、單影格、單色 DX/CR（8/16-bit），單檔最大 256 MiB。
- 採 DICOM Transfer Syntax UID 1.2.840.10008.1.2.4.90，不做有損壓縮。
- 先正常入庫，再由獨立背景程序壓縮；解壓往返完整性驗證通過且容量變小才替換正式檔案。
- 失敗或不符合條件時保留原始格式，可由管理頁重試失敗影像。
- OHIF 若無法直接解碼，可切換伺服器按需無損解壓模式（適用本系統已驗證的壓縮影像）。
- 歷史影像批次壓縮尚未提供。

實際開發測試中，兩張 11.12 MiB X-RAY 影像分別壓縮至 7.17、7.41 MiB，合計節省約 34.4%；不同設備及影像內容的壓縮率會有所不同。

## 7. 院內操作與權限

| 功能 | 一般使用者 | 管理員 |
| --- | --- | --- |
| 影像查詢、閱片、下載 | ✓ | ✓ |
| QR Code 建立、重印、修改期限、撤銷 | ✓ | ✓ |
| QR Code 分享設定 | — | ✓ |
| 遠端匯入、傳輸管理 | — | ✓ |
| 檢查維護、修改病歷號碼、刪除 | — | ✓ |
| 來源設定、系統狀態、影像壓縮 | — | ✓ |

一般使用者只需使用全院共用密碼登入，管理員另有帳號密碼。後端亦會驗證管理操作權限。共用帳號無法精確追溯到個別操作人員。

管理員修改病歷號碼會同步 DICOM Patient ID 與 SQLite 索引；刪除則將該 Study 從正式索引移除，影像保留於私有 quarantine/study-maintenance/，可讓設備重新傳送相同 UID。修改／刪除會撤銷該檢查既有分享。刪除封存目前無自動清除期限或網頁還原功能。

## 8. QR Code 分享

管理員先在分享設定填寫可從目標使用者網路存取的 HTTPS PACS 分享入口、院所名稱及預設期限（預設四個月）。

一般使用者從影像查詢點選 QR Code 分享，即依預設期限建立新連結並跳至列印頁，不需逐筆勾選同意。分享列表可搜尋、選擇任意有效紀錄重印、修改期限或撤銷。

新分享限指定檢查的 1–200 張單影格 DX/CR，需 OHIF 及 PHP ZipArchive。舊版僅保留雜湊的分享可能無法重印，需重新建立；舊連結原有期限與授權不變。

**分享不是去識別化。** DICOM 內可能包含飼主資料、病歷號及影像內文字；持有有效連結者可閱覽或下載，已下載副本無法撤回。院方需確認分享授權。舊 OHIF 尚未完成對外安全審查，不建議直接暴露整個 PACS 至公網；對外部署須先完成 HTTPS、獨立訪客路由隔離、限流及安全驗收。

## 9. 更新、備份及注意事項

更新前先備份一致的 SQLite、資料及設定。完整程式更新時暫停傳送、停止 Receiver 與 Worker，確認無 WEB 寫入，再覆蓋同名程式檔並啟動服務。

務必保留：

- config.local.php
- OpenVet-PACS-data/ 或自訂資料目錄（SQLite、storage、incoming、quarantine、work、logs）
- 資料目錄中的 share-print.key（與資料庫一起保護及備份）
- dcmtk/、gdcm/
- service/ 內已安裝的 WinSW、worker/receiver EXE 與 XML
- public/ohif/ohif1.03_min.js

不要重新初始化資料庫。僅 WEB 更新包（例如 alpha.7.8）不需重啟背景服務；核心／背景程序更新則需重啟。既有服務正常時無須重新註冊。

目前正式備份還原、完整索引對帳及歷史影像批次壓縮仍在開發規劃中。請自行建立離線一致性備份並測試還原，不要只複製仍在寫入的 SQLite 主檔。

## 10. 詳細文件

- [專案程式及版本說明](OpenVet-PACS-v0.1.0-alpha.7.8/)
- [Windows Service](OpenVet-PACS-v0.1.0-alpha.7.8/docs/Windows-Service.md)
- [OHIF 整合](OpenVet-PACS-v0.1.0-alpha.7.8/docs/OHIF.md)
- [JPEG 2000 壓縮](OpenVet-PACS-v0.1.0-alpha.7.8/docs/alpha.7.5-jpeg2000.md)
- [單影格相容修正](OpenVet-PACS-v0.1.0-alpha.7.8/docs/alpha.7.6-jpeg2000.md)
- [檢查維護](OpenVet-PACS-v0.1.0-alpha.7.8/docs/alpha.7.7-study-maintenance.md)
- [權限與 QR Code 分享](OpenVet-PACS-v0.1.0-alpha.7.8/docs/alpha.7.8-web-sharing.md)
- [CHANGELOG](OpenVet-PACS-v0.1.0-alpha.7.8/CHANGELOG.md)

## 授權及第三方專案

本專案以開源分享為目標，正式專案授權以儲存庫後續公布的 LICENSE 為準。DCMTK、GDCM、WinSW、OHIF 及 QR Code 等第三方元件依各自授權條款使用與散布，不因本專案而變更其授權。

歡迎獸醫院、獸醫師及開發者參與測試與回報問題；請勿在公開 Issue 上傳包含飼主或病患資料的 DICOM、資料庫、金鑰或日誌。
