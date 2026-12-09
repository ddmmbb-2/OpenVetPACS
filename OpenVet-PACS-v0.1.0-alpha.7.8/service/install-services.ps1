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
$installed = @()
try {
    if (-not ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) { throw 'Run as administrator.' }
    if (-not (Test-Path -LiteralPath $wrapper -PathType Leaf)) { throw 'Place the official WinSW 2.12.0 WinSW-x64.exe in this service folder first.' }
    Write-Host 'OpenVet PACS alpha.7 - Windows Service setup' -ForegroundColor Cyan
    Write-Host 'Stop old Worker and Receiver first. Use an existing, initialized PACS installation.'
    $candidate = Get-Command php.exe -ErrorAction SilentlyContinue
    $default = if ($candidate) { $candidate.Source } else { '' }
    $php = Read-Host "PHP CLI full path (php.exe; Enter uses $default)"
    if (-not $php) { $php = $default }; $php = $php.Trim('"')
    if (-not $php -or -not (Test-Path -LiteralPath $php -PathType Leaf)) { throw 'PHP CLI not found.' }
    $raw = & $php (Join-Path $root 'core\service-info.php')
    if ($LASTEXITCODE -ne 0) { throw 'PHP service preflight failed. See message above.' }
    $info = ($raw -join "`n") | ConvertFrom-Json
    foreach ($kind in @('worker','receiver')) {
        if (Get-Service -Name $info.$kind -ErrorAction SilentlyContinue) { throw 'Service already installed. Uninstall it using service/uninstall-services.cmd before reinstallation.' }
    }
    Write-Host 'Apache/PHP service accounts (if detectable):'
    Get-CimInstance Win32_Service | Where-Object { $_.Name -match 'Apache|httpd|php' -or $_.PathName -match 'httpd\.exe|php-cgi\.exe' } | Format-Table Name,StartName -AutoSize | Out-Host
    Write-Host 'For WEB start/stop, grant only the actual Apache/PHP process account (not all users).'
    Write-Host 'Examples: NT AUTHORITY\LOCAL SERVICE, NT AUTHORITY\NETWORK SERVICE, COMPUTER\user. LocalSystem needs no delegation.'
    $webAccount = Read-Host 'WEB Windows account (Enter = no additional delegation)'
    $sid = ''
    if ($webAccount) { $sid = ([Security.Principal.NTAccount]::new($webAccount)).Translate([Security.Principal.SecurityIdentifier]).Value }
    # Only the service data directory receives modify permission. Program files receive read/execute.
    Grant-Path $info.root '(OI)(CI)(RX)'
    Grant-Path (Split-Path -Parent $info.php) '(OI)(CI)(RX)'
    Grant-Path $info.ini '(R)'
    Grant-Path $info.dcmtk '(OI)(CI)(RX)'
    Grant-Path $info.data '(OI)(CI)(M)'
    # Existing children may have protected ACLs; fail if service cannot access them at runtime.
    $sddl = 'D:(A;;CCDCLCSWRPWPDTLOCRSDRCWDWO;;;SY)(A;;CCDCLCSWRPWPDTLOCRSDRCWDWO;;;BA)(A;;LCRPWP;;;LS)(A;;LC;;;AU)'
    if ($sid -and $sid -notin @('S-1-5-18','S-1-5-19')) { $sddl += "(A;;LCRPWP;;;$sid)" }
    foreach ($kind in @('worker','receiver')) {
        $id = $info.$kind; $base = Join-Path $PSScriptRoot $kind
        $exe = "$base.exe"; Copy-Item -LiteralPath $wrapper -Destination $exe -Force
        $start = '-c "'+$info.ini+'" -f "'+(Join-Path $info.root "core\watch-$kind.php")+'" -- --service'
        $log = Join-Path $info.data 'logs'
        $xml = @"
<service>
  <id>$id</id>
  <name>OpenVet PACS $kind ($id)</name>
  <description>Independent OpenVet PACS background service.</description>
  <executable>$(Xml $info.php)</executable>
  <arguments>$(Xml $start)</arguments>
  <workingdirectory>$(Xml $info.root)</workingdirectory>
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
        # Recovery also covers non-crash error exit; explicit stop remains stopped.
        Invoke-Checked $sc @('failureflag',$id,'1')
    }
    foreach ($kind in @('worker','receiver')) { Invoke-Checked $sc @('start',$info.$kind) }
    Write-Host 'Installation submitted. Open PACS > System Status and confirm SCM + child heartbeat.' -ForegroundColor Green
    Write-Host 'No Apache service, firewall, database or DICOM settings were modified.'
} catch {
    Write-Host $_ -ForegroundColor Red
    if ($installed.Count) { Write-Host 'Partial installation may exist. Use uninstall-services.cmd before retrying; no imaging data will be removed.' }
    exit 1
}
