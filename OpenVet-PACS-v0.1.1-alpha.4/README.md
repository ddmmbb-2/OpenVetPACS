> **Windows Full alpha.4 測試版**：區網 IPv4、Port 衝突引導、選配防火牆與三服務管理。由 alpha.3 原目錄更新，請見 [第四階段安裝及驗收](docs/Windows-Full-Phase4.md)。尚待 Windows 實機驗收。

## v0.1.1-alpha.3 Windows Full 部署測試

更新既有 alpha.2.2 目錄後，以管理員身分執行 `INSTALL.bat`，在 localhost 完成網頁初始化，再由 BAT 安裝 Worker/Receiver。需要自行放入完整 Apache/PHP/DCMTK/GDCM/WinSW/OHIF 執行環境。HTTP 暫限本機，不開防火牆。詳見 [第三階段驗收](docs/Windows-Full-Phase3.md)。Core 的既有安裝流程不變；目前不自動移轉 Core。

# v0.1.1-alpha.2 — Apache Windows Service 測試

第一階段已由使用者實機驗收。第二階段新增 INSTALL / START / STOP / RESTART / STATUS / UNINSTALL BAT，Apache 原生服務、LocalService 及實際 PHP 驗收。沿用 alpha.1 已測試的 Apache/PHP，請閱讀 [Windows Full 第二階段測試](docs/Windows-Full-Phase2.md)。本階段僅 localhost，尚未接入 PACS 初始化、Worker、Receiver 或防火牆，Windows 實機驗收待完成。

# v0.1.1-alpha.1 — Windows 獨立執行環境測試

新增第一階段 Apache 2.4 + PHP 8.5 x64 TS 獨立測試腳本 `TEST-RUNTIME.bat`。本次仍為原始碼測試包，不含 Apache/PHP Windows binaries；未註冊服務、未開防火牆、不變更 PACS 核心。請先閱讀 [Windows Full 第一階段測試](docs/Windows-Full-Phase1.md)。以下為 alpha.7.11 Core 原有說明。

# alpha.7.11 Windows Service 上層目錄權限修正

針對使用者 Desktop 內的 PHP/PACS，補充 LocalService 上層目錄讀取／通過權限（需確認 Y，僅該目錄、不繼承、不修改磁碟根目錄）。修正日誌 UTF-8 讀取及英文路徑錯誤診斷。需先解除兩個舊服務再覆蓋並重新安裝。詳見 [alpha.7.11 驗收](docs/alpha.7.11-service-acl.md)。

# alpha.7.10 Windows Service 工作目錄修正

修正實機錯誤 `proc_open(): Argument #4 ($cwd) must be of type ?string, false given`。停止兩個服務後覆蓋程式；若 alpha.7.9 服務已解除安裝，直接使用新版安裝器重新註冊。若仍保留正常的 alpha.7.9 XML，完整停止並啟動即可載入新版程式，無須重新註冊。詳見 [alpha.7.10 修正與驗收](docs/alpha.7.10-service-cwd.md)。

# alpha.7.9 Windows Service PHP 環境相容修正

以 `php.exe` 所在目錄自動辨識 `php-cli.ini` / `php.ini` 與 `ext/`，明確傳入 `-c`、`-d extension_dir`，並將參數延續到所有 PHP 子程序。EasyWebRS 與額外 INI 掃描設定只作用於安裝器程序與個別 WinSW 服務。由 alpha.7.8 升級必須停止、移除及重新註冊兩個 Windows Service；不修改 php.ini、不建立全域環境變數、不重建 SQLite。詳見 [安裝及驗收](docs/alpha.7.9-php-runtime.md)。

# alpha.7.8 院內權限與 QR Code 分享

一般使用者只顯示影像查詢、QR Code 分享；所有檢查維護與系統操作限管理員。直接分享與指定紀錄重印。背景版本維持 alpha.7.7。詳見 [升級及驗收](docs/alpha.7.8-web-sharing.md)。

