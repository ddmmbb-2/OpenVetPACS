# alpha.2.1 Phase 2 ACL hotfix

Extract directly into the existing alpha.2 installation directory. Run INSTALL.bat as administrator again, keeping the same HTTP port. Confirm ancestor RX access if needed. No need to uninstall or replace Apache/PHP. This update adds only RX on config.example.php and verifies the actual PACS home page before declaring success. It does not enable initialization or change existing database or data permissions.

If the file is actually missing, restore it from the alpha.2 full source ZIP first. If the failure persists, inspect scripts/service-runtime/state/logs/php-error.log and the INSTALL output. Windows execution not tested in the build environment.
