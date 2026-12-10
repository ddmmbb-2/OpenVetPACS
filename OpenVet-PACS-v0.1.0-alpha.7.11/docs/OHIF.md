# alpha.6.2 單檔 OHIF 1.03 整合

以 DX/CR 等一般 2D 閱片為主，不開發 CT/MRI 專用閱片、MPR、3D。含 CT/MR 的檢查仍可接收、索引、下載，請使用專用軟體。既有 C-STORE、C-GET、Worker、SQLite schema 不變。

## 部署
- 備份並停止接收、Worker 與監督程序，確認停止後覆蓋新版程式。保留 config.local.php、dcmtk、資料目錄、public/ohif/ohif1.03_min.js。
- 將既有 Conquest OHIF 1.03 單檔放在 public/ohif/ohif1.03_min.js；本包未附該檔，無須 npm/pnpm 或重新編譯。正式散布前確認該檔及第三方依賴授權與版本來源。
- 系統狀態應顯示已找到單檔；登入後從影像查詢點閱片。
- PHP PATH_INFO 須可用：public/ohif/viewer.php/viewer/{StudyUID}、public/dicomweb.php/studies、public/dicomweb.php/wadouri。網站可置於任意子目錄，無固定網域或安裝路徑。無須 mod_rewrite。
- 啟動方式依既有單檔 index.html 的 OHIFViewer.installViewer、servers.dicomWeb、wadouri 組態；另支援 OHIFStandaloneViewer 全域名稱。舊版是否實際遵守 showStudyList 取決於使用的 JS；PACS API 仍每次驗證登入。

## 驗收
1. 先測 DX/CR 檢查，點閱片並核對原始影像、窗寬窗位、方向、測量、縮圖及多張切換。不同壓縮格式、彩色及多影格需實測，不宣稱完整支援。
2. 一般 QIDO/Metadata 仍沿用 alpha.6；單檔 OHIF 專用 `/legacy/studies/{UID}/metadata` 使用 dcmdump 選取 2D 標準欄位，不需要新版 dcm2json bulk 參數。專用端點不是完整 DICOMweb Metadata；不支援 Palette Color 與進階多影格序列。WADO-URI 新增原始 DICOM 串流，檢查三組 UID、檔案 SHA-256、登入權限。未轉碼或修改原始影像。
3. 若閱片失敗，瀏覽器 F12 Network/Console：檢查 JS 200、legacy/studies/{UID}/metadata、wadouri?requestType=WADO&studyUID=...&seriesUID=...&objectUID=...&contentType=application%2Fdicom。未登入應 401。回傳 406 代表不支援要求的轉換或格式。
4. 原 alpha.6 v3 建置腳本已退出本版發行包，既有 200 MB dist 不必上傳，已上傳的也不會被入口引用。新版既不刪除使用者檔案，也不載入外部示範 PACS。

舊版 OHIF 及其依賴並非目前維護版本，僅限受控院內測試；不得直接暴露公網。Legacy JS 可能要求 inline CSS、eval 或 blob workers；閱片頁限定同源網路請求，其他管理頁 CSP 不變。已檢視使用者提供的原版單檔介面，未修改或重新散布 JS；未完成 Windows/DCMTK/瀏覽器驗收。未來對外分享需另行安全審查、更新或隔離閱片引擎，不可直接沿用內部登入邏輯。