# alpha.7.7 檢查維護：修改病歷號與管理員刪除

更新需停止兩個服務、備份、覆蓋後重啟；無須重建 SQLite。詳見 [更新與驗收](docs/alpha.7.7-study-maintenance.md)。

# alpha.7.6 JPEG 2000 單影格相容修正

由 alpha.7.5 升級：備份資料與設定，暫停傳輸並停止服務，覆蓋更新後啟動服務。在「影像壓縮」按「重試失敗影像」。無須重建資料庫或重傳影像。保留 GDCM/DCMTK/OHIF 與既有服務設定。詳見 [修正與驗收](docs/alpha.7.6-jpeg2000.md)。

# alpha.7.5 JPEG 2000 Lossless 自動壓縮

本版新增管理員「影像壓縮」頁、獨立壓縮子程序、完整資料集往返驗證與容量統計。預設關閉；放入 gdcm/bin/gdcmconv.exe（含 DLL）及 dcmtk/bin/dcmconv.exe，備份資料後停止兩個服務再覆蓋更新，不必重裝 WinSW。詳見 [升級與驗收](docs/alpha.7.5-jpeg2000.md)。

# alpha.7.4 分享網址與取片代號

訪客 URL、QIDO/Metadata 與 WADO 使用分享專屬 HMAC 代號，禁止直接以真實 UID 或數字分享 ID 存取。原始 DICOM 保留，舊 QR 重新掃描即可。詳見 docs/alpha.7.4-sharing.md。

# alpha.7.3 QR Code 線上閱片與 DICOM ZIP

掃描新 QR Code 可免登入開啟內建 OHIF 1.03，並下載指定檢查原始 DICOM ZIP。舊 QR 維持預覽授權。期限、撤銷與原背景服務不變。先登入 Web 完成資料表升級。詳見 docs/alpha.7.3-sharing.md。

# alpha.7.2 QR Code 分享

新增指定 DX/CR 檢查的免登入 PNG 預覽、列印單、期限與撤銷。管理員需設定 HTTPS 公開入口並確認 DCMTK dcmj2pnm（PNG 支援）。背景服務不變，詳見 docs/alpha.7.2-sharing.md。

# alpha.7.1 修正

本機收件掃描與遠端查詢／下載使用獨立 PHP CLI 程序。沿用 alpha.7 已註冊的兩個 Windows Service，不必重新安裝 WinSW。詳見 docs/alpha.7.1-upgrade.md。

# OpenVet PACS v0.1.0-alpha.7

Windows x64 優先的 PHP 開發測試版。沿用既有 Apache/PHP，不包含或安裝 Apache、PHP、DCMTK、Rust。使用 OHIF 1.03 單檔，需自行放入 public/ohif/ohif1.03_min.js。僅限院內開發測試，不適合正式臨床用途或對外公開。

## alpha.7 最新變更

**先閱讀 [Windows Service 安裝及驗收](docs/Windows-Service.md)。** 本版不再使用 WEB/WSH 啟動背景程序，須先於主機註冊兩個 WinSW 服務。現有資料及 OHIF 保留。備份還原、索引對帳等新功能延後。下方 alpha.6.2 及更早內容屬歷史紀錄，若與新安裝方式衝突，以 Windows Service 文件為準。

## alpha.6.2 歷史變更

改用既有 OHIF 1.03 單檔及 WADO-URI 原始 DICOM 串流，免編譯、路徑自動適應、共用 PACS 登入。CT/MRI 不提供內建閱片，仍可接收與下載。詳見 [docs/OHIF.md](docs/OHIF.md)。實際 JS 未包含在發行包，閱片尚待驗證。

## 網頁部署（不需 PowerShell 或命令列）

