# alpha.7.10 服務工作目錄修正

2026-12-10 實機 WinSW 記錄顯示 PHP 主程序啟動成功，但兩個 Watchdog 均因 proc_open 第四參數 cwd 為 false 而退出。原程式直接傳入 realpath(ROOT)；回傳 false 的底層原因尚未確認，可能與 Windows 服務帳號解析上層路徑有關。

改用由 __DIR__ 推導的絕對專案根目錄，驗證目錄及檔案存在，避免將 false 或隱含工作目錄交給外部程序。包含 Watchdog、RemoteManager、WEB service_run、Receiver 及 DCMTK 工具。保留原有工具白名單與 LocalService 權限。沒有 schema 或服務 XML 參數變更。

更新前停止兩個服務並備份設定及資料，解壓後覆蓋同一專案目錄。保留 config.local.php、資料、外部工具、OHIF、分享金鑰及已安裝 WinSW。若服務已解除安裝，執行新版 install-services.cmd（管理員）；若原 alpha.7.9 XML 尚在，完整停止並啟動服務即可。不要重新初始化。

新版安裝器檢查兩個服務、初始心跳及 Receiver 狀態，失敗顯示近期日誌。這不是實際 DICOM 傳輸驗證。實機確認 Worker、Receiver、remote、compression 心跳，測試 C-ECHO、C-STORE、C-GET、壓縮及 WEB 控制。仍需確認 LocalService 可讀寫必要目錄；錯誤將顯示具體路徑，不需給予全域權限。
