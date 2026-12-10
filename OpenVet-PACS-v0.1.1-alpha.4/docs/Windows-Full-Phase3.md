# OpenVet PACS v0.1.1-alpha.3 — 第三階段實機驗收

## 更新前
1. 使用 alpha.2.2 的 STOP.bat 以系統管理員身分停止 Apache；有其他舊 PACS 背景程序也先停止。
2. 備份既有設定及資料。將更新 ZIP 解壓縮至同一個已驗證的安裝根目錄，不要搬移或另外開一個新安裝目錄。
3. 保留已測試的 Apache 2.4.71、PHP 8.5.13 TS x64；將 v0.1.0 Release 附帶的 DCMTK、GDCM、WinSW、OHIF 完整相依檔案補齊。安裝程式會列出缺少的檔案。第三方二進位檔不在此更新包內。

## 安裝
以管理員身分執行 INSTALL.bat。沿用 HTTP 8080，確認必要祖先目錄 LocalService RX 授權。
安裝程式先註冊或重新設定 Apache、實測 Web PHP 與私有目錄寫入、開啟 localhost 初始化頁面。
建立管理員帳號與兩組不同的 12–72 bytes 密碼；勾選確認 public 隔離；HTTP 本機測試不勾選僅允許 HTTPS Cookie。
按「建立資料庫並完成安裝」，不要關閉 BAT。安裝程式輪詢實際 SQLite 初始化狀態（最多 30 分鐘），檢查成功後安裝兩個 WinSW 服務、檢查最新子程序心跳與本機 DICOM C-ECHO。成功會顯示 INSTALL PASS。
如果中斷，修正問題後重跑 INSTALL.bat；已完成的初始化不會重設。背景服務失敗時停止本安裝的背景服務並設手動啟動（如能停止）；Apache 保留，以便進行設定及查看問題。

## 資料與權限
- Full：scripts/full-config/config.json（純 JSON，不是可執行 PHP）、安裝鎖、OpenVet-PACS-data/。兩個私有目錄需 LocalService Modify。程式、執行檔、腳本僅新增 RX 權限；不授予整個根目錄 Modify。Apache 暫存、日誌及 session 另存 scripts/service-runtime/state/。
- Core：既有 config.local.php 與原有網頁初始化流程保留。alpha.3 暫不自動移轉既有 Core 安裝；遇到根目錄 config.local.php 時停止 Full 安裝，避免覆寫既有設定。Full 產生的 scripts/full-config 目錄不可刪除，需與資料一起備份。解除服務不刪除資料、設定、程式或 ACL。
- Full 版固定使用內附 PHP、DCMTK 及 OpenVet-PACS-data/；HTTP 仍限 127.0.0.1，不新增防火牆規則。DICOM 接收使用網頁中設定的 AE/PORT；區網存取與防火牆為第四階段。
- 三個服務仍共用 LocalService；不是帳號間隔離。Full 與 Core 不應同時管理同一個安裝目錄。

## 驗收
- INSTALL PASS，網頁正常登入，三個服務 Auto/Running，Worker/Receiver 最新心跳及本機 C-ECHO 通過。
- STATUS、STOP、START、RESTART；關閉瀏覽器不影響服務；重新開機後三個服務正常啟動。
- 再次 INSTALL：不重複初始化、不覆蓋資料；同目錄的背景服務會安全停止並重新註冊。
- UNINSTALL：確認後移除三個服務，設定、影像、SQLite 仍保留。重新 INSTALL 應保留帳密及既有資料。

本版需 Windows 實機驗證；不可將 Linux PHP 語法測試視為 Windows Service 測試結果。