1. 解壓縮整個專案。以既有網站管理器將網站指向 `public/`，或限制所有非公開目錄與檔案。建議專案放在所有網站根目錄之外，以 Alias 或獨立站台只公開 `public/`。如需置於既有網站的子目錄，須由管理器設定拒絕直接存取專案根目錄、app、core、dcmtk、OpenVet-PACS-data、設定檔及其他非公開檔案；附帶的 Apache .htaccess 僅為額外防護，不可當成唯一安全措施。請先確認防護，再進行初始化。
2. 將 DCMTK 放在 `dcmtk/bin/`（保留原發行包 DLL、字典、其他依賴），可以先不放，稍後補齊。使用有安全修補的發行版。既有 PHP 必須啟用 PDO_SQLite、Session；背景程序需要 PHP CLI（不需要 PATH）及 proc_open。此專案不會修改既有 PHP 或 Apache 設定。
3. 在伺服器本機，以 localhost 或 127.0.0.1 的網址直接開啟 public（不經反向代理），會自動顯示安裝精靈。首次安裝期間務必限制其他人存取站台。若只能遠端管理，先在網站檔案管理器於專案根目錄建立 `install-key.txt`，填入至少 24 個隨機字元的私密一次性金鑰，再使用 HTTPS 開啟安裝精靈。金鑰檔必須不可由網頁取得，不可隨公開發行包散布。HTTPS 狀態須由可信網站設定傳遞給 PHP，不直接信任用戶的 X-Forwarded-* 標頭。
4. 安裝精靈檢查環境、設定 AE/PORT、建立管理員與一般使用者密碼，並自動寫入 config.local.php 及建立 SQLite、storage、incoming、quarantine、logs、work。資料預設在專案內的 `OpenVet-PACS-data/`，不是 `public/`。兩組密碼須不同且各 12–72 bytes。現有未初始化 config.local.php 路徑會沿用，舊 `./` 路徑自動以專案根目錄解析。已初始化的資料不會被覆蓋，異常資料庫不會被自動重設。
5. WEB 初始化完成後，將 WinSW-x64.exe 放入 service/，右鍵以管理員身分執行 `service/install-services.cmd`，指定 PHP CLI 完整路徑及實際 WEB Windows 帳號。安裝器自動偵測 INI 與 ext，檢查 PDO_SQLite、proc_open，並註冊兩個服務。日常啟停由 WEB 系統狀態操作。
6. 設定來源 PACS，執行 C-ECHO → C-FIND → C-GET。alpha.6.2 新增 WADO-URI 及 OHIF 1.03 單檔整合，詳見 docs/OHIF.md；未完成閱片驗收。C-STORE 接收可由系統狀態啟停，詳見下方 alpha.5。

安裝完成後再次進入會顯示登入，安裝入口不會重設帳密；若有金鑰檔，會嘗試自動刪除，部署者亦應確認已移除。首次設定需要專案根目錄可寫入；正式部署須收緊 NTFS ACL，保護程式碼與設定，資料目錄保持必要讀寫權限。若根目錄不再可寫，修改 PHP CLI 路徑需由部署者透過管理器調整。

## 由 alpha.1 升級

先停止舊 Worker（若曾啟動），備份原專案設定及 SQLite/影像。以此版同名程式檔覆蓋原專案，不要刪除 `config.local.php`、`dcmtk/` 或 `OpenVet-PACS-data/`。本包不含 config.local.php 或實際資料庫。舊 setup.ps1、start-worker.bat、reset-admin.ps1 不再屬於一般安裝流程，可移除。若先前尚未初始化，開啟 public 即會出現安裝精靈。已初始化者直接登入。

## 實機驗收

