# OpenVet PACS v0.1.1-alpha.4 — LAN and firewall test

基準：alpha.3 實機通過初始化、三服務安裝及解除安裝。PACS 核心、schema、WinSW、DCMTK 接收程式維持不變。

## 更新

1. 如果服務仍在執行，先以管理員執行原目錄 STOP.bat。不要移動已安裝的目錄。
2. 將 update ZIP 解壓縮覆蓋至原本 alpha.3 根目錄（保留所有第三方工具及資料）。若已解除服務註冊，可直接覆蓋。
3. 管理員執行 INSTALL.bat，使用 HTTP 8080 或自行指定其他未占用的連接埠。
4. 既有 Full SQLite 資料庫自動沿用；全新安裝先於 localhost 網頁初始化。
5. 若 DICOM port 被占用，顯示 PID、程式及可辨識的服務路徑。其他安裝的 PACS Receiver/Worker 僅在精確識別路徑及 ID 並獲同意後停止與改為手動啟動（不解除註冊）。也可改用其他 DICOM port。一般程式不得由本腳本停止。
6. 選擇實際指派給本機且屬 Private/Domain 的 IPv4 網卡。可輸入清單序號或實際 IPv4；0 為 HTTP 僅 localhost。若網卡是 Public，請先自行確認是可信的院內網路，再從 Windows 設定調整網路設定檔。腳本不會自動變更網路設定檔。
7. 確認是否新增/更新 Windows Firewall 規則，Y 才會新增。N 不新增；如果有舊規則，再詢問是否移除。若選 0，不新增規則。Receiver 的現有 wildcard listener 不變，選 0 並不代表 DICOM 只能 localhost。
8. Worker / Receiver 心跳及本機 C-ECHO 通過後，安裝程式設定 Apache LAN 監聽並驗證主機上的 HTTP 測試。應出現 INSTALL PASS。

## 防火牆及網路

* Apache Listen 127.0.0.1 加上選定 IPv4；public/ 僅允許本機與選定 IPv4 的 CIDR。資料、程式私有目錄仍不公開。
* 防火牆規則名稱為 OpenVetPACS-<path hash>-HTTP / DICOM，使用 PersistentStore，驗證所有權後才更新或移除。規則限制為 TCP 實際 port、Apache/storescp 的執行檔路徑、所選本機 IPv4、所選遠端 CIDR、Domain/Private，禁止 edge traversal。
* 選擇固定 IP 或 DHCP reservation；若 IP、網段、Port 或執行路徑改變，請停止服務、在原目錄重跑 INSTALL 更新配置。IP 在開機尚未可用時可能造成 Apache 啟動失敗；須實機驗收。
* DICOM 的 IP 設定只是顯示提示，不限制 storescp 監聽。既有防火牆規則或群組原則可能另行允許／阻擋，新增 allow 規則不代表保證隔離或連通。無自動對外 HTTPS、路由器修改或公網開放；HTTP 未加密，DIMSE 不具 TLS，僅限可信院內網路。異網段環境須由管理者另外評估設定。
* LAN IP 的 HTTP 同一埠若被其他程式使用，會顯示占用資訊並要求重跑 INSTALL 選其他 HTTP port。
* 若開放 LAN 驗證失敗，嘗試恢復 localhost Apache，停止本套背景服務並將其改 Manual，清除本次新增的防火牆規則。資料保留；已經使用者確認的 DICOM port、舊服務停止操作不自動回復。
* STATUS 顯示監聽設定及本套防火牆規則。UNINSTALL 可選擇移除本套規則，保留原始資料、設定、ACL、其他服務和其他防火牆規則。
* Apache 服務名稱仍固定為 OpenVetPACS-Apache；如果屬另一個 Full 安裝目錄，請由原目錄解除安裝，不自動接管。

## Windows 驗收（本版尚未執行）

- 既有資料保留，localhost 初始化可重用。
- 選定正確區網 IPv4，建立兩個規則，確認實際 port 與網段。
- 另一台同網段電腦開啟安裝程式印出的 LAN HTTP 網址；登入並確認影像可讀。
- 從另一台電腦以 DICOM 工具 C-ECHO 並送測試影像；確認入庫。
- 故意占用 HTTP/DICOM port，測試替代 port；舊服務先確認才停止。
- 重跑 INSTALL 無重複規則；STOP/START/RESTART 正常。
- UNINSTALL 選 Y 移除規則，或 N 保留；資料、其他規則及舊服務不變。
- 重開機三服務自動啟動；檢查靜態 IP 或 DHCP reservation。
