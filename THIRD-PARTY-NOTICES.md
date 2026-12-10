# Third-Party Notices / 第三方授權聲明

## 授權範圍

OpenVet PACS 自行開發且有權授權的程式碼與文件採用 [MIT License](LICENSE)。第三方程式、函式庫、二進位檔案、字型、資料及其他資源仍依原權利人所指定的授權條款使用及散布，並不因收錄於本專案或完整部署 ZIP 而改採 MIT。

以下為目前已知主要元件及上游授權資訊，供查閱與發行檢查使用。此清單不是完整的軟體物料清單（SBOM），亦非對特定發行包所有二進位檔案的授權合規認證。各實際散布版本隨附的授權、著作權及 NOTICE 文件優先。

## 主要第三方元件

| 元件 | 主要授權（以實際版本為準） | 上游資訊 |
| --- | --- | --- |
| Apache HTTP Server | Apache License 2.0 | [授權](https://www.apache.org/licenses/LICENSE-2.0) · [Apache HTTP Server](https://httpd.apache.org/) · [Windows binaries](https://www.apachelounge.com/) |
| PHP 8.5 | PHP License 3.01；部分模組與相依元件另有授權 | [PHP 授權](https://www.php.net/license/) |
| SQLite | Public Domain（SQLite 核心） | [Copyright](https://www.sqlite.org/copyright.html) |
| DCMTK | BSD 類型授權及個別元件條款 | [上游 COPYRIGHT](https://github.com/DCMTK/dcmtk/blob/master/COPYRIGHT) |
| GDCM | BSD 類型授權及個別元件條款 | [GDCM](https://github.com/malaterre/GDCM) |
| OHIF Viewer | 上游主要採 MIT；須核對實際舊版及其相依元件 | [OHIF](https://github.com/OHIF/Viewers) · [Conquest 單檔來源](https://github.com/marcelvanherk/Conquest-DICOM-Server/blob/master/webserver/htdocs/app/ohif/ohif1.03_min.js) |
| WinSW 2.12.0 | MIT；相依元件依各自條款 | [WinSW v2.12.0](https://github.com/winsw/winsw/tree/v2.12.0) |
| QR Code 相關函式庫 | MIT 等原有授權 | [專案內附授權文件](OpenVet-PACS-v0.1.1-alpha.4/docs/licenses/) |

OHIF 1.03 單檔來源為 Conquest-DICOM-Server 專案所提供的整合版本。其壓縮 JavaScript 中可能包含其他函式庫；OHIF 上游的 MIT 授權不能代替該整合版本及全部相依元件的授權核對。

Windows 上必要的 Microsoft Visual C++ Redistributable 等元件另依 Microsoft 條款使用及散布；如未隨包提供，請從官方來源安裝。

## 散布及重新打包

發行或重新散布 OpenVet PACS（包括商業散布）時：

- 保留本專案 MIT License 及著作權聲明。
- 保留實際散布的第三方元件原始 LICENSE、COPYRIGHT、NOTICE、著作權及其他必要聲明，包含附帶 DLL 與壓縮 JS 內的相依元件。
- 依各元件的授權履行必要的原始碼提供、修改標示、再散布條件及其他義務（如適用）。
- 本文件的連結與摘要不能代替上游授權要求隨散布物提供的完整授權文件。

## 發行包核對狀態

v0.1.1-alpha.4 完整部署包所含第三方元件的精確版本、相依 DLL、OHIF 單檔內的依賴及隨包授權文件尚未完成逐項核對。後續重新打包時應依實際檔案建立完整清單，補齊缺少的授權及聲明後再散布。既有第三方授權文件不得移除。
