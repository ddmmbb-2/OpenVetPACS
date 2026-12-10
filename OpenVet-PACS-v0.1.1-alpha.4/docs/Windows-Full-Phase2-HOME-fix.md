# alpha.2.2 Phase 2 PowerShell hotfix

Extract into the existing alpha.2 installation directory (overwrite). Run INSTALL.bat as administrator using the same port. No uninstall required. This patch includes alpha.2.1 ACL fixes. The PACS entry HTTP response variable no longer collides with PowerShell's read-only $HOME automatic variable. The existing HTTP checks and failure handling remain unchanged. No change to data or permissions beyond alpha.2.1. Windows execution not tested in build environment.
