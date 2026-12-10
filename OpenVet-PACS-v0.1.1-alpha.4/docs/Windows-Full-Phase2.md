# OpenVet PACS v0.1.1-alpha.2 — Apache Windows Service 測試

## 基準及適用範圍
第一階段已於使用者的 Windows 實機通過：Apache 2.4.71 Win64 (VS18)、PHP 8.5.13 x64 TS、VC++ v14.52.37029.00。本版只做第二階段 Apache 原生服務，未在 Windows 執行驗收；不含 Windows binaries，不修改 PACS PHP 核心、SQLite schema、既有 Worker/Receiver 腳本。不作正式臨床部署。

## 安裝方式
1. 先在 alpha.1 的測試命令視窗按 Enter 結束臨時 Apache，確認沒有真實病歷資料；使用原來已測試的 alpha.1 目錄，不移動或改名。正式使用建議本機 NTFS 的獨立目錄，避免桌面同步或受限制目錄。
2. 將 alpha.2 更新 ZIP **直接解壓縮至原本包含 apache/、php/、public/、TEST-RUNTIME.bat 的那一層目錄**。更新包沒有外層目錄，也沒有 Apache/PHP 執行檔，保留已下載的整套執行環境。若使用完整原始碼 ZIP，則需另行補入已測試的工具。
3. 對 `INSTALL.bat` 按右鍵，以系統管理員身分執行。HTTP Port 預設 8080，重複安裝會沿用已記錄的 Port；亦可自訂。安裝程式會列出上層目錄，經 Y 確認才新增 LocalService 的非繼承 RX；N 跳過，若權限不足可能使服務驗收失敗。
4. 安裝程式建立 Apache 專屬設定及 Windows Service `OpenVetPACS-Apache`，確認 LocalService 帳號、實際 PID、PHP HTTP 回應及隔離後，設定開機自動啟動與失敗復原（首次 5 秒、第二次 15 秒，第三次不再重啟；24 小時重設）。
5. 看到 `INSTALL PASS` 後關閉命令視窗，再重新整理 `http://127.0.0.1:8080/`（依實際 Port）。本階段只看初始化頁，不要送出初始化表單。畫面顯示專案目錄不可寫是預期行為；下一階段才處理初始化及資料 ACL。

## 管理腳本（全部以管理員執行）
| BAT | 行為 |
| --- | --- |
| INSTALL.bat | 安裝或重新設定同一路徑的 Apache 服務、實際 HTTP 驗收 |
| START.bat | 啟動 Apache 服務及實際 HTTP 驗收；已執行時只驗收 |
| STOP.bat | 正常停止本套 Apache 服務 |
| RESTART.bat | 正常停止、重新啟動及驗收 |
| STATUS.bat | 顯示服務狀態、啟動模式、帳號、PID、Port |
| UNINSTALL.bat | 確認 Y 後停止並移除本套服務；不刪除任何資料或設定，不復原 ACL |

安裝與管理使用專屬服務名稱、實際 httpd.exe 路徑、服務登錄中的安裝目錄標記辨識所有權。不同目錄同名服務拒絕操作。若上次註冊中斷、只有相同執行檔而無標記，INSTALL 會詢問是否接續。安裝過程不會關閉其他 Apache、PHP 或 PACS；本版只管理 Apache，一台主機僅支援一個本套 Full Apache 服務。重新安裝會停止同一服務，若重新配置失敗可能保持停止且手動啟動；修正錯誤後重新執行 INSTALL。服務移除如被 MMC 持有，可能需關閉服務管理器或重新開機才能重新註冊。

## 路徑與安全性
- `scripts/runtime/` 為 alpha.1 暫時測試設定，保留不動。
- `scripts/service-runtime/httpd.conf` 與 `php.ini` 為正式服務測試設定，依實際絕對路徑產生。`state/logs/`、`state/tmp/`、`state/sessions/`、`state/httpd.pid` 為可寫執行期狀態；設定與程式僅新增 RX 權限，不新增資料目錄或根目錄寫入權限，不清除既有 ACL。
- PHP Module 與 CLI 使用同一專屬 INI；服務專屬 PATH、PHPRC、PHP_INI_SCAN_DIR，不改 Windows 全域環境。
- Apache 只監聽 127.0.0.1；DocumentRoot 固定 public/；關閉 AllowOverride，明確保留 DICOMweb 與 OHIF viewer 的 PATH_INFO 設定。HTTP 驗收使用隨機名稱、token 與 localhost 限制的暫時 PHP probe，正常結束會移除並檢查無法再次存取。沒有永久 probe Alias。若強制中止管理程序，可能殘留 `public/__ovp_service_*.php` 測試檔，可在停止服務後手動清除該次遺留檔案。
- 不配置防火牆、不啟動 Worker/Receiver、不進行 DICOM 傳輸、不初始化資料庫；不需 DCMTK/GDCM/WinSW/OHIF 執行檔來完成此階段。
- 本階段不處理 ACL 完整復原、跨主機移轉、LAN 及正式資料 ACL；卸載只移除服務。避免於已有其他 PACS 正式資料的同一目錄測試。

## 驗收
- INSTALL PASS、STATUS 為 Running / Auto / LocalService，PID 非 0。
- 關閉 BAT 後，瀏覽器重新整理仍可存取。
- STOP 後無法連線；START 後恢復；RESTART 後仍能存取。
- 重新執行 INSTALL，同一服務不重複建立；若使用另一個 Port，舊 Port 不再由本服務占用。
- UNINSTALL 後 STATUS 顯示服務不存在；檔案、設定、資料、Apache/PHP 目錄仍保留。再次 INSTALL 可成功安裝。
- Windows 重新開機後，不需打開 BAT 即可存取網頁（自動啟動測試）。

失敗請保留完整命令視窗輸出及 `scripts/service-runtime/state/logs/apache-error.log`、`php-error.log`（如有），以及 Windows 事件檢視器 Application/System 中對應錯誤，勿提供病歷或密碼。

參考：Apache Windows 原生服務 https://httpd.apache.org/docs/2.4/platform/windows.html ；Windows SC 服務設定 https://learn.microsoft.com/en-us/windows-server/administration/windows-commands/sc-config 。
