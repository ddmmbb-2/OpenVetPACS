# alpha.7.1 升級與驗收

## 問題
alpha.7 的 Worker 同步執行 C-GET 時，無法掃描新收到的 C-STORE 暫存影像，即使心跳正常。預設 C-GET 總逾時為 900 秒。新版將遠端查詢、下載及匯入移入獨立子程序，與本機收件掃描分離。兩者的正式儲存與索引提交以 ingest.lock 序列化，網路傳輸不持有該鎖。遠端子程序有自己的鎖與心跳，隸屬既有 Worker 服務，使用原有停止／重啟控制，意外退出後自動啟動並復原 running 工作（沿用原有復原次數上限）。未完成的遠端工作暫存仍保留在 work/；不將部分下載無條件當成成功，也不自動刪除。

## 升級
1. 暫停設備傳送與遠端匯入，從系統狀態停止 Worker 及 Receiver，確認兩個 Windows Service 皆停止。若 WEB 停止失敗，使用 services.msc 停止已註冊的兩個 OpenVet PACS 服務。不要以刪除 PID/鎖定檔代替停止。
2. 備份現有專案與資料；覆蓋新版本，保留 config.local.php、OpenVet-PACS-data/（或自訂資料目錄）、dcmtk/、public/ohif/ohif1.03_min.js 及 service/ 中原有的 WinSW 執行檔與生成的 XML。不可刪除暫存或重建資料庫。
3. 由 WEB 或 services.msc 啟動兩個服務。不需重新安裝 WinSW 或修改 Windows Service 設定；本修正不變更既有服務名稱與資料庫結構。
4. 檢查 Worker、監督及遠端傳輸 Worker 皆回報 0.1.0-alpha.7.1，原有 running 工作將按既有復原規則處理。

## 驗收
- 開始遠端 C-GET，在其仍 running 時由 Weasis 傳送另一筆影像。確認本機暫存從尚未掃描轉成等待穩定，之後完成索引，不需等遠端傳輸完成。
- 重複上一項，關閉網頁、停止 Apache 後再確認影像已索引。
- 遠端傳輸中重啟 Worker，確認兩個工作程序皆恢復，Receiver 不需跟著停止。
- 測試同 UID 同內容及同 UID 異內容，確認去重與隔離，無正式影像覆蓋。
- 若遠端工作仍超時，查看私有 work/<job>-*/ 日誌及 logs/remote-php.log、remote-child-stderr.log。不要公開含病歷識別資訊的完整日誌。

## 限制
Linux 測試環境沒有 Windows、DCMTK 或 PDO_SQLite。模擬並行掃描不代表真實 DICOM、SQLite 或 Windows 程序樹停止驗收完成。大檔正式發布及短暫 SQLite 鎖競爭仍可能造成索引延遲；遠端網路等待本身不再阻塞本機掃描。
