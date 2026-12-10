# OpenVet PACS Phase 1: isolated, loopback-only runtime acceptance. No service or DB changes.
[CmdletBinding()]
param([int]$HttpPort = 0, [switch]$NoBrowser, [switch]$AutoStop)
$ErrorActionPreference = 'Stop'
$root = (Get-Item -LiteralPath (Join-Path $PSScriptRoot '..')).FullName
$runtime = Join-Path $PSScriptRoot 'runtime'
$apache = Join-Path $root 'apache'
$phpDir = Join-Path $root 'php'
$httpd = Join-Path $apache 'bin\httpd.exe'
$php = Join-Path $phpDir 'php.exe'
$ini = Join-Path $runtime 'php.ini'
$conf = Join-Path $runtime 'httpd.conf'
$ext = Join-Path $phpDir 'ext'
$proc = $null
$lock = $null
$oldPath = $env:Path
$oldScan = $env:PHP_INI_SCAN_DIR
$oldPHPRC = $env:PHPRC
$exitCode = 1
function Slash([string]$v) { return $v.Replace('\','/') }
function Write-Utf8([string]$path,[string]$value) { [IO.File]::WriteAllText($path,$value,[Text.UTF8Encoding]::new($false)) }
function Run-Native([string]$exe,[string[]]$arguments) {
    & $exe @arguments
    if ($LASTEXITCODE -ne 0) { throw "Native command failed ($LASTEXITCODE): $exe. See output and runtime logs." }
}
function Verify-Probe($result,[string]$sapi) {
    if (-not $result.ok -or $result.sapi -ne $sapi -or $result.version -notmatch '^8\.5\.' -or (Slash $result.ini) -ine (Slash $ini) -or (Slash $result.ext) -ine (Slash $ext) -or -not $result.sqlite -or -not $result.zip -or -not $result.child) { throw "Unexpected runtime probe: $($result | ConvertTo-Json -Compress)" }
}
function Assert-X64([string]$file) {
    $stream = [IO.File]::OpenRead($file)
    $reader = [IO.BinaryReader]::new($stream)
    try {
        if ($reader.ReadUInt16() -ne 0x5a4d) { throw "Not a PE binary: $file" }
        $stream.Position = 0x3c
        $stream.Position = $reader.ReadUInt32()
        if ($reader.ReadUInt32() -ne 0x4550 -or $reader.ReadUInt16() -ne 0x8664) { throw "Not an x64 PE binary: $file" }
    } finally { $reader.Dispose(); $stream.Dispose() }
}
function Assert-Closed([int]$port) {
    $listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback,$port)
    try { $listener.Start() } catch { throw "Loopback TCP port $port unavailable. Choose another port; existing services are not stopped." } finally { $listener.Stop() }
}
try {
    if (-not [Environment]::Is64BitOperatingSystem -or -not [Environment]::Is64BitProcess) { throw 'Windows x64 and 64-bit PowerShell required.' }
    if ($root -notmatch '^[A-Za-z]:\\' -or $root -match '[\x00-\x1f"%$#;]') { throw 'Use a local drive path without quotes, percent, dollar, hash, semicolon or control characters.' }
    if ($root -match '[^\x20-\x7e]') { Write-Warning 'Non-ASCII installation path: Windows Apache/PHP compatibility requires verification.' }
    Write-Host 'OpenVet PACS v0.1.1-alpha.1 - Phase 1 runtime test' -ForegroundColor Cyan
    Write-Host "Root: $root"
    $required = @('apache\bin\httpd.exe','apache\modules\mod_authz_core.so','apache\modules\mod_authz_host.so','apache\modules\mod_dir.so','apache\modules\mod_mime.so','apache\modules\mod_alias.so','apache\conf\mime.types','php\php.exe','php\php8ts.dll','php\php8apache2_4.dll','php\ext\php_pdo_sqlite.dll','php\ext\php_sqlite3.dll','php\ext\php_zip.dll','public\index.php','core\service-php-probe.php')
    $missing = @($required | Where-Object { -not (Test-Path -LiteralPath (Join-Path $root $_) -PathType Leaf) })
    if ($missing.Count) { throw ("Missing files:`n  " + ($missing -join "`n  ") + "`nSee docs/Windows-Full-Phase1.md") }
    foreach ($binary in @($httpd,$php,(Join-Path $phpDir 'php8ts.dll'),(Join-Path $phpDir 'php8apache2_4.dll'))) { Assert-X64 $binary }
    $vc = Get-ItemProperty -LiteralPath 'HKLM:\SOFTWARE\Microsoft\VisualStudio\14.0\VC\Runtimes\x64' -ErrorAction SilentlyContinue
    if ($vc -and $vc.Installed -eq 1) { Write-Host "VC++ x64 runtime: $($vc.Version)" } else { Write-Warning 'VC++ x64 registry entry not found. Native binary checks below determine actual availability.' }
    if ($HttpPort -eq 0) { $answer = Read-Host 'HTTP port [8080]'; if (-not $answer) { $HttpPort = 8080 } elseif (-not [int]::TryParse($answer,[ref]$HttpPort)) { throw 'Invalid port.' } }
    if ($HttpPort -lt 1024 -or $HttpPort -gt 65535) { throw 'Choose a port between 1024 and 65535 for the test.' }
    Assert-Closed $HttpPort
    New-Item -ItemType Directory -Force -Path $runtime | Out-Null
    $lock = [IO.File]::Open((Join-Path $runtime 'test.lock'),[IO.FileMode]::OpenOrCreate,[IO.FileAccess]::ReadWrite,[IO.FileShare]::None)
    $pidFile = Join-Path $runtime 'httpd.pid'
    if (Test-Path -LiteralPath $pidFile) {
        $oldPid = (Get-Content -LiteralPath $pidFile -Raw).Trim()
        if ($oldPid -match '^\d+$' -and (Get-Process -Id ([int]$oldPid) -ErrorAction SilentlyContinue)) { throw "Prior test PID $oldPid is still present. Check it manually; no process will be stopped." }
        Remove-Item -LiteralPath $pidFile
    }
    foreach ($folder in @('logs','tmp','sessions','empty-ini')) { New-Item -ItemType Directory -Force -Path (Join-Path $runtime $folder) | Out-Null }
    if (Get-ChildItem -LiteralPath (Join-Path $runtime 'empty-ini') -Force | Select-Object -First 1) { throw 'Isolated INI scan directory must be empty.' }
    $env:Path = "$phpDir;$apache\bin;$env:SystemRoot\System32;$env:SystemRoot"
    $env:PHP_INI_SCAN_DIR = Join-Path $runtime 'empty-ini'
    $env:PHPRC = $runtime
    $r = Slash $root; $a = Slash $apache; $p = Slash $phpDir; $t = Slash $runtime
    $iniText = @"
; Generated by OpenVet PACS Phase 1. Do not use with other PHP installations.
[PHP]
engine=On
extension_dir="$p/ext"
extension=pdo_sqlite
extension=sqlite3
extension=zip
date.timezone=Asia/Taipei
display_errors=Off
display_startup_errors=Off
log_errors=On
error_log="$t/logs/php-error.log"
expose_php=Off
memory_limit=512M
max_execution_time=120
upload_max_filesize=256M
post_max_size=260M
sys_temp_dir="$t/tmp"
upload_tmp_dir="$t/tmp"
session.save_path="$t/sessions"
session.use_strict_mode=1
session.cookie_httponly=1
"@
    Write-Utf8 $ini $iniText
    $sqliteLoad = ''
    if (Test-Path -LiteralPath (Join-Path $phpDir 'libsqlite3.dll')) { $sqliteLoad = "LoadFile `"$p/libsqlite3.dll`"" }
    # On common Windows builds log_config is built in. Load it only if it is not static.
    $apacheVersion = (& $httpd -v | Out-String)
    if ($LASTEXITCODE -ne 0 -or $apacheVersion -notmatch 'Apache/2\.4\.') { throw 'Apache 2.4 required. If it cannot launch, check VC++ x64 runtime and bundled DLLs.' }
    Write-Host ($apacheVersion.Trim())
    $static = (& $httpd -l 2>&1 | Out-String)
    if ($LASTEXITCODE -ne 0) { throw 'Apache cannot execute. Check VC++ x64 runtime and bundled DLLs.' }
    $logLoad = if ($static -match 'mod_log_config\.c') { '' } else { 'LoadModule log_config_module modules/mod_log_config.so' }
    $confText = @"
# Generated by OpenVet PACS Phase 1; loopback only; not a production service config.
ServerRoot "$a"
Listen 127.0.0.1:$HttpPort
ServerName 127.0.0.1:$HttpPort
PidFile "$t/httpd.pid"
ErrorLog "$t/logs/apache-error.log"
LogLevel warn
ServerTokens Prod
ServerSignature Off
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule dir_module modules/mod_dir.so
LoadModule mime_module modules/mod_mime.so
LoadModule alias_module modules/mod_alias.so
$logLoad
LoadFile "$p/php8ts.dll"
$sqliteLoad
LoadModule php_module "$p/php8apache2_4.dll"
PHPIniDir "$t"
TypesConfig "$a/conf/mime.types"
DirectoryIndex index.php
DocumentRoot "$r/public"
<Directory />
    AllowOverride None
    Require all denied
</Directory>
<Directory "$r/public">
    Options -Indexes
    AllowOverride AuthConfig FileInfo Options=Indexes
    Require local
</Directory>
<FilesMatch "^\.">
    Require all denied
</FilesMatch>
<FilesMatch "\.php$">
    SetHandler application/x-httpd-php
</FilesMatch>
Alias /__openvet_runtime_probe.php "$r/scripts/runtime-probe.php"
<Directory "$r/scripts">
    Options -Indexes
    AllowOverride None
    Require all denied
    <Files "runtime-probe.php">
        Require local
    </Files>
</Directory>
LogFormat "%h %l %u %t \"%r\" %>s %b" combined
CustomLog "$t/logs/apache-access.log" combined
"@
    Write-Utf8 $conf $confText
    Write-Host '[1/4] PHP CLI and isolated INI / SQLite / ZIP / child process'
    $raw = & $php -c $ini -d "extension_dir=$ext" -f (Join-Path $PSScriptRoot 'runtime-probe.php')
    if ($LASTEXITCODE -ne 0) { throw "PHP probe failed: $raw. Check runtime/logs/php-error.log and Visual C++ x64 runtime." }
    Verify-Probe ($raw | ConvertFrom-Json) 'cli'
    Write-Host '[2/4] Apache configuration and PHP module'
    Run-Native $httpd @('-d',$apache,'-f',$conf,'-t')
    Write-Host '[3/4] Launch temporary Apache and verify HTTP PHP'
    $proc = Start-Process -FilePath $httpd -ArgumentList ('-d "'+$apache+'" -f "'+$conf+'"') -WorkingDirectory $apache -PassThru -WindowStyle Hidden
    $url = "http://127.0.0.1:$HttpPort"
    $web = $null
    $deadline = [DateTime]::UtcNow.AddSeconds(35)
    while ([DateTime]::UtcNow -lt $deadline) {
        $proc.Refresh(); if ($proc.HasExited) { throw 'Apache exited; see runtime/logs/apache-error.log.' }
        try { $web = Invoke-RestMethod -Uri "$url/__openvet_runtime_probe.php" -TimeoutSec 20; break } catch { Start-Sleep -Milliseconds 500 }
    }
    if (-not $web) { throw 'HTTP runtime probe failed; check Apache/PHP logs.' }
    Verify-Probe $web 'apache2handler'
    $proc.Refresh(); if ($proc.HasExited) { throw 'Apache test process exited unexpectedly.' }
    if (-not (Test-Path -LiteralPath (Join-Path $runtime 'httpd.pid'))) { throw 'Missing Apache instance PID file.' }
    $apachePid = (Get-Content -LiteralPath (Join-Path $runtime 'httpd.pid') -Raw).Trim()
    if ($apachePid -ne [string]$proc.Id) { throw 'Unexpected Apache PID; refusing to accept another instance.' }
    Write-Host '[4/4] Check public/private boundary'
    $css = Invoke-WebRequest -UseBasicParsing -Uri "$url/style.css" -TimeoutSec 5
    if ([int]$css.StatusCode -ne 200 -or $css.Headers['Content-Type'] -notmatch 'text/css') { throw 'Public CSS / MIME test failed.' }
    foreach ($path in @('/app/bootstrap.php','/core/service-info.php','/scripts/test-runtime.ps1','/php/php.exe','/apache/conf/httpd.conf','/OpenVet-PACS-data/pacs.sqlite','/config.local.php','/.htaccess')) {
        try { $response = Invoke-WebRequest -UseBasicParsing -Uri "$url$path" -TimeoutSec 5; throw "Unexpected public HTTP response $($response.StatusCode): $path" }
        catch { if (-not $_.Exception.Response -or [int]$_.Exception.Response.StatusCode -notin @(403,404)) { throw } }
    }
    Write-Host 'PASS: PHP CLI + Apache PHP + SQLite + ZIP + session + PHP child + HTTP boundary.' -ForegroundColor Green
    Write-Host "PHP $($web.version) / $($web.sapi) / $url"
    Write-Host 'No services, firewall rules or PACS database were changed.'
    if (-not $AutoStop) {
        Write-Host 'The browser opens the existing PACS page for inspection. Do not submit the initialization form during Phase 1.'
        if (-not $NoBrowser) { Start-Process "$url/" }
        [void](Read-Host 'Press Enter to stop the temporary Apache instance')
    }
    $exitCode = 0
} catch {
    Write-Host "FAILED: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host "Diagnostic logs: $runtime\logs"
} finally {
    if ($proc) {
        $proc.Refresh()
        if (-not $proc.HasExited) {
            # Only terminate the test process tree we launched, never all httpd.exe processes.
            & "$env:SystemRoot\System32\taskkill.exe" /PID $proc.Id /T /F | Out-Host
            if ($LASTEXITCODE -ne 0 -and -not $proc.HasExited) { Write-Warning "Could not stop test Apache PID $($proc.Id). Stop this exact instance manually."; $exitCode=1 }
        }
        $proc.Refresh()
        if ($proc.HasExited -and (Test-Path -LiteralPath (Join-Path $runtime 'httpd.pid'))) {
            $ownedPid = (Get-Content -LiteralPath (Join-Path $runtime 'httpd.pid') -Raw).Trim()
            if ($ownedPid -eq [string]$proc.Id) { Remove-Item -LiteralPath (Join-Path $runtime 'httpd.pid') -ErrorAction SilentlyContinue }
        }
        $proc.Dispose()
    }
    if ($lock) { $lock.Dispose() }
    $env:Path = $oldPath; $env:PHP_INI_SCAN_DIR = $oldScan; $env:PHPRC = $oldPHPRC
}
exit $exitCode
