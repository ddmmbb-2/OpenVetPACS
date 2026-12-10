## v0.1.1-alpha.4 — Windows Full deployment phase 4

- LAN IPv4 selection and subnet-scoped Apache access after local setup.
- Optional path-owned TCP firewall rules, conflict diagnostics and safe alternative port selection.
- Confirmed stop/manual of a verified previous PACS receiver/worker; preserve data and registrations.
- Status and optional firewall removal; no PACS schema or core changes. Windows validation pending.

## v0.1.1-alpha.3 — Full 第三階段（待 Windows 驗收）

- 私有 JSON 設定目錄及資料目錄寫入，保留 Core 設定方式。
- INSTALL 串接網頁初始化、WinSW 背景服務及心跳/C-ECHO 驗收。
- 統一三服務管理、同目錄重跑安裝、失敗保留資料。
- 沿用 alpha.2.2 修正，未變更 SQLite schema、DICOM 核心及防火牆。

# v0.1.1-alpha.2.2 (Phase 2 PowerShell hotfix)

- Rename case-insensitive read-only $HOME collision in PACS HTTP entry verification to $pacsPageResponse.
- Retain alpha.2.1 ACL and HTTP boundary fixes. Windows acceptance pending.

# v0.1.1-alpha.2.1 (Phase 2 ACL hotfix)

- Grant LocalService RX to config.example.php explicitly; root RX is non-inheriting.
- Require the configuration template before installation; verify actual PACS entry page and deny direct HTTP access to the template.
- No write permission added to the root or PACS data; no core or database changes. Windows acceptance pending.

# v0.1.1-alpha.2 (Phase 2 preview)

- Added native Apache Windows Service management with LocalService, service-specific PHP settings, explicit ACL confirmation, ownership checks, actual HTTP/PHP probe, automatic start and recovery.
- Phase 1 passed Windows acceptance (Apache 2.4.71, PHP 8.5.13 TS). Phase 2 requires Windows acceptance.
- No PACS core, schema, data, existing background services or firewall changes.

# v0.1.1-alpha.1 (Phase 1 preview)

- Added isolated Apache/PHP runtime configuration and acceptance test.
- Existing PACS core and Windows Service scripts unchanged.
- Windows runtime binaries not bundled; Windows acceptance pending.

## v0.1.0-alpha.7.11 — Windows Service 上層目錄存取

- alpha.7.10 實機仍無法通過專案目錄 is_dir；將 LocalService 上層目錄 ACL 列為主要待驗原因。
- 安裝器列出必要上層目錄並取得 Y 確認後授予非繼承 RX；不遞迴、不修改磁碟根目錄、不提高服務帳號權限。
- 以 UTF-8 讀取日誌，工作目錄錯誤提供英文診斷及 open_basedir 值。保留實際心跳驗收。
- 無資料庫、影像、PHP INI 變更；Windows 實機仍待驗。

## v0.1.0-alpha.7.10 — Windows Service 工作目錄修正

- 依實機日誌修正 Worker / Receiver Watchdog 的 proc_open cwd 收到 false（Windows 1067）。使用絕對專案根路徑，驗證工作目錄及腳本，避免 realpath(ROOT) 失敗直接傳入 proc_open。遠端、壓縮、DCMTK 及 WEB 服務控制同步處理。
- 保留 alpha.7.9 PHP INI/ext 與服務帳號設計；未放寬 ACL、未更動資料庫或 PHP 設定。
- 安裝器檢查 SCM、兩個 Watchdog 初始心跳及 Receiver 狀態，失敗顯示近期日誌。Windows 實機仍待驗證。

## v0.1.0-alpha.7.9 — Windows Service PHP 環境相容性

- 自動辨識選定 PHP 目錄、php-cli.ini / php.ini、ext；未找到可指定完整路徑。
- 預檢與 WinSW 兩個服務明確指定 `-c`、`-d extension_dir`；Watchdog、Receiver、Worker、遠端與壓縮／維護子程序沿用有效設定。
- EasyWebRS 與 PHP_INI_SCAN_DIR 僅作用於安裝器程序及各服務，額外 INI 掃描固定在選定 PHP 的 conf.d（可不存在）。不修改原 INI 或全域環境。
- 實際 PDO SQLite 記憶體查詢、既有 DB 查詢及 proc_open PHP 子程序預檢；失敗不註冊服務。CMD 保留安裝器 exit code。
- 服務 XML 需重新產生；停止、移除舊服務後覆蓋，再安裝。無 schema 變更。
- PHP 8.4 Linux：66 個 PHP 語法檢查、15 組獨立測試通過；Windows/WinSW/PDO_SQLite 實機仍待驗。

## v0.1.0-alpha.7.8 — 院內權限與 QR Code 分享

- 一般使用者僅影像查詢及分享；管理頁與管理 API/POST 後端限制。病歷號修正與刪除限管理員。
- QR Code 一鍵建立、預設期限、分享列表搜尋分頁、單筆重印及原憑證 HMAC 重建。舊版 hash 無法復原；既有連結不失效。
- 新增 print_nonce 增量欄位與私有 share-print.key；背景版本仍為 alpha.7.7。

