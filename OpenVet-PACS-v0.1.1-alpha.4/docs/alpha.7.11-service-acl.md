# alpha.7.11 Windows Service 上層目錄存取

實機 alpha.7.10 服務註冊成功但 Worker、Receiver 心跳皆失敗。兩者 Watchdog 在驗證 ROOT 的 is_dir 時失敗。LocalService 缺少上層目錄查詢權限為主要假設，尚未實機證實。

## 更新

1. 暫停傳送，停止兩個服務，備份設定及資料。以管理員執行 service/uninstall-services.cmd。
2. 覆蓋新版程式，保留 config.local.php、資料目錄、DCMTK/GDCM/OHIF、WinSW 及既有外部依賴。
3. 以管理員執行 install-services.cmd，沿用 PHP 及實際 WEB 執行帳號。
4. 檢查列出的必要上層目錄，輸入 Y 授權 LocalService RX（僅該目錄，不繼承、不修改磁碟根目錄）。N 可跳過，若原 ACL 不足可能仍無法啟動。RX 容許列出該目錄項目名稱，不授予其他檔案或子目錄新增的繼承權限。既有 ACL 授權不變；解除服務不自動撤銷 ACL。若不希望服務帳號能列出個人目錄，建議另行將 PHP 與 PACS 部署於專用服務目錄，遷移前備份且重新註冊。
5. 確認兩個 heartbeat verified: True，再實測 C-STORE 入庫、關閉瀏覽器、網頁重啟。

如果仍失敗，保留完整安裝輸出及最新 watch-error.log；英文診斷會列出問題路徑及 open_basedir 設定。不可只以註冊成功判定服務健康。

Linux PHP 語法及 CLI 路徑測試不等同 Windows ACL、WinSW 實機驗收。
