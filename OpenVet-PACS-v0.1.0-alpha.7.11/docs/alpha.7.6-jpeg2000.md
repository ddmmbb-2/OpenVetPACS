# alpha.7.6 單影格影像壓縮修正

實機回報兩張 11.12 MiB 影像壓縮失敗：必要 Metadata 不一致：0028,0008。原始影像維持入庫。推測 GDCM 省略或正規化單影格 Number of Frames；尚未取得該兩張 DICOM 的轉碼前後內容，不能確認實際欄位值。

修正：傳統 CR、DX For Presentation、DX For Processing SOP Class 的單影格，允許缺省與合法 IS 數值 1 等效。其他 SOP Class 不使用此例外。完整資料集比較仍優先採原有 SHA-256；需要單影格例外時，僅略過頂層 (0028,0008) IS=1 元素，其餘正規化資料集 bytes 全部納入 SHA-256，包含 Pixel Data、私有資料、序列內部欄位。遇到不支援 VR、未定長度或不完整資料，保守拒絕替換。新雜湊使用 sf1: 前綴，兼容 alpha.7.5 無前綴雜湊；去重及按需解壓驗證同步更新。不需 schema migration。

升級：暫停傳輸、停止兩服務，確認背景程序退出；備份資料與設定（避免 WEB 寫入），覆蓋 ZIP 內專案內容，保留 config.local.php、資料目錄、dcmtk/、gdcm/、WinSW 服務檔及 OHIF JS；啟動兩服務。在影像壓縮頁確認設定保持啟用、背景心跳正常，按「重試失敗影像」，原本失敗工作會重新排隊。不必重傳。

驗收：兩張失敗影像應重新處理；若 done，核對 .90 Transfer Syntax、容量、OHIF 原始/壓縮影像顯示與測量；若 failed，提供新錯誤訊息，不清除原始影像。不保證所有影像都能通過完整資料集比對。若出現不同 Metadata 或資料集不一致，不可直接取消驗證。

開發環境測試：59 個 PHP 檔案語法通過；13 組無外部工具 PHP 測試通過，含新增 20 項單影格驗證測試。尚無實機 DICOM、GDCM、DCMTK、Windows 或 PDO_SQLite 驗證環境。仍屬開發測試版。