1. 確認非公開目錄無法由網站直接存取。localhost 開啟 public，檢查安裝精靈、建立資料庫、管理員與院內密碼登入。再次開啟不得顯示可重設的安裝頁。
2. 管理員系統狀態啟動 Worker，確認鎖狀態與心跳。停止應在完成當前工作後退出。
3. 新增 Conquest IP、PORT、遠端 AE、本機 Calling AE（沿用舊伺服器允許的節點）；先 C-ECHO，再 C-FIND。若日期查詢不相容，清空日期，以已知病歷號測試。
4. 勾一筆已知檢查，C-GET 狀態 review 代表待核對，不等於完整成功。核對 indexed、duplicate、conflict、failed、expected、count_match，下載原始影像核對 UID、數量、像素。再測重複與批次匯入。一次最多 500 筆已回傳檢查，並非保證遠端未截斷。關閉網頁後應仍能執行，需 Windows 實測。
5. 資料及日誌不得公開或上傳。故障暫存保留。未核對的 DICOM 不可用作正式診斷。

## 技術限制

- C-STORE 隔離收件、人工確認入庫、管理員密碼復原等內部 CLI 診斷仍保留於 core/；不是一般網頁安裝步驟。alpha.5 另加入 WEB 接收與條件式自動索引，仍須 Windows 實機驗證。不直接在網頁提供免驗證的密碼復原入口。
- SQLite WAL、SHA-256 分層儲存、UID 去重／衝突隔離及工作日誌沿用 alpha.1；正式備份還原、完整 DIMSE 狀態、對帳復原、完整 DICOMweb/OHIF 閱片驗收、分享、API Token、Windows Service 尚未完成。
- 本建置環境無 PDO_SQLite、DCMTK 及 Windows，僅可驗證 PHP 語法、純 PHP 測試、首次安裝畫面及存取限制；不可視為已完成 Windows 安裝或 DICOM 測試。

## alpha.3 升級
在網頁系統狀態停止 Worker 並確認停止，覆蓋程式，保留 config.local.php、dcmtk/ 及 OpenVet-PACS-data/。再由網頁啟動 Worker，於傳輸管理重試失敗的 FIND。備援解析標示警告，原始文字無法解碼的欄位留空；不推測字元集。

## alpha.4 遠端匯入介面
在遠端匯入選來源及條件 → 搜尋（自動顯示結果）→ 勾選／全選 → 下載匯入。留在原頁即可查看每筆工作狀態；進階紀錄仍在傳輸管理。一次最多 500 筆，超過時請分批選取。背景工作仍獨立執行，關閉瀏覽器不會取消；目前頁面的進度追蹤以登入工作階段記錄（最近 10 個查詢），重新登入後仍可在傳輸管理查看持久化工作。匯入待核對不等同完整驗證成功。沿用既有 Worker、DCMTK 和 SQLite schema，更新不需重新初始化。


## alpha.5 / alpha.5.4 更新（既有 alpha.4 / alpha.5 不需重裝）

1. 原站台登入管理員，系統狀態先停止 DICOM 接收（確認儀器停止傳送），再停止 Worker，確認兩者皆已停止；如有舊隔離接收程序也須停止。備份原設定、SQLite（停止寫入後包含 WAL/SHM 或一致性備份）及影像。
2. ZIP 解壓縮後將內層程式檔覆蓋原專案，保留 `config.local.php`、`dcmtk/`、`OpenVet-PACS-data/`。不可將新資料夾當作新站台或刪除原資料庫。
3. 登入管理員時自動新增 receipts、receipt_retry_state、receipt_observations 資料表與索引（不重設舊資料）。確認頁首 alpha.5.5，系統狀態啟動 Worker。
4. 回歸測試遠端匯入：C-ECHO、C-FIND、勾選一筆下載、重複、多筆。保留原同頁流程；C-GET 仍標示待核對，並拒絕有覆寫警告的工作自動入庫。
5. 系統狀態 → DICOM 接收服務 → 接收參數。AE/PORT 預設沿用安裝設定；主機區網 IPv4 僅供儀器設定參考，可留空。預設不限制來源 AE/IP，不要求白名單或防火牆確認，直接啟動即可。舊 receiver_config 的 sources/confirmed 欄位忽略，儲存設定後只保留 AE/PORT/IP。不修改既有 Windows 防火牆；如需允許院內設備連線，依現有網路政策允許 TCP 接收 PORT，來源限制為選配。請勿對公網開放。
6. 點啟動接收，使用 X-RAY 或 Conquest 的新測試目的地（不要替換正式目的地）填 AE/IP/PORT。先 C-ECHO，再送一張影像。回到系統狀態重新整理，確認收件證據、索引結果；主頁以實際檢查日期或全部搜尋。接收與 Worker 各自啟停；停止/重啟可能中斷傳送，先在儀器端確認停止傳送。
7. 本地查詢支援日期、病歷號/名稱、影像類型及序列數。詳細資料可下載單張 DICOM 或整筆已索引影像 ZIP。ZIP 須 WEB PHP 啟用 zip extension，使用不壓縮封裝、私人暫存、單一同時匯出、最多 2 GiB / 10000 張及磁碟容量檢查；缺檔或 SHA-256 不符拒絕匯出。整筆已索引不代表來源完整檢查。

