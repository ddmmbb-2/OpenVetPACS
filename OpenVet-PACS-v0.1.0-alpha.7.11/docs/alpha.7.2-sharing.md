# alpha.7.2 — QR Code 分享與期限（2026-12-09）

本版從 alpha.7.1 延伸，只新增 WEB 分享功能；已安裝的兩個 Windows Service 及其子程序不改動，背景 Worker 實際版本仍顯示 0.1.0-alpha.7.1。此版不代表明早的背景服務驗收已完成。

## 更新
備份程式與 SQLite（一致性備份或停止寫入後備份），保留 config.local.php、OpenVet-PACS-data/、dcmtk/、public/ohif/ohif1.03_min.js、service/ 內既有 WinSW EXE、XML、安裝標記。覆蓋新版檔案，不重新初始化或安裝服務。WEB 登入後以 CREATE TABLE IF NOT EXISTS 新增 share_links 及索引，保留既有表及資料。建議於維護窗口覆蓋，避免同時部署與 PHP 處理請求。

## 使用
1. 管理員登入 > QR Code 分享 > 設定飼主可從院外存取的 HTTPS 網址（網站 public 入口，不含檔名、查詢、片段）、院所名稱、預設期限（四個月，可調 1–12 月）。空白網址停用分享，既有連結暫停而非撤銷；恢復網址可能恢復尚未到期的連結。
2. 確認 DCMTK 的 dcmj2pnm.exe 和相關 DLL 在 dcmtk/bin；須支援 +on PNG 輸出（編譯時需 libpng）。院內 OHIF 不受此工具影響。
3. 影像查詢 > 指定檢查旁 QR Code > 選到期日（台灣時間當日 23:59:59 有效，下一日 00:00:00 失效；最長約一年）> 確認影像及內嵌文字可分享 > 建立。
4. 列印頁為 A4 友善版面，可複製網址或瀏覽器列印／另存 PDF；手機掃碼免登入。
5. 分享管理可修改尚有效的期限、撤銷或建立新連結。舊紙本日期不會自動更新；已到期或撤銷不能復活。資料庫僅保存 SHA-256 雜湊，登入 session 暫存最後一次建立的完整連結供重印，登出或建立下一筆後無法取回舊連結，需另建新連結並撤銷舊連結。多個分享可並存。

## 安全及範圍
訪客使用獨立 PNG 預覽頁，不載入舊 OHIF、不存取原始 DICOM、不提供院內搜尋；支援單影格 DX/CR，最多 200 張，來源檔最多 64 MiB，PNG 最多 32 MiB，每次一個 DCMTK 轉換程序、25 秒逾時。PNG 為 min/max window 顯示預覽，非診斷工具，不保證所有壓縮格式可解碼。院內閱片不變。每次清單及影像請求皆驗證 token、期限、撤銷、檢查 UID；渲染後再查一次。Token 在 URL fragment，JS 以 X-OpenVet-Share header 傳送，不在一般 URL access log；仍須禁止反代/WAF 記錄此 header 或完整 token。無第三方 QR API/CDN。預覽不傳送原始 DICOM tags；影像可能含 burned-in 個資，分享者必須審查並取得授權。已被截圖或儲存的 PNG 無法撤回。

對外部署前應在反向代理僅允許公開路徑 share.php（含 GET 查詢）、share.css、share-guest.js，阻擋其他管理及 API 路徑；保留 HTTPS、限制請求速率及連線數、避免快取、設定合理 PHP/HTTP timeout。不可直接對外開放 DICOM port、storage、SQLite 或整個管理網站。本版不自動修改 Apache、反代、防火牆，不內建完整 per-IP 限流；需先完成外網隔離與實測才正式使用。不要把 token 放入公開測試紀錄。

## 驗收
- 登入後建立分享、日期正確、列印及手機掃碼、複製與重印。
- 未登入可看指定單影格 DX/CR 預覽；訪客不能查詢其他檢查或下載 DICOM。
- 到期／撤銷後新請求拒絕；舊頁約每 15 秒重新驗證（連線異常時關閉顯示），已取得的影像無法收回。
- 訪客改用其他檢查的影像 UID 必須拒絕；無 token、無效 token 拒絕。
- 缺少 dcmj2pnm、PNG 支援或影像格式不相容時顯示明確錯誤。
- 院內 OHIF、C-GET、本機收件與服務啟停維持原有行為。

本地 PHP 語法、既有 PHP helper 測試、期限邊界、QR 產生與實際解碼、Python SQLite schema/查詢條件測試通過；本環境缺 PDO_SQLite、Windows、DCMTK、實際 X-ray 與 HTTPS 部署，尚未完整端對端實測。

QR Code library: bundled QRCode for JavaScript (Kazuhiko Arase, MIT), Node port from qrcode-terminal 0.12.0 (Apache-2.0); see docs/licenses. DCMTK conversion reference: https://support.dcmtk.org/docs/dcmj2pnm.html
