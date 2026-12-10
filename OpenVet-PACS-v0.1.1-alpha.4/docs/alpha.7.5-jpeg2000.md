# alpha.7.5 — JPEG 2000 Lossless 初次實機驗收

## 升級（保留原有資料庫）

1. 暫停影像設備傳送與遠端匯入。正常停止 Receiver 與 Worker，確認兩個 Windows Service 及其子程序已停止。
2. 備份整個資料目錄及 config.local.php（SQLite 與 storage 必須一致；停止 Apache 或確認無 WEB 寫入）。保留舊版程式以供回復。不要刪除資料庫或重新初始化。
3. 將本 ZIP 內專案內容覆蓋到既有專案根目錄，勿另建立一個 PACS。保留 config.local.php、OpenVet-PACS-data/ 或自訂資料目錄、dcmtk/、service/ 現有 WinSW EXE/XML、public/ohif/ohif1.03_min.js。新增 gdcm/。不需重新安裝 Windows Service。
4. 將可信 Windows x64 GDCM 發行版的 gdcmconv.exe 及相依 DLL 放到 gdcm/bin/；確認 dcmtk/bin/dcmconv.exe 同樣存在。不要只複製 EXE 若它需要 DLL。上游：https://sourceforge.net/projects/gdcm/files/ 。本包不附第三方二進位。系統狀態只檢查檔案存在，不代表 DLL、編碼器可用。
5. 啟動 Worker 與 Receiver。管理員登入，確認「影像壓縮」頁及壓縮心跳。SQLite 會增量建立 compression_records，不改動既有 instances schema。壓縮預設停用。
6. 先使用測試影像及備份環境。選 JPEG 2000 Lossless Only、OHIF 直接提供壓縮 DICOM，儲存設定。新收件才會自動排入壓縮佇列。

## 儲存與驗證

新影像先以原格式正常入庫並提交索引，原始收件暫存依既有機制安全清理。獨立壓縮子程序再處理已索引原檔，避免阻塞 DIMSE 及收件掃描；同時只轉碼一張。只處理未壓縮 Explicit/Implicit VR Little Endian、單影格單色 DX/CR（8 或 16 bits），單檔最大 256 MiB，其他影像保留原始格式。

- gdcmconv --j2k 輸出新檔，禁止有損參數。輸出必須為 1.2.840.10008.1.2.4.90、UID 與必要 Metadata 一致，且檔案變小。
- gdcmconv --raw --explicit 重新解壓；DCMTK dcmconv +fo -F +te -g +e 對原檔與解壓後檔案正規化為 Explicit VR Little Endian 資料集，排除 File Meta、group length、padding 等編碼差異，含像素、私有欄位、序列等內容做 SHA-256 完整比對。這是保守驗證，某些合法轉碼仍可能因 Metadata 或填充差異而不接受；保留原檔而不放寬驗證。
- 成功才安全發布新 SHA-256 路徑，短 SQLite 交易更新 instances 及 compression_records。舊檔在確認新索引及檔案後、沒有 WEB 影像讀取鎖時清除。待清除狀態持久化，程序重啟可繼續。Windows 鎖檔會延後清理。
- 缺工具、逾時、壓縮失敗、資料不一致或空間不足，不影響已入庫影像。失敗可由管理頁重試。中斷的 running 工作於下次啟動重新排隊。
- 原始 SHA 與正式 SHA 都能辨識重送。經本系統壓縮後，若未壓縮來源只是 File Meta 等差異，可再以完整正規化資料集核對。其他來源的不同壓縮表示若無法證明相同，仍隔離，絕不僅憑 UID 判斷。
- 如在新檔發布與 SQLite 提交之間硬性斷電，可能留下未索引的壓縮副本；中斷亦可能留下私有 work/jpeg2000/ 暫存。完整孤兒檔對帳仍留待 alpha.8，禁止直接批量刪除 storage。
- 統計歷史影像以既有容量作基準，不等於從舊 PACS 取得的真實原始容量。節省容量以索引計算，待清除原檔另列。

## 測試清單

- [ ] GDCM CLI 及 dcmconv 可啟動、相依 DLL 正常；必要時執行 gdcmconv --version。
- [ ] 管理員開啟壓縮、一般使用者不能修改設定。
- [ ] 新的未壓縮單影格 X-RAY 傳入，原始影像先可查詢，稍後狀態 done；確認 Transfer Syntax .90、原始／正式容量及清理狀態。
- [ ] 遠端 C-GET 匯入另一筆新檢查，同樣自動壓縮。關閉瀏覽器後仍可完成。
- [ ] 重送相同 SOP 與內容，不增加影像或隔離紀錄；真正不同內容仍隔離。
- [ ] 比對原始及正式 DICOM 解碼像素、窗寬窗位、反相、量測、方向與中文欄位；使用獨立閱片工具交叉驗證。
- [ ] 院內 OHIF 及 QR 分享 OHIF 均可開啟；原本分享期限及撤銷正常。若直接解碼不支援，切換管理頁「伺服器按需無損解壓」，重新載入閱片；此模式僅適用經本系統驗證的壓縮影像，依 WEB 並發與逾時設定驗收。ZIP 保留正式儲存壓縮格式；不更動分享 UID 代號。
- [ ] 停止 Worker／重啟時保留原檔或已驗證的新檔，不出現缺檔。移走 gdcmconv 後仍可接收；恢復工具後可重試失敗影像。
- [ ] 關閉壓縮後新影像保留原格式；已壓縮影像不回溯解壓，故須保留 GDCM 以供相容閱片。
- [ ] 歷史影像不受影響。本版未包含歷史批次壓縮。

可額外以實際 PHP CLI 在已設定的測試專案執行 `php tests/jpeg2000-sample.php "C:\\path\\sample.dcm"`。此測試只在私有 work 下建立副本，不變動正式影像或索引；輸出 done、bytes、canonical_sha 或失敗原因。

## 回復注意

如未啟用過壓縮，可停止服務後回復舊版程式；如已有壓縮成功，回復舊版程式不會自動解壓，亦失去原始 SHA 去重及相容閱片功能。應優先關閉壓縮保留新版，必要時用完整一致的升級前備份回復（先備份升級後新收件，避免遺失）。

本版為開發測試包，不是已完成臨床驗收的發行版。開發環境缺少 GDCM、DCMTK、PHP PDO_SQLite 及 Windows/OHIF，真實像素往返、服務 ACL、斷電復原、QR 閱片均需實機驗收。
