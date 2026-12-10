# alpha.7.3：OHIF 分享與原始 DICOM ZIP

> alpha.7.4 已更換訪客路由及 UID，請以 docs/alpha.7.4-sharing.md 為準。

- 只更新 Web 與共用 API 的可選授權檢查。Windows Service、Worker、Receiver 原封不動，無須重新註冊服務或停止 Apache。
- 備份資料庫與設定，覆蓋程式後先登入 PACS，讓既有 share_links 自動新增 allow_dicom 欄位。不重建資料庫。保留 config.local.php、OpenVet-PACS-data、dcmtk、service 已安裝的 XML/EXE、public/ohif/ohif1.03_min.js。
- 確認 Web PHP 啟用 zip（ZipArchive）與 PDO_SQLite、原 OHIF 1.03 JS 存在。新分享不用 dcmj2pnm；舊 PNG 分享仍使用原工具。
- 舊版 QR Code 只授權預覽，維持原權限；重新建立分享並確認原始 DICOM 授權，才可進入 OHIF 及 ZIP。可撤銷舊連結。原期限設定不變。
- 掃描 QR 後以 HTTPS 同源 POST 交換片段中的 token，建立只限 guest 路徑、HttpOnly/Secure/SameSite=Strict 的瀏覽器工作階段 Cookie。原始 token 不出現在 HTTP URL 或伺服器一般存取日誌；請勿記錄請求 body 或 Cookie。每筆分享有獨立 cookie，所有 guest API 重新核對期限、撤銷、設定啟用及 Study UID；不授予院內登入權限。
- QR 進入相同 OHIF 引擎，隱藏檢查清單，頁面頂部有期限與 ZIP 按鈕。ZIP 只包含該檢查已索引的原始 DICOM，沿用原本 2 GiB / 10000 檔限制與檔案雜湊核對。新分享仍限單影格 DX/CR 1–200 張。
- QR 訪客應使用獨立 HTTPS 網域／反向代理，僅允許 public/share.php、share.css、share-guest.js、guest/access.php、guest/viewer.php/<id>/viewer/<uid>、guest/api.php/<id>/...、ohif/ohif1.03_min.js 及確有必要的 OHIF 靜態資源。保留 PATH_INFO，禁止 guest 網域轉送 index.php、dicomweb.php、院內 ohif/viewer.php、share-print.php、非公開目錄與 DIMSE。配置限流及容量／請求逾時，勿記錄 Cookie 或請求內容。share_base 要與訪客實際入口的 HTTPS 網域與路徑一致；Cookie path 以此設定為準。
- OHIF 1.03 為舊版，使用 unsafe-eval/inline；本次沒有完成舊版引擎的安全審查。請在受控環境驗收，正式對外開放前評估隔離與更新，原始 DICOM 含姓名、病歷、私有欄位和內嵌資訊，須取得分享授權。撤銷不能收回先前下載或已載入的副本；已開始的傳輸不保證中途斷開。

## 實機驗收
1. 用舊 QR 確認原 PNG 仍可用，再新建 QR，使用無痕視窗及手機 HTTPS 掃碼，不登入直接進 OHIF；正常窗寬窗位、縮放、切換。
2. 下載 DICOM ZIP，比對院內同一檢查的 ZIP 檔內 UID、數量、原檔 SHA-256；另一筆檢查不可取得。
3. 在另一分頁修改期限或撤銷；訪客 API 與 ZIP 新請求應拒絕，畫面 15 秒內重新檢查。
4. 同時開兩個不同 QR；各自只能讀各自檢查，改網址中 share ID、Study UID、WADO object/series UID 不可越權。訪客不能使用院內查詢或管理 API。
5. 確認既有院內 OHIF 與 Windows Service 不受影響。