### 收件完成判斷與限制（alpha.5）

- storescp 單程序 normal mode、唯一檔名、原傳輸格式預設、不主動做有損壓縮。選用 normal mode 是因為標準 storescp 會在日誌記錄檔名，並進行請求與資料集 UID 檢查；不是 bit-preserving mode，File Meta 或 dataset 編碼可能重新序列化。保留收到後的 DICOM 檔案原樣，不聲稱與傳送端磁碟檔案逐位元相同。預設協商以未壓縮為主，壓縮格式後續實測。參考 https://support.dcmtk.org/docs-370/storescp.html 及 https://sources.debian.org/src/dcmtk/3.7.0%2Breally3.7.0-7/dcmnet/apps/storescp.cc 。
- 不啟用 exec-on-reception / exec-on-eostudy。Worker 自動枚舉所有 incoming/scp-* 內的 DICOM 暫存，包括先前版本遺留檔案。收件索引不再解析日誌，以 DICOM 資料集與 File Meta 驗證為準；以 Worker 首次觀測時間計算至少 10 秒未變動，跨重啟保存觀測，不依賴檔案修改時間早於現在，再複製私人快照、完整解析、檢查必要 UID、雜湊及影像 Pixel Data 是否存在。失敗自動退避重試（10/30/120/300 秒，之後每 30 分鐘）；相同 UID 不同內容保留隔離。原始暫存僅在入庫或去重成功且雜湊一致後清除。已索引且正式檔案雜湊驗證正常的完全相同檔案，以 SHA-256 快速去重，不因 storescp 產生新檔名而新增影像；同 UID 不同雜湊仍保留隔離。穩定時間、完整解析與快照並非 Windows 關檔或 DIMSE 成功回應的絕對證明；仍需斷線、慢速傳輸及實際閱片測試。
- storescp 獨立於遠端 Worker。C-GET 時可繼續接收，入庫可能要等 Worker 完成當前工作。改用 info 日誌，不因日誌到達 16 MiB 自動停止；超過 16 MiB 的日誌不再用於輔助解析，日誌輪替尚未實作，仍有磁碟容量保護。日誌可能含識別資訊，保持非公開。若背景監督程序被強制殺死，可能留下 storescp 子程序；若埠仍占用需由 Windows 管理員檢查。
- 原 getscu 本身可能在同一工作內覆寫相同 UID 暫存；已偵測覆寫警告時拒絕本工作自動入庫，但無法救回工具已覆寫的資料或保證舊版本一定會發出警告。完整 DIMSE 最終狀態與逐 UID 核對尚未實作。
- PHP 容器測試：所有 PHP lint、六組純 PHP 測試、Python SQLite 舊 schema 增量升級測試通過。容器缺少 PDO_SQLite、ZipArchive、DCMTK 與 Windows，未做真實 PHP SQLite/ZIP/收件、Conquest 或 X-RAY 實機測試。正式臨床前必須依 docs/驗收清單.txt 通過。

