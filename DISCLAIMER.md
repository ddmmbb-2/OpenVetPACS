# 免責聲明 / Disclaimer

## 專案定位

OpenVet PACS 是免費、開源的本地端 DICOM 影像管理系統。目前為 Alpha 開發測試版本，供開發、評估及受控環境測試使用。

本專案未宣稱取得任何醫療器材認證、主管機關核准或正式臨床診斷用途資格。不得將本軟體的功能、影像顯示結果或測試通過紀錄視為相關認證或臨床適用性的證明。

## 臨床使用與系統驗證

部署者及使用機構應自行評估預定用途、相關法規、影像品質、資料完整性、臨床工作流程、設備相容性、存取控制及系統可靠性。在未完成必要的驗證及取得適用的法定許可（如有需要）前，不應將本版本用於正式臨床診斷或作為唯一的臨床影像儲存系統。

本軟體不提供醫療診斷或治療建議，不能取代合格醫療專業人員的判斷。

## 資料保護與備份

部署者及使用機構應依實際情況與適用法律建立適當的資訊安全措施、個人資料保護、存取控制、日誌管理、網路隔離、加密傳輸、獨立備份及災難復原程序，並定期驗證備份可還原性。

目前正式備份還原、索引對帳、長期運行及完整安全驗收仍有待完善。請保留原有 PACS 與獨立備份，避免僅依賴本系統保存重要影像。

QR Code 分享不等同去識別化；有效分享連結可能讓持有者存取含識別資訊的影像。部署者應確認適當的授權、期限及網路安全設定。不得在公開 Issue 或其他公開場所上傳含個人或病患資料的 DICOM、資料庫、金鑰或未清理的日誌。

## 保證與責任

本專案自行開發的程式碼與文件依 [MIT License](LICENSE) 以現狀（AS IS）提供，不提供明示或默示的保證，包括適售性、特定用途適用性及不侵權等保證。

在適用法律允許的範圍內，作者及著作權人不承擔 MIT License 所述的責任。本聲明不意圖排除或限制依法不得排除或限制的權利、義務及責任，也不修改 MIT License 所授予的權利。

第三方元件另依其各自的授權及免責條款，詳見 [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md)。

## English summary

OpenVet PACS is an alpha-stage open-source DICOM image management system for development, evaluation and controlled testing. No medical device clearance, certification or authorization for clinical diagnosis is claimed. Before clinical use, deploying organizations must evaluate applicable legal requirements, validate the intended use and establish appropriate security, data protection, backup and recovery procedures. Do not rely on this alpha version as the sole clinical image archive.

The original project software is provided AS IS under the MIT License. Nothing in this disclaimer modifies the rights granted by that license or excludes liability that cannot lawfully be excluded. Third-party components remain subject to their own terms.
