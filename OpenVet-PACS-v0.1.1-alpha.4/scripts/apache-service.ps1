# OpenVet PACS v0.1.1-alpha.4: native Apache Windows Service.
[CmdletBinding()]
param([ValidateSet('Install','Start','Stop','Restart','Uninstall','Status','Network')][string]$Action='Install', [int]$HttpPort=0, [switch]$NoBrowser,[switch]$RemovalApproved,[string]$LanIP="",[string]$LanSubnet="")
$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'network-tools.ps1')
$root=(Get-Item -LiteralPath (Join-Path $PSScriptRoot '..')).FullName
$runtime=Join-Path $PSScriptRoot 'service-runtime'
$state=Join-Path $runtime 'state'
$apache=Join-Path $root 'apache'; $phpDir=Join-Path $root 'php'
$httpd=Join-Path $apache 'bin\httpd.exe'; $php=Join-Path $phpDir 'php.exe'
$ini=Join-Path $runtime 'php.ini'; $conf=Join-Path $runtime 'httpd.conf'; $ext=Join-Path $phpDir 'ext'
$name='OpenVetPACS-Apache'; $reg="HKLM:\SYSTEM\CurrentControlSet\Services\$name"
$sc=Join-Path $env:SystemRoot 'System32\sc.exe'; $icacls=Join-Path $env:SystemRoot 'System32\icacls.exe'
$oldPath=$env:Path; $oldScan=$env:PHP_INI_SCAN_DIR; $oldPHPRC=$env:PHPRC
$exitCode=1; $lock=$null; $installTouched=$false; $probeFile=$null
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
    try { $listener.ExclusiveAddressUse=$true; $listener.Start() } catch { throw "Loopback TCP port $port unavailable. Choose another port; existing services are not stopped." } finally { $listener.Stop() }
}