## alpha.5.4 自動收件及舊暫存補匯入
首頁預設按原始 Study Date 搜尋；Weasis 傳送歷史檢查請按全部。更新並啟動 Worker 後，之前的暫存會自動處理，不需重新傳送或停止接收。系統狀態列出每個暫存的路徑、大小、狀態及錯誤（最多顯示 200 筆，總數仍完整），可按「立即重新安排暫存核對」提前重試，不需手動確認。舊資料庫自動建立 receipt_retry_state 表，保留既有資料。正式使用前仍需驗證 Windows/DCMTK 真實接收、斷線和大影像。完整解析可能使用較多 DCMTK 記憶體及一份額外暫存空間；不代表診斷像素已解碼驗證。

## alpha.5.5 背景監督與自動復原

- 更新前先在系統狀態停止接收服務及 Worker，確認程序鎖已釋放；如舊程序卡住，先在受控測試環境處理原程序，勿直接覆蓋正在執行的程式。保留 `config.local.php`、`dcmtk/`、`OpenVet-PACS-data/`。
- 更新後點「啟動 Worker」及「啟動接收」，兩者分別啟動 PHP CLI 監督程序。無需另外開啟監督選項。兩個監督互相獨立，也不由瀏覽器輪詢維持。
- 每個監督持有獨立鎖，直接啟動並管理本專案的子程序；使用每次啟動的隨機識別與遞增心跳序號確認活動，避免前一個程序的心跳誤判。DCMTK 執行期間 Worker 持續回報心跳，個別工具仍有原本的逾時限制。
- 子程序退出即安排 5/10/20/40/60 秒退避重啟；Worker 300 秒未回報、接收包裝程序 90 秒未回報才嘗試強制復原。這是暫定保守門檻，大檔案或磁碟操作超過門檻仍可能被中斷。
- Windows 卡死復原使用 Windows 自帶 taskkill /T /F，僅針對當下由監督 proc_open 所持有且仍在運作的子程序，不根據狀態檔的 PID 或程序名稱批次終止；若無法終止則不啟動第二份。實際 Windows 權限、程序樹清理及 PID 競態仍須驗證。
- 管理員按停止會保留停止旗標，停用自動重啟；按重新啟動會讓正常 Worker 完成目前工作後重啟，接收服務重啟可能中斷正在傳送的影像。未完成暫存不刪除。
- Worker 重啟時會將中斷的唯讀 ECHO/FIND/GET 工作重新排程，最多自動復原兩次；之後轉 interrupted 供人工重試。先前工作暫存保留，不宣稱逐位元續傳或 C-GET 完整性。`job_recovery` 表首次啟動自動建立，無需重裝。
- 系統狀態分別顯示監督版本、最近心跳、子程序狀態、復原次數、原因與退避時間。私有狀態在 data 目錄；私有日誌在 logs/。
- 目前監督只保護其子程序，不保護監督本身；若監督被 Apache/OS 連帶終止、主機重啟、或 storescp 因包裝程序意外退出而殘留並占用 PORT，仍須人工檢查。接收監督只確認程序活動，不能保證 TCP listener / DIMSE C-ECHO 有回應。未安裝 Windows Service、未加入開機自啟，也不修改 Apache 或防火牆。
- DICOM 收件策略、去重、原始檔與 WEB 搜尋介面維持 alpha.5.4；下一階段為 alpha.6 DICOMweb 與 OHIF Desktop。

### 測試

`tests/watchdog.php` 驗證身分及退避邏輯。`tests/watchdog-integration.py` 在 Linux 的獨立暫存複本用模擬程序測試雙服務、崩潰、卡死、重啟和停止；縮短門檻只用於模擬複本。Windows 真實 DCMTK、PHP PDO_SQLite 資料庫工作復原與 WSH／taskkill 實測請依驗收清單。
