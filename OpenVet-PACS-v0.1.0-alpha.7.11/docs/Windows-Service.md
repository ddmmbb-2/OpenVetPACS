> alpha.7.9 更新：PHP CLI 的 INI / ext 路徑及程序環境已改為每套服務獨立設定；舊服務必須重新註冊，詳見 [alpha.7.9 PHP 執行環境](alpha.7.9-php-runtime.md)。以下保留先前服務架構及驗收紀錄。

# alpha.7 Windows Service 安裝及驗收

本版只處理背景服務穩定性。Worker 與 DICOM Receiver 各自以 WinSW 2.12.0 註冊獨立的 Windows 自動啟動服務，內部仍由 PHP Watchdog 管理子程序。WEB 不再透過 WSH 啟動背景程序。Windows 負責服務異常退出後的復原，PHP 監督子程序心跳及重啟期限。OHIF、SQLite schema、DICOM 協定及既有資料格式不變。

## 由 alpha.6.2 升級

1. 在舊版 WEB 停止接收及 Worker。若舊版卡住無法停止，先停止影像傳送並重新開機，確認舊背景程序不再運作，避免重複佔用 DICOM PORT。不要刪除 lock、PID、incoming 或資料庫來解除卡住。
2. 確認兩個程序及監督均停止，離線備份整個資料目錄與設定（包含 SQLite、可能的 WAL/SHM、storage、incoming、quarantine、work）。
3. 將 ZIP 內資料夾的內容覆蓋到原本安裝目錄。保留 config.local.php、整個資料目錄、dcmtk/bin 和 public/ohif/ohif1.03_min.js。不要重新初始化。首次安裝者先由 WEB 初始化再做下一步。
4. 從官方固定版本下載 https://github.com/winsw/winsw/releases/tag/v2.12.0 的 WinSW-x64.exe，放在 `service/WinSW-x64.exe`。本 ZIP 未包含第三方 EXE，請檢查來源及雜湊。
5. 在 Windows 主機右鍵 `service/install-services.cmd`，選「以系統管理員身分執行」。輸入原本 PHP CLI 的完整路徑（WEB 系統狀態頁可查看）。若 PHP 在 PATH 可直接按 Enter。選填實際 Apache/PHP 執行帳號：安裝程式會列出偵測到的 Apache/PHP 服務帳號；若本來以 LocalSystem 執行可留空。不要授權 Everyone 或 Users。腳本設定兩個專屬服務的查詢、啟動、停止權限；不授予修改服務設定的權限。
6. 開啟 WEB 系統狀態，確認兩個 Windows Service 狀態、Watchdog、子程序與 alpha.7 心跳均正常。SCM 已啟動不代表 DICOM 已可收件，仍需 C-ECHO 與實際傳送。

首次註冊必須取得 Windows 系統管理員權限；不讓遠端 WEB 執行提權或任意服務註冊。日常啟停與正常重啟保留 WEB 操作。若監督本身無有效回報，WEB 重啟會先要求 SCM 停止整個服務，確認已停止後再按啟動（不盲目啟動第二份）。若系統顯示錯誤 5，請確認實際 Apache/PHP 帳號與服務 ACL；不必把 Apache 改成管理員。

## 權限與限制

- 預設使用 LocalService（非 LocalSystem），安裝腳本授予專案、PHP、DCMTK 讀取執行及資料目錄修改權。請確認 NTFS 權限繼承、父目錄可穿越、WEB 原有資料讀寫權；不要讓一般使用者修改服務 EXE/XML、PHP 或 DCMTK。自訂磁碟須為本機可用磁碟，不支援桌面映射網路磁碟。安裝腳本以固定本機路徑及實際 CLI php.ini 設定執行。
- 本版使用 WinSW 預設 Ctrl+C 停止方式及 45 秒停止逾時，PHP 監督正常處理停止旗標；手動子程序重啟給予 20 秒寬限，超過後嘗試停止受監督程序樹。若無法停止，不建立第二份。長時間正常遠端工作仍可阻塞收件索引（收件服務獨立）；先保留原單一索引 Worker，避免併發匯入競態。
- 強制終止可能使 DICOM 工具殘留，特別是子程序已先崩潰而 storescp 仍佔用埠時；不得使用過期 PID 或全機程序名稱盲目終止。須實機檢查程序樹、服務日誌與 PORT；仍待 Windows 驗收。
- 重新啟動掃描舊 incoming；中斷的遠端工作依原本 job_recovery 有限次重排，前次 work 暫存保留，未宣稱已完整補匯所有遠端暫存。觀測維持 10 秒穩定及完整解析、UID、雜湊確認；不強行略過檔案穩定性。原先卡住的根因仍待實機日誌定位。
- WinSW 日誌可輪替，既有 DCMTK/應用日誌完整輪替仍待後續處理。不要將 service 或私有資料暴露於網站；只公開 public。
- 移除服務請右鍵 `service/uninstall-services.cmd` 以管理員身分執行。保留所有資料與設定。移動安裝目錄、更換 PHP 路徑時先移除服務，再於新路徑重新註冊。不自動修改 Apache、防火牆或路由器。

## Windows 實機驗收（均未驗證）

- [ ] 更新後既有影像、資料庫、OHIF 不受影響。
- [ ] 關閉所有瀏覽器，從 Weasis 傳送一張影像，確認稍後索引完成並清除成功的暫存。
- [ ] 停止 Apache 後傳送影像，重新啟動 Apache 後核對已入庫。
- [ ] 登出 Windows 桌面後傳送影像，再登入核對。
- [ ] 結束測試 Worker 子程序（只選本專案 PID），確認 Watchdog 自動恢復、接收服務不受影響。
- [ ] WEB 手動重新啟動 Worker；確認舊 PID 結束、新 PID 及新心跳出現；測試執行 C-GET 時中斷並恢復。
- [ ] WEB 停止 Worker、接收服務，確認不自動重啟；再分別啟動。
- [ ] 重啟電腦、不登入桌面，確認可接收與入庫。
- [ ] 保留舊 incoming 影像後重新啟動 Worker，確認補匯、去重與衝突保留。
- [ ] 測試監督程序／WinSW 崩潰後的復原及殘留 storescp、鎖檔、PORT。
- [ ] 測試一般使用者無法控制服務、私有目錄拒絕 HTTP 存取。

## 開發環境測試

PHP 8.4 CLI：全 PHP 語法檢查與原有 helper 單元測試通過。Linux 模擬：雙監督、拒絕重複啟動、崩潰復原、人工重啟、心跳失效、即使有心跳仍依重啟期限強制結束、人工停止測試通過。服務啟動清除舊旗標測試尚待確認。此環境沒有 Windows、WinSW、DCMTK 或 PDO_SQLite，未實測 Windows SCM、SQLite 入庫、服務帳號 ACL、實際 DICOM 傳輸。不得視為正式驗收通過。
