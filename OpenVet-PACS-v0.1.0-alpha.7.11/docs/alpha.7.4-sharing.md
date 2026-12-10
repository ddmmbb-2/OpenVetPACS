# alpha.7.4：訪客網址及取片代號

## 更新
備份後覆蓋 Web 程式，保留原 config.local.php、OpenVet-PACS-data、dcmtk、service 已安裝檔案與 public/ohif/ohif1.03_min.js。不須變更 SQLite schema、重新啟動 Windows Service 或 Apache（若 PHP OPcache 不驗證時間戳記，依既有部署方式刷新）。原 QR Code 不變，重新掃描交換新版 Cookie；舊的已跳轉數字路徑拒絕存取。舊預覽 QR 仍只有預覽權限。

## 設計
- QR 仍採 256-bit 隨機憑證，SQLite 僅存 SHA-256。HTTPS POST 交換 HttpOnly / Secure / SameSite=Strict Cookie。
- 分享路由 handle 為以分享 token 為密鑰、用途分離的 HMAC-SHA256 128-bit 截斷值；不得把 handle 當授權憑證。
- Study/Series/SOP 與 Frame of Reference UID 在訪客 metadata/QIDO 轉換為各分享獨立的 2.25.<128-bit 十進位數字> 代號，保留舊 OHIF 所需的數字 UID 格式。WADO 對授權範圍內的候選 UID 進行伺服器端核對，解析到真實 UID，並驗證序列、影像關聯後才讀取正式檔案。原始 UID 請求、不同分享的代號與錯誤序列均拒絕。舊 PNG 預覽亦使用實例代號。
- 代號為不可逆的 HMAC，不是可逆加密，不是 DICOM 去識別化。每次請求仍需核對 QR 憑證、分享期限、撤銷、權限與資料範圍。重新授權與重新整理不需新增資料表。
- 訪客 ZIP 使用 OpenVet-DICOM.zip、image-00001.dcm 等檔名。DICOM 原始位元組完全不修改，原始 UID/姓名/病歷等可能仍存在於 DICOM 內容及 OHIF 讀取後的資訊面板；不能承諾授權訪客無法看到原始 UID。沒有對外提供實際磁碟路徑或將 storage 公開。
- 院內 OHIF 路由、metadata、ZIP 命名保持原樣。服務、Worker/Receiver、SQLite schema 不變。
- 如設有反代 URL 白名單，需將舊 guest/viewer.php/<數字 ID>/viewer/<真 UID>、guest/api.php/<數字 ID>/... 改為 guest/viewer.php/<32 小寫十六進位>/viewer/2.25.<十進位>、guest/api.php/<32 小寫十六進位>/...，保留 PATH_INFO；其他 alpha.7.3 的隔離與限流要求仍適用。不要記錄 Cookie 或交換 POST body。

## 驗收
1. 重新掃描 alpha.7.3 QR，無痕視窗查看頁面網址及網路請求；不得出現原始 Study/Series/SOP UID 路由。原始 DICOM 回應內容例外。
2. OHIF 多張切換、窗寬窗位、縮放、測量、重新整理；確認舊版引擎接受代號 metadata 與原始 DICOM 內容並存。此步須實機驗證，發行包不含 OHIF JS。
3. 下載 ZIP，確認原始檔 SHA-256 與院內檔案一致。換一筆分享的 handle/UID、輸入原始 UID 或不帶 Cookie 應失敗；撤銷、到期後的新請求應失敗。
4. 確認院內原本閱片及背景服務仍正常。

本版沒有完成舊版 OHIF 的對外安全審查，正式開放前仍需評估隔離與安全性；不能收回已下載的檔案。