function Get-OwnedService([switch]$AllowIncomplete) {
    $svc=Get-Service -Name $name -ErrorAction SilentlyContinue
    if (-not $svc) {
        if (Test-Path -LiteralPath $reg) { throw 'Service registry entry still exists; it may be pending deletion. Close Services MMC and retry, or reboot.' }
        return $null
    }
    $record=Get-ItemProperty -LiteralPath $reg
    $image=[string]$record.ImagePath
    $pattern='^(?:"'+[regex]::Escape($httpd)+'"|'+[regex]::Escape($httpd)+')\s+-k\s+runservice(?:\s|$)'
    if ($image -notmatch $pattern) { throw "Service name $name belongs to another executable or installation. Refusing to change it. ImagePath: $image" }
    if ([string]$record.OpenVetInstallRoot -ine $root) {
        if (-not $AllowIncomplete -or $record.OpenVetInstallRoot) { throw 'Service ownership marker missing or different. No changes made. Run INSTALL from the original installation directory.' }
        if ((Read-Host 'Same executable but incomplete ownership marker. Adopt this service? [Y/N]') -notmatch '^[Yy]$') { throw 'Adoption cancelled.' }
        New-ItemProperty -LiteralPath $reg -Name OpenVetInstallRoot -PropertyType String -Value $root -Force | Out-Null
    }
    return $svc
}
function Stop-Owned {
    $svc=Get-OwnedService
    if (-not $svc) { Write-Host 'Apache service is not installed.'; return }
    if ($svc.Status -ne 'Stopped') {
        if ($svc.Status -ne 'StopPending') { Stop-Service -Name $name -ErrorAction Stop }
        $svc.WaitForStatus([ServiceProcess.ServiceControllerStatus]::Stopped,[TimeSpan]::FromSeconds(60))
    }
    Write-Host 'Apache service stopped.'
}
function Get-Port {
    $value=(Get-ItemProperty -LiteralPath $reg).OpenVetHttpPort
    if (-not $value -or [int]$value -lt 1024 -or [int]$value -gt 65535) { throw 'Missing or invalid installed HTTP port. Run INSTALL again.' }
    return [int]$value
}
function Set-LocalEnvironment {
    $env:Path="$phpDir;$apache\bin;$env:SystemRoot\System32;$env:SystemRoot"
    $env:PHP_INI_SCAN_DIR=Join-Path $runtime 'empty-ini'
    $env:PHPRC=$runtime
}
function Grant-Local([string]$path,[string]$rights) {
    Run-Native $icacls @($path,'/grant',('*S-1-5-19:'+$rights))
}
function Assert-PlainDirectory([string]$path) {
    $item=Get-Item -LiteralPath $path -Force
    if (-not $item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)) { throw "A normal local directory is required: $path" }
}
function Grant-ServiceAccess {
    $parents=@(); $parent=[IO.Directory]::GetParent($root)
    while ($parent -and $parent.Parent) { $parents+= $parent.FullName; $parent=$parent.Parent }
    if ($parents.Count) {
        Write-Host 'LocalService RX on these ancestor directories only (no child inheritance, no drive root):'
        $parents | ForEach-Object { Write-Host "  $_" }
        if ((Read-Host 'Apply ancestor access? [Y/N; N skips]') -match '^[Yy]$') { foreach($path in $parents) { Grant-Local $path '(RX)' } }
    }
    Grant-Local $root '(RX)'
    # Root RX is non-inheriting: the initialization view needs this individual file.
    $example=Join-Path $root 'config.example.php'
    $exampleItem=Get-Item -LiteralPath $example -Force
    if ($exampleItem.PSIsContainer -or ($exampleItem.Attributes -band [IO.FileAttributes]::ReparsePoint)) { throw "A normal config.example.php file is required: $example" }
    Grant-Local $example '(RX)'
    foreach ($dir in @('apache','php','app','core','public','scripts')) {
        $path=Join-Path $root $dir; Assert-PlainDirectory $path
        Grant-Local $path '(OI)(CI)(RX)'
    }
    # Full mode: write only private data and non-executable configuration.
    $fullConfig=Join-Path $PSScriptRoot 'full-config'
    if (Test-Path -LiteralPath $fullConfig) {
        foreach($dir in @($fullConfig,(Join-Path $root 'OpenVet-PACS-data'))) {
            New-Item -ItemType Directory -Path $dir -Force | Out-Null
            Assert-PlainDirectory $dir; Grant-Local $dir '(OI)(CI)(M)'
        }
        foreach($dir in @('dcmtk','gdcm','service')) { $path=Join-Path $root $dir; Assert-PlainDirectory $path; Grant-Local $path '(OI)(CI)(RX)' }
    }
    # PID, temporary files, sessions and logs are writable.
    Assert-PlainDirectory $state
    Grant-Local $state '(OI)(CI)(M)'
}
function Write-Configuration {
    foreach($dir in @($runtime,$state,(Join-Path $state 'logs'),(Join-Path $state 'tmp'),(Join-Path $state 'sessions'),(Join-Path $runtime 'empty-ini'))) {
        New-Item -ItemType Directory -Force -Path $dir | Out-Null; Assert-PlainDirectory $dir
    }
    if (Get-ChildItem -LiteralPath (Join-Path $runtime 'empty-ini') -Force | Select-Object -First 1) { throw 'Service INI scan directory must be empty.' }
    Set-LocalEnvironment
    $r=Slash $root; $a=Slash $apache; $p=Slash $phpDir; $t=Slash $runtime; $s=Slash $state
    $iniText = @"
; Generated by OpenVet PACS Apache service. Do not use with other PHP installations.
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
error_log="$s/logs/php-error.log"
expose_php=Off
memory_limit=512M
max_execution_time=120
upload_max_filesize=256M
post_max_size=260M
sys_temp_dir="$s/tmp"
upload_tmp_dir="$s/tmp"
session.save_path="$s/sessions"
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
# Generated by OpenVet PACS Phase 2; loopback only.
ServerRoot "$a"
Listen 127.0.0.1:$HttpPort
ServerName 127.0.0.1:$HttpPort
PidFile "$s/httpd.pid"
ErrorLog "$s/logs/apache-error.log"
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
    AllowOverride None
    Require local
</Directory>
<Files "dicomweb.php">
    AcceptPathInfo On
</Files>
<Files "viewer.php">
    AcceptPathInfo On
</Files>
<FilesMatch "^\.">
    Require all denied
</FilesMatch>
<FilesMatch "\.php$">
    SetHandler application/x-httpd-php
</FilesMatch>
LogFormat "%h %l %u %t \"%r\" %>s %b" combined
CustomLog "$s/logs/apache-access.log" combined
"@
    Write-Utf8 $conf $confText
}
function Test-Configuration {
    Set-LocalEnvironment
    $raw=& $php -c $ini -d "extension_dir=$ext" -f (Join-Path $PSScriptRoot 'runtime-probe.php')
    if ($LASTEXITCODE -ne 0) { throw "PHP CLI probe failed: $raw" }
    Verify-Probe ($raw | ConvertFrom-Json) 'cli'
    Run-Native $httpd @('-d',$apache,'-f',$conf,'-t')
}
function Assert-Private([string]$url,[string]$path) {
    try { $result=Invoke-WebRequest -UseBasicParsing -Uri "$url$path" -TimeoutSec 5; throw "Unexpected HTTP $($result.StatusCode): $path" }
    catch { if (-not $_.Exception.Response -or [int]$_.Exception.Response.StatusCode -notin @(403,404)) { throw } }
}
function Start-And-Verify {
    $svc=Get-OwnedService
    if (-not $svc) { throw 'Run INSTALL.bat first.' }
    $port=Get-Port; $url="http://127.0.0.1:$port"
    $info=Get-CimInstance -ClassName Win32_Service -Filter "Name='$name'"
    if ($info.StartName -notmatch '^(?:NT AUTHORITY\\)?Local\s*Service$') { throw "Unexpected service account: $($info.StartName). Run INSTALL again." }
    if ($svc.Status -eq 'Stopped') { Assert-Closed $port; Start-Service -Name $name }
    $svc=Get-OwnedService
    $svc.WaitForStatus([ServiceProcess.ServiceControllerStatus]::Running,[TimeSpan]::FromSeconds(60))
    # Random, localhost-only, token-protected probe. No permanent Alias or public diagnostic.
    $token=[guid]::NewGuid().ToString('N')+[guid]::NewGuid().ToString('N')
    $file='__ovp_service_'+[guid]::NewGuid().ToString('N')+'.php'
    $script:probeFile=Join-Path (Join-Path $root 'public') $file
    $code=@'
<?php
if (($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' || !hash_equals('__TOKEN__', $_SERVER['HTTP_X_OPENVET_PROBE'] ?? '')) { http_response_code(404); exit; }
require dirname(__DIR__).'/scripts/runtime-probe.php';
'@
    try {
        Write-Utf8 $script:probeFile ($code.Replace('__TOKEN__',$token))
        $web=$null; $deadline=[DateTime]::UtcNow.AddSeconds(40)
        while ([DateTime]::UtcNow -lt $deadline) {
            try { $web=Invoke-RestMethod -Uri "$url/$file" -Headers @{'X-OpenVet-Probe'=$token} -TimeoutSec 20; break }
            catch { Start-Sleep -Milliseconds 500 }
        }
        if (-not $web) { throw 'HTTP PHP probe failed. Check service-runtime/state/logs.' }
        Verify-Probe $web 'apache2handler'
        if ((Test-Path -LiteralPath (Join-Path $PSScriptRoot 'full-config')) -and -not $web.private_write) { throw 'Full configuration/data directory write probe failed under LocalService.' }
        $info=Get-CimInstance -ClassName Win32_Service -Filter "Name='$name'"
        $pidFile=Join-Path $state 'httpd.pid'
        if ($info.State -ne 'Running' -or $info.ProcessId -eq 0 -or -not (Test-Path -LiteralPath $pidFile)) { throw 'Service is not running or PID file is missing.' }
        $apachePid=(Get-Content -LiteralPath $pidFile -Raw).Trim()
        if ($apachePid -ne [string]$info.ProcessId) { throw "Apache PID $apachePid does not match SCM PID $($info.ProcessId)." }
        $css=Invoke-WebRequest -UseBasicParsing -Uri "$url/style.css" -TimeoutSec 5
        if ([int]$css.StatusCode -ne 200 -or $css.Headers['Content-Type'] -notmatch 'text/css') { throw 'Public CSS / MIME test failed.' }
        foreach($path in @('/app/bootstrap.php','/core/service-info.php','/scripts/apache-service.ps1','/scripts/service-runtime/php.ini','/php/php.exe','/apache/conf/httpd.conf','/OpenVet-PACS-data/pacs.sqlite','/config.local.php','/scripts/full-config/config.json','/config.example.php','/.htaccess')) { Assert-Private $url $path }
    } finally {
        if ($script:probeFile -and (Test-Path -LiteralPath $script:probeFile)) { Remove-Item -LiteralPath $script:probeFile -Force }
        $script:probeFile=$null
    }
    Assert-Private $url "/$file"
    # Validate the actual PACS entry point, not just the isolated PHP probe.
    try { $pacsPageResponse=Invoke-WebRequest -UseBasicParsing -Uri "$url/" -TimeoutSec 15 }
    catch { throw "PACS entry page failed: $($_.Exception.Message). Check config.example.php read access and service-runtime/state/logs/php-error.log." }
    if ([int]$pacsPageResponse.StatusCode -ne 200 -or [string]$pacsPageResponse.Content -notmatch '(?i)<title>OpenVet PACS') { throw 'PACS entry page did not return the expected HTML.' }
    Write-Host 'PASS: actual PACS entry page and configuration access.' -ForegroundColor Green
    Write-Host "PASS: Apache Windows Service / LocalService / PID $apachePid / PHP $($web.version) / SQLite / ZIP / session / child process / HTTP boundary." -ForegroundColor Green
    Write-Host "HTTP: $url/"
}
try {
    if (-not [Environment]::Is64BitOperatingSystem -or -not [Environment]::Is64BitProcess) { throw 'Windows x64 and 64-bit PowerShell required.' }
    if (-not ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) { throw 'Right-click the BAT and choose Run as administrator.' }
    if ($root -notmatch '^[A-Za-z]:\\' -or $root -match '[\x00-\x1f"%$#;]') { throw 'Use a local drive path without quotes, percent, dollar, hash, semicolon or control characters.' }
    if ($root -match '[^\x20-\x7e]') { Write-Warning 'Non-ASCII path not yet verified on Windows.' }
    Assert-PlainDirectory $root
    # Machine-wide lock prevents two copies competing for the same service name.
    $lock=[Threading.Mutex]::new($false,'Global\OpenVetPACS-Apache-Deploy')
    try { $locked=$lock.WaitOne(0) } catch [Threading.AbandonedMutexException] { $locked=$true }
    if (-not $locked) { throw 'Another OpenVet Apache management operation is running.' }
    Write-Host "OpenVet PACS v0.1.1-alpha.4 - Apache Service / $Action" -ForegroundColor Cyan
    Write-Host "Root: $root"
    switch ($Action) {
        'Install' {
            $svc=Get-OwnedService -AllowIncomplete
            $required=@('apache\bin\httpd.exe','apache\modules\mod_authz_core.so','apache\modules\mod_authz_host.so','apache\modules\mod_dir.so','apache\modules\mod_mime.so','apache\modules\mod_alias.so','apache\conf\mime.types','php\php.exe','php\php8ts.dll','php\php8apache2_4.dll','php\ext\php_pdo_sqlite.dll','php\ext\php_sqlite3.dll','php\ext\php_zip.dll','public\index.php','config.example.php','scripts\runtime-probe.php','core\service-php-probe.php')
            $missing=@($required | Where-Object { -not (Test-Path -LiteralPath (Join-Path $root $_) -PathType Leaf) })
            if ($missing.Count) { throw ('Missing files: '+($missing -join ', ')) }
            foreach($binary in @($httpd,$php,(Join-Path $phpDir 'php8ts.dll'),(Join-Path $phpDir 'php8apache2_4.dll'))) { Assert-X64 $binary }
            $default=8080
            if ($svc) { $saved=(Get-ItemProperty -LiteralPath $reg).OpenVetHttpPort; if ($saved -ge 1024 -and $saved -le 65535) { $default=[int]$saved } }
            if ($HttpPort -eq 0) { $answer=Read-Host "HTTP port [$default]"; if (-not $answer) { $HttpPort=$default } elseif (-not [int]::TryParse($answer,[ref]$HttpPort)) { throw 'Invalid HTTP port.' } }
            if ($HttpPort -lt 1024 -or $HttpPort -gt 65535) { throw 'Choose HTTP port 1024-65535.' }
            if ($svc) { $installTouched=$true; Write-Host 'Existing service in this same directory will be reconfigured (data preserved).'; Stop-Owned }
            $HttpPort=Select-FreeHttpPort $HttpPort
            $installTouched=$true
            Write-Host '[1/4] Generate and validate separate service configuration'
            Write-Configuration
            Test-Configuration
            Write-Host '[2/4] LocalService permissions (private data/config only; no program write grants)'
            Grant-ServiceAccess
            Write-Host '[3/4] Register native Apache service and configure low-privilege account'
            if (-not $svc) {
                Run-Native $httpd @('-d',$apache,'-f',$conf,'-k','install','-n',$name)
                $native=Get-ItemProperty -LiteralPath $reg
                if ([string]$native.ImagePath -notmatch ('^(?:"'+[regex]::Escape($httpd)+'"|'+[regex]::Escape($httpd)+')\s+-k\s+runservice(?:\s|$)')) { throw 'Unexpected native service image path; refusing to configure it.' }
                New-ItemProperty -LiteralPath $reg -Name OpenVetInstallRoot -PropertyType String -Value $root -Force | Out-Null
            }
            [void](Get-OwnedService)
            Run-Native $sc @('config',$name,'start=','demand','obj=','NT AUTHORITY\LocalService')
            if ($svc) { Run-Native $httpd @('-d',$apache,'-f',$conf,'-k','config','-n',$name) }
            New-ItemProperty -LiteralPath $reg -Name OpenVetHttpPort -PropertyType DWord -Value $HttpPort -Force | Out-Null
            $serviceEnv=@("PATH=$env:Path","PHPRC=$runtime","PHP_INI_SCAN_DIR=$env:PHP_INI_SCAN_DIR")
            New-ItemProperty -LiteralPath $reg -Name Environment -PropertyType MultiString -Value ([string[]]$serviceEnv) -Force | Out-Null
            Run-Native $sc @('description',$name,'OpenVet PACS isolated Apache HTTP and PHP service')
            Write-Host '[4/4] Start service and verify actual PHP execution'
            Start-And-Verify
            Run-Native $sc @('failure',$name,'reset=','86400','actions=','restart/5000/restart/15000/none/0')
            Run-Native $sc @('failureflag',$name,'1')
            Run-Native $sc @('config',$name,'start=','auto')
            Write-Host 'INSTALL PASS: automatic startup and recovery configured. Local HTTP runtime ready; full deployment continues.' -ForegroundColor Green
            if (-not $NoBrowser) { Write-Host 'Complete web initialization if prompted.'; try { Start-Process "http://127.0.0.1:$HttpPort/" } catch { Write-Warning 'Could not open browser; open the URL manually.' } }
        }
        'Network' {
            $svc=Get-OwnedService
            if(-not $svc){throw 'Run INSTALL first.'};$svc.Dispose()
            if(-not $LanIP -or -not $LanSubnet){throw 'LAN IP and subnet required.'}
            $candidate=Get-LanCandidates | Where-Object {$_.IP -eq $LanIP -and $_.Category -in @('Private','DomainAuthenticated')} | Select-Object -First 1
            if(-not $candidate -or (Get-IPv4Subnet $candidate.IP $candidate.Prefix) -ne $LanSubnet){throw 'Selected LAN address or network profile changed. Rerun INSTALL.'}
            $port=Get-Port
            $original=[IO.File]::ReadAllText($conf)
            $listen="Listen 127.0.0.1:$port"
            if(([regex]::Matches($original,'(?m)^Listen [^\r\n]+')).Count -ne 1 -or -not $original.Contains($listen) -or -not $original.Contains('    Require local')){throw 'Expected generated localhost configuration; rerun INSTALL.'}
            if(-not (Test-BindPort $port $LanIP)){Show-PortOwners $port;throw "HTTP LAN address $LanIP port $port unavailable. Rerun INSTALL with another HTTP port."}
            $updated=$original.Replace($listen,"$listen`r`nListen ${LanIP}:$port").Replace('    Require local',"    <RequireAny>`r`n        Require local`r`n        Require ip $LanSubnet`r`n    </RequireAny>")
            try {
                Stop-Owned; Write-Utf8 $conf $updated
                Set-LocalEnvironment; Run-Native $httpd @('-d',$apache,'-f',$conf,'-t')
                Start-And-Verify
                $lanUrl="http://${LanIP}:$port"
                $page=Invoke-WebRequest -UseBasicParsing -Uri "$lanUrl/" -TimeoutSec 15
                if([int]$page.StatusCode -ne 200 -or [string]$page.Content -notmatch '(?i)<title>OpenVet PACS'){throw 'LAN HTTP page verification failed.'}
                Assert-Private $lanUrl '/scripts/full-config/config.json';Assert-Private $lanUrl '/OpenVet-PACS-data/pacs.sqlite'
                Write-Host "PASS: LAN HTTP $lanUrl/ (local host test, remote client test still required)." -ForegroundColor Green
            }catch{
                $failure=$_.Exception.Message
                try{Stop-Owned;Write-Utf8 $conf $original;Start-And-Verify}catch{Write-Warning "Could not restore localhost service: $_"}
                throw "LAN configuration failed: $failure"
            }
        }
        'Start' { Start-And-Verify }
        'Stop' { Stop-Owned }
        'Restart' { if (-not (Get-OwnedService)) { throw 'Run INSTALL.bat first.' }; Stop-Owned; Start-And-Verify }
        'Status' {
            $svc=Get-OwnedService
            if (-not $svc) { Write-Host 'Apache service not installed.' }
            else { Get-CimInstance -ClassName Win32_Service -Filter "Name='$name'" | Select-Object Name,State,StartMode,StartName,ProcessId | Format-List; Write-Host "HTTP port: $(Get-Port)"; Write-Host "Config: $conf"; if(Test-Path -LiteralPath $conf){Get-Content -LiteralPath $conf | Where-Object {$_ -match '^Listen ' } | ForEach-Object {Write-Host $_}} }
        }
        'Uninstall' {
            $svc=Get-OwnedService
            if ($svc) {
                if (-not $RemovalApproved -and (Read-Host 'Remove this Apache service only? [Y/N]') -notmatch '^[Yy]$') { throw 'Uninstall cancelled.' }
                Stop-Owned; $svc.Dispose()
                Run-Native $sc @('delete',$name)
                Write-Host 'Apache service removed (or marked for deletion). Files, data, configuration and ACLs preserved.'
            } else { Write-Host 'Apache service already absent.' }
        }
    }
    $exitCode=0
} catch {
    Write-Host "FAILED: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host "Diagnostic logs: $state\logs ; Windows Event Viewer > Application / System"
    if ($installTouched -and $Action -eq 'Install') {
        try { if (Get-OwnedService) { Stop-Owned; Run-Native $sc @('config',$name,'start=','demand'); Write-Warning 'Incomplete installation left stopped/manual. Correct the error and rerun INSTALL.' } } catch { Write-Warning "Could not set incomplete service to manual: $($_.Exception.Message)" }
    }
} finally {
    if ($probeFile -and (Test-Path -LiteralPath $probeFile)) { Remove-Item -LiteralPath $probeFile -Force -ErrorAction SilentlyContinue }
    if ($lock) { if ($locked) { $lock.ReleaseMutex() }; $lock.Dispose() }
    $env:Path=$oldPath; $env:PHP_INI_SCAN_DIR=$oldScan; $env:PHPRC=$oldPHPRC
}
exit $exitCode