## v0.1.0-alpha.7.7 — 檢查維護

- 院內病歷號修正（DICOM + SQLite）、管理員整筆檢查刪除及私有封存、背景處理、分享撤銷、清理佇列。
- 保留 JPEG 2000 壓縮及解壓驗證。Windows 實機待驗。

## v0.1.0-alpha.7.6 — 單影格 JPEG 2000 驗證相容修正

- 修正傳統 CR/DX SOP Class 的 Number of Frames (0028,0008) 缺省與 1 等效判斷。
- 保留完整資料集 SHA-256 驗證；僅在上述相容情況使用版本化 sf1 雜湊，排除頂層值為 1 的影格數元素，其他資料包含像素與私有欄位仍逐位元比對。
- 已有 alpha.7.5 雜湊、原檔、失敗佇列與設定保留；相容閱片及去重同步支援新舊雜湊。
- 升級後重啟 Worker，再按「重試失敗影像」，無需重傳。
- 通過 59 個 PHP 語法檢查、13 組 PHP 測試（含新增 20 項單影格測試）；實際 GDCM/DCMTK 往返及 OHIF 仍待 Windows 實機驗收。

## v0.1.0-alpha.7.5 — JPEG 2000 Lossless

- 新入庫單影格單色 DX/CR 選配背景無損壓縮；先以原檔完成索引。
- 壓縮後確認 .90 Transfer Syntax、必要 UID、完整解壓資料集 SHA-256；不符合即保留原始檔。
- 原始／儲存 SHA、容量、狀態、清理佇列與新增資料的相容去重。
- 管理員容量統計與壓縮開關、失敗重試，OHIF WADO-URI 直接或按需解壓；ZIP 不轉碼。
- 沿用兩個 Windows Service；需停止服務後覆蓋更新，無需重新註冊。
- 歷史影像批次壓縮、實際 GDCM/Windows/OHIF 端到端驗收尚未完成。

# alpha.7.4 — 2026-12-09

- 訪客路由使用非循序 HMAC 分享代號，OHIF 使用分享專屬數字 UID 代號，QIDO/Metadata/WADO 對應由伺服器驗證。
- 舊訪客數字路徑失效；原 QR token、資料表、期限、撤銷與院內閱片不變。
- 訪客 ZIP 使用通用檔名及流水號檔名，內容仍為原始 DICOM。舊 PNG 分享也使用影像代號。
- Web 變更，不修改背景服務程式。

# alpha.7.3 — 2026-12-09

- QR Code 新分享使用既有 OHIF 單檔引擎及原始 DICOM ZIP。
- 獨立 guest 授權、逐請求單一檢查範圍核對、期限與撤銷。
- 新增 allow_dicom 欄位；舊分享維持 PNG 權限，避免自動擴權。
- 背景 Worker / Receiver / Windows Service 不變。

# alpha.7.2 — 2026-12-09

- 新增 QR Code 分享、列印頁、期限及撤銷、獨立訪客 PNG 預覽。
- WEB 自動新增 share_links 資料表，不變更既有背景程序。
- 實際 Windows / DCMTK / HTTPS 分享待驗收。

## 0.1.0-alpha.7.1
- 將遠端工作與本機收件掃描分離，保留原有 Windows Service 註冊。
- 遠端子程序有獨立心跳、程序鎖與復原；正式入庫以共用鎖避免競爭。
- 系統狀態顯示遠端傳輸 Worker。無 schema 變更。

## v0.1.0-alpha.7

- WinSW 雙服務、開機自啟與 SCM 失敗復原設定；首次本機註冊，WEB 日常控制。
- 獨立停止／重啟寬限、遠端工具取消、父監督失聯檢查與舊旗標清理。
- 改善暫存觀測失敗後重新計時與狀態更新；既有資料格式不變。
- Windows 實機驗收仍待完成，WinSW EXE 未隨包提供。

## v0.1.0-alpha.6.2

- 原版 OHIF 1.03 JS 不需修改。
- 獨立 2D Metadata API 使用 dcmdump 選取標準影像欄位，避免依賴 dcm2json bulk 參數及私有大型欄位；原始 DICOM 及標準 DICOMweb API 不變。
- 啟動前檢查 Metadata HTTP/JSON，顯示錯誤及診斷連結；明確設定 DICOMweb server active。
- 尚需 Windows DCMTK 與實際瀏覽器驗收。

## v0.1.0-alpha.6.1
- OHIF 1.03 單檔入口，動態子路徑與 WADO-URI 原始 DICOM 串流。
- CT/MRI 由專用軟體閱片，保留收件、索引及下載。
- 取消本版新版 OHIF 建置腳本；無資料庫變更，尚待實機驗證。

# Changelog

## v0.1.0-alpha.6 (2026-12-08)

