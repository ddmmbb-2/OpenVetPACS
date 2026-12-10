# OpenVet PACS v0.1.1-alpha.1 — Windows 獨立執行環境測試

本版以 v0.1.0-alpha.7.11 原始碼為基準，只新增第一階段 Apache + PHP 驗收工具。不是 Full 正式安裝包；不修改原有 PACS 功能、SQLite schema 或 Windows Service 腳本。未於 Windows 實機驗收。

## 1. 準備工具（只需由發行包維護者執行，正式 Full 版將整合）

- Apache 2.4 Windows x64：<https://www.apachelounge.com/download/>。解壓縮 Apache24 內部完整內容到 `apache/`，應看到 `apache/bin/httpd.exe`、`apache/modules/`、`apache/conf/mime.types`。保留 DLL、授權和必要資源。
- PHP 8.5 Windows x64 **Thread Safe (TS)**：<https://www.php.net/downloads.php?os=windows>。完整解壓縮至 `php/`，應看到 `php/php.exe`、`php/php8ts.dll`、`php/php8apache2_4.dll`、`php/ext/`。不要選 NTS。
- 如缺少 Visual C++ x64 Runtime，依 Microsoft 官方說明安裝最新支援的 v14 x64 Redistributable：<https://learn.microsoft.com/zh-tw/cpp/windows/latest-supported-vc-redist>。先不在測試腳本自動安裝系統元件。
- 既有 DCMTK、GDCM、WinSW、OHIF 可由使用者已上傳的 [v0.1.0 Release](https://github.com/ddmmbb-2/OpenVetPACS/releases/tag/v0.1.0) 保留原目錄補入。本階段不啟動 DICOM、不需要這些工具即可測試 Apache/PHP。

實際 Windows binary 小版本、VC 工具鏈、授權與 SHA-256 應在 Full 發行打包時確認，不能只憑目錄存在就認定相容。

## 2. 測試

1. 使用新的測試目錄，建議本機 NTFS，例如 `C:\OpenVetPACS-test` 或 `D:\OpenVet PACS Test`；不覆蓋正式院內 PACS，也不使用真實病歷資料。含非 ASCII 的路徑尚待驗證。
2. 執行 `TEST-RUNTIME.bat`，不需要系統管理員；輸入 HTTP port（預設 8080，若已被占用則換其他 port）。
3. 腳本自動產生 `scripts/runtime/httpd.conf` 和 `scripts/runtime/php.ini`，檢查 Apache/PHP 版本、架構、INI、SQLite、ZIP、Session、CLI 子程序、Apache `-t` 和 HTTP 實際 PHP 執行及私有目錄拒絕。
4. 看到綠色 PASS 後，瀏覽器將開啟 `http://127.0.0.1:8080/`，只檢查 PACS 初始化頁是否呈現，不要提交表單（初始化留待第三階段）。如已有資料庫，僅在隔離的測試副本檢查。
5. 按 Enter 結束臨時 Apache。腳本只清理自行啟動的程序樹，不使用 `taskkill /IM httpd.exe`，不更動其他服務。若異常退出，依輸出 PID 確認是否有遺留測試程序，不直接停止所有 Apache。

自動停止測試 Apache（直接在 cmd 中，BAT 最後仍暫停供閱讀結果）：

```bat
TEST-RUNTIME.bat -HttpPort 8080 -AutoStop -NoBrowser
```

此測試僅監聽 127.0.0.1、不註冊任何 Windows Service、不開放防火牆、不設定 HTTPS、不操作既有資料庫或 PHI。PHP probe 是臨時測試配置專用的 localhost Alias，不屬於 public；正式部署必須移除此 Alias。PHP 子程序使用本套 php.exe、`-c`、`-d extension_dir`。環境變數只在測試程序及其子程序內生效。結束後配置與日誌保留，便於診斷。不要把此測試 httpd.conf 當作正式服務設定。

## 3. 驗收與診斷

| 項目 | 期待結果 |
|---|---|
| Apache x64 / PHP 8.5 x64 TS | PE 架構及版本通過 |
| PHP CLI | 正確載入獨立 php.ini、ext；SQLite、ZIP、子程序通過 |
| Apache | `Syntax OK`，HTTP probe 回報 `apache2handler` |
| PHP Session | Web 建立與清理測試 session |
| HTTP DocumentRoot | `public/`，CSS 正常 |
| 私有檔案 | `/app/`、`/core/`、`/scripts/`、`/php/`、`/apache/`、資料目錄及設定檔直接 URL 403 或 404 |
| Port 衝突 | 明確停止，不中斷其他服務 |
| 停止與再執行 | 測試程序終止，既有資料與服務未被修改 |

失敗時查看 `scripts/runtime/logs/apache-error.log`、`php-error.log`、`apache-access.log`；若未產生日誌，先看命令視窗的原生執行檔錯誤。保留錯誤訊息即可，請勿提供病歷、密碼或其他敏感資料。

## 4. 尚未實作

Apache 原生 Windows Service、LocalService ACL、INSTALL/START/STOP/RESTART/UNINSTALL、初始化與 Worker/Receiver 串接、自訂 DICOM port、防火牆、HTTP LAN/HTTPS、升級流程、實際 Full 發行包及第三方授權整理均留後續階段。本階段僅做環境測試，不應正式臨床使用。
