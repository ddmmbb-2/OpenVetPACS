param([switch]$Bundled)
$ErrorActionPreference = 'Stop'
# Run only as a trusted local administrator. Never expose this script over HTTP.
$root = Split-Path -Parent $PSScriptRoot
$wrapper = Join-Path $PSScriptRoot 'WinSW-x64.exe'
$sc = Join-Path $env:SystemRoot 'System32\sc.exe'
function Invoke-Checked([string]$exe, [string[]]$arguments) {
    & $exe @arguments
    if ($LASTEXITCODE -ne 0) { throw "$exe failed: $LASTEXITCODE" }
}
function Xml([string]$s) { [Security.SecurityElement]::Escape($s) }
function Grant-Path([string]$path, [string]$rights) {
    # LocalService (S-1-5-19), independent of Windows display language.
    Invoke-Checked "$env:SystemRoot\System32\icacls.exe" @($path,'/grant',("*S-1-5-19:"+$rights))
}
# PHP on Windows may inspect each ancestor while resolving an absolute path.
# Grant only the ancestor directory itself, never its other children or the volume root.
function Grant-Ancestors([string[]]$paths) {
    $seen = @{}
    foreach ($path in $paths) {
        $parent = [IO.Directory]::GetParent($path)
        while ($null -ne $parent -and $null -ne $parent.Parent) {
            $name = $parent.FullName
            if (-not $seen.ContainsKey($name)) {
                $seen[$name] = $true
            }
            $parent = $parent.Parent
        }
    }
    if ($seen.Count -eq 0) { return }
    Write-Host 'The following directories will receive LocalService RX on this directory only:'
    $seen.Keys | Sort-Object | ForEach-Object { Write-Host "  $_" }
    Write-Host 'This permits listing directory names, but does not grant inherited access to unrelated files.'
    $answer = Read-Host 'Apply these ancestor ACLs? (Y/N; N skips additional grants)'
    if ($answer -notmatch '^[Yy]$') { Write-Host 'Ancestor ACL grants skipped; startup verification may fail.'; return }
    foreach ($name in ($seen.Keys | Sort-Object)) { Grant-Path $name '(RX)' }
}
# Validate local paths before use in a native command or WinSW XML.
function Local-Path([string]$path, [string]$type) {
    $path = $path.Trim().Trim('"')
    if ($path -notmatch '^[A-Za-z]:[\\/]' -or $path -match '[\x00-\x1f"%]') { throw 'Use a local absolute path without percent signs or quotes.' }
    if (-not (Test-Path -LiteralPath $path -PathType $type)) { throw "Path not found: $path" }
    $resolved = (Get-Item -LiteralPath $path).FullName
    if ($resolved -match '[\x00-\x1f"%]') { throw 'Unsupported path characters.' }
    return $resolved
}
$installed = @()
$previousEasyWeb = [Environment]::GetEnvironmentVariable('EASYWEBRS_PHP_DIR','Process')
$previousScanDir = [Environment]::GetEnvironmentVariable('PHP_INI_SCAN_DIR','Process')
try {
    if (-not ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) { throw 'Run as administrator.' }
    if (-not (Test-Path -LiteralPath $wrapper -PathType Leaf)) { throw 'Place the official WinSW 2.12.0 WinSW-x64.exe in this service folder first.' }
    Write-Host 'OpenVet PACS alpha.7.11 - Windows Service setup' -ForegroundColor Cyan
    Write-Host 'Stop old Worker and Receiver first. Use an existing, initialized PACS installation.'
    $candidate = Get-Command php.exe -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
    $default = if ($candidate) { $candidate.Source } else { '' }
    # Prefer the previous installation's PHP when reinstalling this instance.
    $oldXml = Join-Path $PSScriptRoot 'worker.xml'
    if (Test-Path -LiteralPath $oldXml -PathType Leaf) {
        try {
            [xml]$old = Get-Content -LiteralPath $oldXml -Raw -Encoding UTF8
            $oldPhp = [string]$old.service.executable
            if ($oldPhp -and (Test-Path -LiteralPath $oldPhp -PathType Leaf)) { $default = $oldPhp }
        } catch { Write-Host 'Previous service configuration could not be read; enter the PHP path manually.' }
    }
    $php = if ($Bundled) { Join-Path $root 'php\php.exe' } else { Read-Host "PHP CLI full path (php.exe; Enter uses $default)" }
    if (-not $php) { $php = $default }
    $php = Local-Path $php 'Leaf'
    if ([IO.Path]::GetFileName($php) -ine 'php.exe') { throw 'Select php.exe, not php-cgi.exe.' }
    $phpDir = Split-Path -Parent $php
    $ini = @('php-cli.ini','php.ini') | ForEach-Object { Join-Path $phpDir $_ } | Where-Object { Test-Path -LiteralPath $_ -PathType Leaf } | Select-Object -First 1
    if ($Bundled) { $ini=Join-Path $root 'scripts\service-runtime\php.ini' }
    if (-not $ini) { $ini = Read-Host 'No php-cli.ini or php.ini beside php.exe. Enter the full php.ini path' }
    $ini = Local-Path $ini 'Leaf'
    $ext = Join-Path $phpDir 'ext'
    if (-not (Test-Path -LiteralPath $ext -PathType Container)) { $ext = Read-Host 'No ext folder beside php.exe. Enter the full PHP extension directory' }
    $ext = Local-Path $ext 'Container'
    # Process scope only; WinSW receives its own environment below. No registry changes.
    $env:EASYWEBRS_PHP_DIR = $phpDir
    # Isolate additional .ini scanning from other installed PHP versions.
    $scanDir = if ($Bundled) { Join-Path $root 'scripts\service-runtime\empty-ini' } else { Join-Path $phpDir 'conf.d' }
    $env:PHP_INI_SCAN_DIR = $scanDir
    $phpArgs = @('-c',$ini,'-d',('extension_dir='+$ext))
    Write-Host "PHP: $php"
    Write-Host "INI: $ini"
    Write-Host "Extensions: $ext"
    Write-Host "Additional INI directory: $scanDir (optional)"
    $raw = & $php @phpArgs '-f' (Join-Path $root 'core\service-info.php') '--' $ini $ext
    if ($LASTEXITCODE -ne 0) { throw 'PHP service preflight failed. See message above.' }
    $info = ($raw -join "`n") | ConvertFrom-Json
    if ($info.php -ine $php -or $info.ini -ine $ini -or $info.ext -ine $ext) { throw 'PHP preflight returned unexpected runtime paths.' }
    Write-Host "PHP $($info.version): PDO_SQLite and proc_open child preflight passed."
    foreach ($kind in @('worker','receiver')) {
        if (Get-Service -Name $info.$kind -ErrorAction SilentlyContinue) { throw 'Service already installed. Uninstall it using service/uninstall-services.cmd before reinstallation.' }
    }
    Write-Host 'Apache/PHP service accounts (if detectable):'
    Get-CimInstance Win32_Service | Where-Object { $_.Name -match 'Apache|httpd|php' -or $_.PathName -match 'httpd\.exe|php-cgi\.exe' } | Format-Table Name,StartName -AutoSize | Out-Host
    Write-Host 'For WEB start/stop, grant only the actual Apache/PHP process account (not all users).'
    Write-Host 'Examples: NT AUTHORITY\LOCAL SERVICE, NT AUTHORITY\NETWORK SERVICE, COMPUTER\user. LocalSystem needs no delegation.'
    $webAccount = if ($Bundled) { '' } else { Read-Host 'WEB Windows account (Enter = no additional delegation)' }
    $sid = ''
    if ($webAccount) { $sid = ([Security.Principal.NTAccount]::new($webAccount)).Translate([Security.Principal.SecurityIdentifier]).Value }
    # Only the service data directory receives modify permission. Program files receive read/execute.
    Write-Host 'Granting LocalService read/traverse on required ancestor directories only (no child inheritance).'
    if (-not $Bundled) { Grant-Ancestors @($info.root,$info.data,$info.dcmtk,$info.php,$info.ini,$info.ext); Grant-Path $info.root '(OI)(CI)(RX)' }
    else { Grant-Path $PSScriptRoot '(OI)(CI)(RX)' }
    Grant-Path (Split-Path -Parent $info.php) '(OI)(CI)(RX)'
    Grant-Path $info.ini '(R)'
    Grant-Path $info.ext '(OI)(CI)(RX)'
    Grant-Path $info.dcmtk '(OI)(CI)(RX)'
    Grant-Path $info.data '(OI)(CI)(M)'
    # Existing children may have protected ACLs; fail if service cannot access them at runtime.
    $sddl = 'D:(A;;CCDCLCSWRPWPDTLOCRSDRCWDWO;;;SY)(A;;CCDCLCSWRPWPDTLOCRSDRCWDWO;;;BA)(A;;LCRPWP;;;LS)(A;;LC;;;AU)'
    if ($sid -and $sid -notin @('S-1-5-18','S-1-5-19')) { $sddl += "(A;;LCRPWP;;;$sid)" }
    foreach ($kind in @('worker','receiver')) {
        $id = $info.$kind; $base = Join-Path $PSScriptRoot $kind
        $exe = "$base.exe"; Copy-Item -LiteralPath $wrapper -Destination $exe -Force
        $start = '-c "'+$info.ini+'" -d "extension_dir='+$info.ext+'" -f "'+(Join-Path $info.root "core\watch-$kind.php")+'" -- --service'
        $log = Join-Path $info.data 'logs'
        $bundledEnv = if ($Bundled) { '<env name="PATH" value="'+(Xml "$phpDir;$env:SystemRoot\System32;$env:SystemRoot")+'"/><env name="PHPRC" value="'+(Xml (Split-Path -Parent $info.ini))+'"/>' } else { '' }
        $xml = @"
<service>
  <id>$id</id>
  <name>OpenVet PACS $kind ($id)</name>
  <description>Independent OpenVet PACS background service.</description>
  <executable>$(Xml $info.php)</executable>
  <arguments>$(Xml $start)</arguments>
  <workingdirectory>$(Xml $info.root)</workingdirectory>
  $bundledEnv
  <env name="EASYWEBRS_PHP_DIR" value="$(Xml $phpDir)"/>
  <env name="PHP_INI_SCAN_DIR" value="$(Xml $scanDir)"/>
  <startmode>Automatic</startmode>
  <serviceaccount><domain>NT AUTHORITY</domain><user>LocalService</user></serviceaccount>
  <securityDescriptor>$sddl</securityDescriptor>
  <stoptimeout>45 sec</stoptimeout>
  <onfailure action="restart" delay="10 sec"/>
  <onfailure action="restart" delay="30 sec"/>
  <onfailure action="restart" delay="60 sec"/>
  <resetfailure>1 hour</resetfailure>
  <logpath>$(Xml $log)</logpath>
  <log mode="roll-by-size"><sizeThreshold>10240</sizeThreshold><keepFiles>4</keepFiles></log>
</service>
"@
        [IO.File]::WriteAllText("$base.xml",$xml,(New-Object Text.UTF8Encoding($false)))
        Invoke-Checked $exe @('install'); $installed += $kind
        if ($Bundled) { Grant-Path $exe '(RX)'; Grant-Path "$base.xml" '(R)' }
        # Recovery also covers non-crash error exit; explicit stop remains stopped.
        Invoke-Checked $sc @('failureflag',$id,'1')
    }
    $startedAt = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
    foreach ($kind in @('worker','receiver')) { Invoke-Checked $sc @('start',$info.$kind) }
    Write-Host 'Checking actual service child heartbeats...'
    $healthy = @{}
    for ($i = 0; $i -lt 25; $i++) {
        foreach ($kind in @('worker','receiver')) {
            $healthy[$kind] = $false
            try {
                $svc = Get-Service -Name $info.$kind
                $watch = Get-Content -LiteralPath (Join-Path $info.data "$kind-watch.json") -Raw -Encoding UTF8 | ConvertFrom-Json
                $pulse = Get-Content -LiteralPath (Join-Path $info.data "$kind-pulse.json") -Raw -Encoding UTF8 | ConvertFrom-Json
                $now = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
                $ok = $svc.Status -eq 'Running' -and $watch.state -eq 'running' -and $watch.version -eq '0.1.0-alpha.7.11' -and $watch.child_token -and $watch.child_token -eq $pulse.token -and $watch.child_pid -eq $pulse.pid -and $pulse.at -ge $startedAt -and ($now - $pulse.at) -le 15
                if ($kind -eq 'receiver' -and $ok) {
                    $rs = Get-Content -LiteralPath (Join-Path $info.data 'receiver-status.json') -Raw -Encoding UTF8 | ConvertFrom-Json
                    $ok = $rs.state -eq 'running' -and $rs.at -ge $startedAt
                }
                $healthy[$kind] = [bool]$ok
            } catch { }
        }
        if ($healthy['worker'] -and $healthy['receiver']) { break }
        Start-Sleep -Seconds 1
    }
    foreach ($kind in @('worker','receiver')) { Write-Host "$kind heartbeat verified: $($healthy[$kind])" }
    if (-not ($healthy['worker'] -and $healthy['receiver'])) { throw 'Services registered but startup verification failed. See recent logs below; check System Status.' }
    Write-Host 'Both services and initial child heartbeats verified. Test real DICOM reception in PACS.' -ForegroundColor Green
    Write-Host 'No php.ini, global environment, Apache service, firewall, database or DICOM settings were modified.'
} catch {
    Write-Host $_ -ForegroundColor Red
    if ($installed.Count) {
        Write-Host 'Services may remain registered. Use uninstall-services.cmd before reinstalling; no imaging data will be removed.'
        foreach ($kind in $installed) {
            foreach ($name in @("$kind-watch-error.log","$kind-child-stderr.log","$kind.err.log","$kind.wrapper.log")) {
                $path = Join-Path (Join-Path $info.data 'logs') $name
                if (Test-Path -LiteralPath $path -PathType Leaf) { Write-Host "--- $name (last 5 lines; may include earlier runs) ---"; Get-Content -LiteralPath $path -Tail 5 -Encoding UTF8 -ErrorAction SilentlyContinue | Out-Host }
            }
        }
    }
    exit 1
} finally {
    [Environment]::SetEnvironmentVariable('EASYWEBRS_PHP_DIR',$previousEasyWeb,'Process')
    [Environment]::SetEnvironmentVariable('PHP_INI_SCAN_DIR',$previousScanDir,'Process')
}