- 新增院內 Session 認證的 QIDO-RS、WADO-RS DICOM / Metadata / 未壓縮單色 Frames 初步端點。
- 新增首頁閱片入口、系統狀態 API 測試及 OHIF v3.13.18 固定版本建置腳本。
- 本次環境不能連 GitHub/npm，未取得或打包 OHIF 靜態資源；尚未驗證實際 OHIF 閱片、壓縮影格或 Windows DCMTK。
- 保留 alpha.5.5 收件、Worker、watchdog 與 SQLite schema。

## v0.1.0-alpha.5.5 (2026-12-08)

- 新增 Worker / receiver 獨立監督、程序身分與心跳、異常退出／卡死自動復原及退避。
- 管理員停止取消自動重啟，新增 Worker 重啟，保留接收重啟。
- 中斷的遠端工作最多自動重排兩次，保留所有暫存。
- 管理頁顯示監督心跳、復原原因及次數；正常 DCMTK 工具執行中持續心跳。
- 不修改接收與去重原則。Windows 程序樹復原、真實傳輸、監督與 Apache 生命週期仍待實測。

## v0.1.0-alpha.5.4 (2026-12-08)
- 修正暫存穩定判斷：以 Worker 觀測時間計算 10 秒，不受未來 mtime 影響；觀測持久化於 SQLite，避免重啟反覆重新計時。
- 收件掃描完全移除日誌解析依賴；保留完整 DICOM、File Meta、UID、雜湊核對及自動重試。
- 顯示 Worker 實際版本、PID 狀態檔、活動階段、掃描錯誤與每張暫存的穩定秒數；啟動收件時若 Worker 未運行則嘗試啟動。
- 修正 SQLite 重試時間整數比較；舊資料庫自動加表，不清除暫存。
- 已索引且正式檔雜湊驗證一致的重複檔案，自動略過重複解析、清理暫存；同 UID 不同內容仍隔離，不覆蓋。
- Windows 真實收件待驗證。

## v0.1.0-alpha.5.3 (2026-12-08)
- 預設自動掃描舊、新 C-STORE 暫存，不依賴日誌格式或人工確認；等待穩定、完整解析與雜湊核對後入庫。
- 自動退避重試、暫存逐檔清單、立即重新安排核對；保留 UID 去重與衝突隔離。
- info 日誌不因 16 MiB 上限停止接收；保留磁碟保護，日誌輪替待實作。
- 增量 receipt_retry_state 表；不需重建 SQLite。Windows、Weasis 實測待驗。

## v0.1.0-alpha.5.2 (2026-12-08)
- 修正部分 DCMTK 多行日誌格式相容性、收件前警告誤判；掃描兩個輸出日誌。
- 增加收件暫存診斷、Metadata UTF-8 轉換失敗時備援與日期提示。
- 保留 UID 核對與收件完成要求；Windows/Weasis 實測待驗。

## v0.1.0-alpha.5.1 (2026-12-08)
- 移除 WEB 與 CLI 收件啟動的來源 IP、白名單確認及本機 IP 必填限制。
- 預設允許可連線且協定相容的 DICOM 設備，不需登記來源；主機 IP 選填。
- 不修改 Windows 防火牆；來源限制可由部署者選配。舊資料庫直接沿用，影像驗證及入庫流程不變。

## v0.1.0-alpha.5 (2026-12-08)
- WEB C-STORE 接收監督程序、啟停／重啟、AE/IP/PORT 與防火牆來源限制確認。
- 接收完成證據、持久化 receipts 佇列、共用 SHA-256/SQLite 入庫；保留未確認暫存。
- 本地類型搜尋、序列數、檢查細節、整筆已索引影像 ZIP；File Meta UID 核對。
- 保留 alpha.4 遠端介面；C-GET 覆寫警告拒絕入庫，完整性仍待核對。
- 增量 schema 不重置資料；Windows/DCMTK 實機待驗證。

## v0.1.0-alpha.4 (2026-12-08)
- 遠端搜尋自動更新、保留搜尋條件；勾選或全選後直接下載匯入。
- 留在同一頁顯示每筆匯入狀態，保留待核對與錯誤資訊。
- 不變更 SQLite schema、DCMTK 呼叫、C-GET 或入庫流程。

## v0.1.0-alpha.3 (2026-12-08)
- C-FIND 回應 JSON 失敗時改用 dcmdump UTF-8 / 原始文字備援。
- 顯示工具 exit code 與欄位解碼警示；無效 UID 不入查詢結果。
- 保留原始回應與私有診斷日誌，不更動資料庫 schema 或 C-GET 入庫流程。

## v0.1.0-alpha.2 (2026-12-08)
- 首次瀏覽 public 自動顯示安裝精靈，取代 PowerShell 初始化。
- 環境檢查、AE/PORT、管理員與共用密碼、SQLite 初始化、集中式資料夾。
- localhost 安裝限制、遠端 HTTPS 一次性金鑰選項、CSRF、初始化鎖及既有資料保護。
- 自動偵測 PHP CLI、Windows 網頁 Worker 啟動及閒置停止；尚待 Windows 實測。
- 沿用既有 Apache/PHP、C-ECHO、C-FIND、C-GET 與 SQLite 索引，不變更原始影像處理流程。
