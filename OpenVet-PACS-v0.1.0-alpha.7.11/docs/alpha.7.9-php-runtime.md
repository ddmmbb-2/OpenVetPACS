# alpha.7.9 PHP CLI / Windows Service 相容性修正

## 問題與設計

EasyWebRS 的 php.ini 可能包含 `extension_dir = "${EASYWEBRS_PHP_DIR}/ext"`。Windows Service 並不保證取得原本網站啟動器的環境變數，因此可能從 `/ext` 尋找 DLL。

安裝器選定 php.exe 後自動取得同目錄的 php-cli.ini（優先）或 php.ini，以及 ext。找不到時提示輸入本機完整路徑。PATH 只用於提供 php.exe 預設值；重新安裝優先使用舊 worker.xml 記錄的 PHP 路徑，使用者可改填。實際預檢及 WinSW XML 都明確指定：

```text
"C:\PHP\php.exe" -c "C:\PHP\php.ini" -d "extension_dir=C:\PHP\ext" -f "C:\OpenVet-PACS\core\watch-worker.php" -- --service
```

安裝器程序暫時設定 EASYWEBRS_PHP_DIR 為 php.exe 所在目錄；WinSW XML 也設定同名服務專用變數，保留原 INI 其他引用的相容性。PHP_INI_SCAN_DIR 固定為該 PHP 目錄下 conf.d（可不存在），避免其他 PHP 的額外 INI 污染。若原部署依賴其他位置的額外 INI，須由管理者確認所需設定在所選 php.ini 或該 PHP 的 conf.d；本版不搬移或修改任何 PHP 設定。安裝器完成或失敗均恢復原程序環境變數。Windows 全域環境與 Apache 不變。

Watchdog 啟動本機 Worker、Receiver，以及 Worker 啟動遠端與壓縮／維護子程序時，皆使用 cli_runtime_args() 傳遞實際 php.ini 和 extension_dir。不同 PACS 實例可使用各自 PHP 版本；各實例須有獨立專案、資料目錄及 DICOM 監聽埠。

## 安裝／升級

1. 暫停 DICOM 傳送、遠端匯入及維護工作；停止 Worker、Receiver，確認程序退出。離線備份資料及 config.local.php。
2. 既有服務使用原本的 `service/uninstall-services.cmd`（管理員身分）解除註冊。首次安裝略過。
3. 覆蓋 alpha.7.9 程式檔。保留設定、資料、DCMTK、GDCM、OHIF JS、WinSW-x64.exe 及分享金鑰；不要重新初始化。
4. 右鍵 `service/install-services.cmd` 以管理員執行；輸入目標 php.exe 完整路徑，確認畫面列出的 INI、ext、conf.d。填入實際 Apache/PHP Windows 帳號（如原先有授權需求）。
5. 預檢實際 PDO_SQLite 記憶體查詢、既有 DB、必要 proc_* 函數及 PHP 子程序，失敗即停止，不註冊服務。安裝完成後確認兩個服務與所有子程序心跳，實測收件與遠端匯入。

僅按 WEB 重新啟動不會更新舊 XML；本次必須重新註冊。PHP ini 沒有啟用 pdo_sqlite、DLL 缺失、版本不符、依賴缺失或 disable_functions 限制時，仍須由部署者修復 PHP 本身。預檢在安裝者帳號執行，並不證明 LocalService 權限均正確。

## 驗收

- EasyWebRS 的原 php.ini 保持不變；清除／不建立全域 EASYWEBRS_PHP_DIR 仍可安裝。
- 一般 PHP ZIP 解壓環境也可安裝；路徑含空格、不同 PHP 版本及中文路徑實測。
- 兩個 WinSW XML 的 PHP EXE、INI、ext、環境值一致，所有子程序心跳正常。
- 驗證缺少 pdo_sqlite / proc_open / ext 時不註冊；核對日誌無 PHP Startup DLL 錯誤。
- 重開機、關閉 Apache／瀏覽器、收件、C-GET、壓縮與 WEB 啟停回歸測試。

本次測試：Linux PHP 8.4 的 66 個 PHP 語法檢查、15 組獨立 PHP 測試通過；新增多層 PHP 實際啟動測試確認含空格的路徑及 override 保留。JPEG 2000 樣本測試需 DICOM 樣本，未執行；無 Windows、PowerShell、WinSW 或 PDO_SQLite，未實測 Windows 服務註冊及 DLL 實際載入。
