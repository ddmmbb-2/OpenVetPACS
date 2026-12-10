# OpenVet PACS v0.1.1-alpha.4 - Full deployment orchestration (Windows PowerShell 5.1).
[CmdletBinding()]
param([ValidateSet('Install','Start','Stop','Restart','Status','Uninstall')][string]$Action='Install',[int]$HttpPort=0,[switch]$NoBrowser)
$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'network-tools.ps1')
. (Join-Path $PSScriptRoot 'firewall-tools.ps1')
$root=(Get-Item -LiteralPath (Join-Path $PSScriptRoot '..')).FullName
$ps=Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
$sc=Join-Path $env:SystemRoot 'System32\sc.exe'
$php=Join-Path $root 'php\php.exe'; $runtime=Join-Path $PSScriptRoot 'service-runtime'
$ini=Join-Path $runtime 'php.ini'; $ext=Join-Path $root 'php\ext'
$data=Join-Path $root 'OpenVet-PACS-data'; $serviceDir=Join-Path $root 'service'
$configDir=Join-Path $PSScriptRoot 'full-config'; $apacheReg='HKLM:\SYSTEM\CurrentControlSet\Services\OpenVetPACS-Apache'
$oldPath=$env:Path; $oldScan=$env:PHP_INI_SCAN_DIR; $oldPHPRC=$env:PHPRC
$sha=[Security.Cryptography.SHA256]::Create()
try { $suffix=([BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($root.Replace('\','/').ToLowerInvariant())))).Replace('-','').ToLowerInvariant().Substring(0,12) } finally { $sha.Dispose() }
$ids=@{worker="OpenVetPACSWorker$suffix";receiver="OpenVetPACSReceiver$suffix"}
$lock=$null; $locked=$false; $exitCode=1; $backgroundTouched=$false; $firewallTouched=$false
function Native([string]$exe,[string[]]$argv) { & $exe @argv; if($LASTEXITCODE -ne 0){throw "Command failed ($LASTEXITCODE): $exe $($argv -join ' ')"} }
function Apache([string]$op,$lan=$null) {
    $argsList=@('-NoLogo','-NoProfile','-ExecutionPolicy','Bypass','-File',(Join-Path $PSScriptRoot 'apache-service.ps1'),'-Action',$op,'-NoBrowser')
    if($op -eq 'Uninstall'){$argsList+=@('-RemovalApproved')}
    if($op -eq 'Install' -and $HttpPort){$argsList+=@('-HttpPort',"$HttpPort")}
    if($op -eq 'Network'){$argsList+=@('-LanIP',$lan.IP,'-LanSubnet',$lan.Subnet)}
    Native $ps $argsList
}
function Assert-ApacheOwner {
    $svc=Get-Service -Name 'OpenVetPACS-Apache' -ErrorAction SilentlyContinue
    if($svc){$r=Get-ItemProperty -LiteralPath $apacheReg; $httpd=Join-Path $root 'apache\bin\httpd.exe'; $pattern='^(?:"'+[regex]::Escape($httpd)+'"|'+[regex]::Escape($httpd)+')\s+-k\s+runservice(?:\s|$)'; if($r.OpenVetInstallRoot -ine $root -or $r.ImagePath -notmatch $pattern){throw 'Apache belongs to another installation or has no ownership marker. Use its original directory.'}}
}
function Get-Background([string]$kind) {
    $id=$ids[$kind]; $svc=Get-Service -Name $id -ErrorAction SilentlyContinue
    if(-not $svc){return $null}
    $reg="HKLM:\SYSTEM\CurrentControlSet\Services\$id"
    $image=[string](Get-ItemProperty -LiteralPath $reg).ImagePath
    $expected=Join-Path $serviceDir "$kind.exe"
    if($image.Trim().Trim('"') -ine $expected){throw "Service $id belongs to another executable: $image"}
    return $svc
}
function Stop-Background([string]$kind) {
    $svc=Get-Background $kind
    if($svc){try{if($svc.Status -ne 'Stopped'){if($svc.Status -ne 'StopPending'){Stop-Service -Name $ids[$kind]};$svc.WaitForStatus([ServiceProcess.ServiceControllerStatus]::Stopped,[TimeSpan]::FromSeconds(70))}}finally{$svc.Dispose()}}
}
function Remove-Background([string]$kind) {
    Stop-Background $kind; $svc=Get-Background $kind
    if($svc){$svc.Dispose();Native $sc @('delete',$ids[$kind]);$deadline=[DateTime]::UtcNow.AddSeconds(15);do{$left=Get-Service -Name $ids[$kind] -ErrorAction SilentlyContinue;if(-not $left){break};$left.Dispose();Start-Sleep -Milliseconds 500}while([DateTime]::UtcNow -lt $deadline);if($left){throw 'Service pending deletion. Close Services MMC and retry, or reboot.'}}
}
function Set-Runtime {
    $env:Path="$(Split-Path -Parent $php);$env:SystemRoot\System32;$env:SystemRoot"
    $env:PHP_INI_SCAN_DIR=Join-Path $runtime 'empty-ini'; $env:PHPRC=$runtime
}
function Read-Installation {
    Set-Runtime
    $raw=& $php '-c' $ini '-d' "extension_dir=$ext" '-f' (Join-Path $PSScriptRoot 'full-state.php')
    if($LASTEXITCODE -ne 0){throw 'Could not inspect PACS initialization state. Check PHP and database logs; do not reset the database.'}
    $result=($raw -join "`n") | ConvertFrom-Json
    if($result.state -notin @('new','busy','ready')){throw 'Existing installation is inconsistent. Database/config preserved; inspect before retry.'}
    if($result.state -eq 'ready' -and ($result.worker -ne $ids.worker -or $result.receiver -ne $ids.receiver)){throw 'Service ID does not match this installation path.'}
    return $result
}
function Offer-StopOldReceiver([int]$port) {
    $owners=@(Get-ListenerDetails $port)
    $oldReceivers=@($owners|ForEach-Object {$_.Services}|Where-Object {$_.Name -match '^OpenVetPACSReceiver[0-9a-f]{12}$' -and $_.Name -ne $ids.receiver}|Sort-Object Name -Unique)
    foreach($oldReceiver in $oldReceivers){
        $oldExe=([string]$oldReceiver.PathName).Trim().Trim('"')
        if($oldExe -notmatch '^[A-Za-z]:\\.+\\service\\receiver\.exe$' -or -not (Test-Path -LiteralPath $oldExe -PathType Leaf)){continue}
        $oldDir=Split-Path -Parent $oldExe
        $oldRoot=Split-Path -Parent $oldDir
        $hash=[Security.Cryptography.SHA256]::Create()
        try{$oldSuffix=([BitConverter]::ToString($hash.ComputeHash([Text.Encoding]::UTF8.GetBytes($oldRoot.Replace('\','/').ToLowerInvariant())))).Replace('-','').ToLowerInvariant().Substring(0,12)}finally{$hash.Dispose()}
        if($oldReceiver.Name -ne "OpenVetPACSReceiver$oldSuffix" -or $oldRoot -ieq $root){continue}
        $oldWorker=Get-CimInstance Win32_Service -Filter "Name='OpenVetPACSWorker$oldSuffix'" -ErrorAction SilentlyContinue
        if($oldWorker -and ([string]$oldWorker.PathName).Trim().Trim('"') -ine (Join-Path $oldDir 'worker.exe')){$oldWorker=$null}
        Write-Host "Other PACS installation: $oldRoot"
        Write-Host "  Receiver: $($oldReceiver.Name)"
        if($oldWorker){Write-Host "  Worker: $($oldWorker.Name)"}
        if((Read-Host 'Stop these old services and set Manual startup? Data and services are kept. [Y/N]') -notmatch '^[Yy]$'){continue}
        foreach($old in @($oldReceiver,$oldWorker)){
            if(-not $old){continue}
            # Recheck exact executable path before stopping the confirmed service.
            $current=Get-CimInstance Win32_Service -Filter "Name='$($old.Name)'"
            if(-not $current -or $current.PathName -cne $old.PathName){throw 'Old service changed; no further actions taken.'}
            $oldSvc=Get-Service -Name $old.Name
            try{if($oldSvc.Status -ne 'Stopped'){Stop-Service -Name $old.Name;$oldSvc.WaitForStatus([ServiceProcess.ServiceControllerStatus]::Stopped,[TimeSpan]::FromSeconds(70))};Set-Service -Name $old.Name -StartupType Manual}finally{$oldSvc.Dispose()}
            Write-Host "Stopped / Manual: $($old.Name)"
        }
    }
}
function Select-DicomPort([int]$port,[int]$webPort) {
    while($port -eq $webPort -or -not (Test-BindPort $port '0.0.0.0')){
        if($port -eq $webPort){Write-Warning 'DICOM port must differ from HTTP port.'}else{
            Show-PortOwners $port; Offer-StopOldReceiver $port
            if(Test-BindPort $port '0.0.0.0'){break}
        }
        $answer=Read-Host "DICOM port $port unavailable. Enter another port (1-65535), or Q to cancel"
        if($answer -match '^[Qq]$'){throw 'DICOM port selection cancelled.'}
        $candidate=0
        if([int]::TryParse($answer,[ref]$candidate) -and $candidate -ge 1 -and $candidate -le 65535){$port=$candidate}else{Write-Warning 'Invalid port.'}
    }
    return $port
}
function Update-ReceiverNetwork($setup,[int]$newPort,[string]$newIp) {
    Set-Runtime
    $ipArgument=if($newIp){$newIp}else{'-'} # Windows PowerShell 5.1 drops empty native arguments.
    $raw=& $php '-c' $ini '-d' "extension_dir=$ext" '-f' (Join-Path $PSScriptRoot 'full-state.php') '--' 'set-receiver' "$newPort" $ipArgument
    if($LASTEXITCODE -ne 0){throw 'Could not update receiver configuration. Existing data preserved.'}
    $updated=($raw -join "`n")|ConvertFrom-Json
    if($updated.state -ne 'ready' -or [int]$updated.port -ne $newPort -or [string]$updated.ip -ne $newIp -or $updated.ae -ne $setup.ae){throw 'Receiver configuration verification failed.'}
    return $updated
}
function Verify-Background($setup,[long]$since=0) {
    $deadline=[DateTime]::UtcNow.AddSeconds(55); $healthy=@{}
    do {
        foreach($kind in @('worker','receiver')) {
            $healthy[$kind]=$false
            try {
                $svc=Get-Background $kind
                if(-not $svc){continue};$running=$svc.Status -eq 'Running';$svc.Dispose()
                $watch=Get-Content -LiteralPath (Join-Path $data "$kind-watch.json") -Raw -Encoding UTF8 | ConvertFrom-Json
                $pulse=Get-Content -LiteralPath (Join-Path $data "$kind-pulse.json") -Raw -Encoding UTF8 | ConvertFrom-Json
                $now=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
                $ok=$running -and $watch.state -eq 'running' -and $watch.version -eq '0.1.0-alpha.7.11' -and $watch.child_token -and $watch.child_token -eq $pulse.token -and $watch.child_pid -eq $pulse.pid -and $pulse.at -ge $since -and [Math]::Abs($now-[long]$pulse.at) -le 15
                if($ok -and $kind -eq 'receiver'){$rs=Get-Content -LiteralPath (Join-Path $data 'receiver-status.json') -Raw -Encoding UTF8 | ConvertFrom-Json;$ok=$rs.state -eq 'running' -and $rs.at -ge $since}
                $healthy[$kind]=[bool]$ok
            }catch{}
        }
        if($healthy.worker -and $healthy.receiver){break};Start-Sleep -Seconds 1
    }while([DateTime]::UtcNow -lt $deadline)
    foreach($kind in @('worker','receiver')){Write-Host "$kind heartbeat verified: $($healthy[$kind])"}
    if(-not ($healthy.worker -and $healthy.receiver)){throw 'Background service heartbeat failed. See data/logs; do not delete the database.'}
    $echo=Join-Path $root 'dcmtk\bin\echoscu.exe'
    Native $echo @('-aet','OPENVETTEST','-aec',[string]$setup.ae,'-to','5','-ta','5','-td','5','127.0.0.1',[string]$setup.port)
    Write-Host 'PASS: DICOM C-ECHO via localhost.' -ForegroundColor Green
}
function Start-Background {
    $setup=Read-Installation;if($setup.state -ne 'ready'){throw 'Complete INSTALL.bat first.'}
    foreach($kind in @('worker','receiver')){$svc=Get-Background $kind;if(-not $svc){throw "Missing $kind service. Run INSTALL.bat."};$svc.Dispose()}
    foreach($kind in @('worker','receiver')){$svc=Get-Background $kind;try{if($svc.Status -ne 'Running'){Start-Service -Name $ids[$kind]};$svc.WaitForStatus([ServiceProcess.ServiceControllerStatus]::Running,[TimeSpan]::FromSeconds(60))}finally{$svc.Dispose()}}
    Verify-Background $setup
}
try {
    if(-not [Environment]::Is64BitProcess -or -not ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)){throw 'Run the BAT as administrator (64-bit).'}
    if($root -notmatch '^[A-Za-z]:\\' -or $root -match '[\x00-\x1f"%$#;]'){throw 'Use a normal local drive directory without special characters.'}
    $lock=[Threading.Mutex]::new($false,'Global\OpenVetPACS-Full-Deploy');try{$locked=$lock.WaitOne(0)}catch [Threading.AbandonedMutexException]{$locked=$true};if(-not $locked){throw 'Another Full deployment operation is running.'}
    Assert-ApacheOwner
    foreach($kind in @('worker','receiver')){$svc=Get-Background $kind;if($svc){$svc.Dispose()}}
    Write-Host "OpenVet PACS v0.1.1-alpha.4 - $Action`nRoot: $root" -ForegroundColor Cyan
    switch($Action){
        'Install' {
            # Never migrate or overwrite a legacy Core installation automatically.
            if(Test-Path -LiteralPath (Join-Path $root 'config.local.php')){throw 'Existing Core config.local.php detected. Preserve it; automated Core-to-Full migration is not part of alpha.4.'}
            $required=@('apache\bin\httpd.exe','php\php.exe','service\WinSW-x64.exe','dcmtk\bin\storescp.exe','dcmtk\bin\dcmdump.exe','dcmtk\bin\echoscu.exe','dcmtk\bin\findscu.exe','dcmtk\bin\getscu.exe','dcmtk\bin\dcm2json.exe','gdcm\bin\gdcmconv.exe','public\ohif\ohif1.03_min.js')
            $missing=@($required|Where-Object{-not(Test-Path -LiteralPath (Join-Path $root $_) -PathType Leaf)})
            if($missing.Count){throw ('Missing bundled tools: '+($missing -join ', ')+' . Copy the complete third-party folders from the v0.1.0 release and your tested Apache/PHP.')}
            foreach($dir in @($configDir,$data)){
                New-Item -ItemType Directory -Path $dir -Force|Out-Null
                $item=Get-Item -LiteralPath $dir -Force;if(-not $item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)){throw "Normal private directory required: $dir"}
            }
            if((Test-Path -LiteralPath (Join-Path $data 'pacs.sqlite')) -and -not (Test-Path -LiteralPath (Join-Path $configDir 'config.json'))){throw 'Existing database without Full configuration. Refusing to initialize or overwrite.'}
            Write-Host '[1/4] Apache / isolated runtime / private directory permissions'
            $backgroundTouched=$true;Stop-Background receiver;Stop-Background worker
            Apache Install
            $port=(Get-ItemProperty -LiteralPath $apacheReg).OpenVetHttpPort;$url="http://127.0.0.1:$port/"
            Write-Host '[2/4] Waiting for web initialization (existing initialized databases are reused)'
            $setup=Read-Installation
            if($setup.state -ne 'ready'){
                if(-not (Test-BindPort 11112 '0.0.0.0') -or [int]$port -eq 11112){Write-Warning 'Default DICOM TCP 11112 is unavailable or reserved for HTTP. Choose another port in the web form, or resolve the conflict in the next step.';Show-PortOwners 11112}
                Write-Host "Open $url and create the two passwords. Keep this window open."
                if(-not $NoBrowser){try{Start-Process $url}catch{Write-Warning 'Open the URL manually.'}}
                $deadline=[DateTime]::UtcNow.AddMinutes(30)
                do{Start-Sleep -Seconds 3;$setup=Read-Installation;if($setup.state -eq 'ready'){break}}while([DateTime]::UtcNow -lt $deadline)
                if($setup.state -ne 'ready'){throw 'Web initialization not completed. Apache remains available; finish the web form and rerun INSTALL.'}
            }
            Write-Host 'PASS: PACS database initialized; existing data preserved.' -ForegroundColor Green
            Write-Host '[3/4] Install and verify Worker / Receiver'
            # Re-register only the services with this root-derived ID and exact executable path.
            # This also recovers partial registration from a previous failure.
            Remove-Background receiver;Remove-Background worker
            $dicomPort=Select-DicomPort ([int]$setup.port) ([int]$port)
            $lan=Select-Lan
            $receiverIp=[string]$setup.ip
            if($lan){$receiverIp=$lan.IP}
            if($dicomPort -ne [int]$setup.port -or $receiverIp -ne [string]$setup.ip){$setup=Update-ReceiverNetwork $setup $dicomPort $receiverIp}
            if($lan){
                Write-Host "Firewall proposal: TCP $port (HTTP), $dicomPort (DICOM); Private/Domain; local $($lan.IP); remote $($lan.Subnet)."
                $createFirewall=(Read-Host 'Create/update these two Windows Firewall allow rules? [Y/N]') -match '^[Yy]$'
            }else{$createFirewall=$false}
            if(-not $createFirewall){
                $existingRules=@(Get-OwnedFirewallRules)
                if($existingRules.Count -and (Read-Host 'Remove previous managed firewall rules? [Y/N]') -match '^[Yy]$'){Remove-OwnedFirewallRules}
                elseif($existingRules.Count){Write-Warning 'Previous managed firewall rules retained at your request; check their ports and scope.'}
                Write-Warning 'No new firewall allow rules. DICOM receiver still listens on all interfaces; verify existing firewall policy.'
            }
            $since=[DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
            Native $ps @('-NoLogo','-NoProfile','-ExecutionPolicy','Bypass','-File',(Join-Path $serviceDir 'install-services.ps1'),'-Bundled')
            Verify-Background $setup $since
            Write-Host '[4/4] LAN HTTP and optional firewall rules'
            if($lan){
                if($createFirewall){$firewallTouched=$true;Set-OwnedFirewallRules $lan ([int]$port) $dicomPort}
                Apache Network $lan
                Write-Host "LAN HTTP: http://$($lan.IP):$port/"
                Write-Host "DICOM: AE $($setup.ae) | IP $($lan.IP) | TCP $dicomPort"
                Write-Warning 'Test HTTP and C-ECHO from a second clinic computer. HTTP is unencrypted; do not expose it or DIMSE to the Internet.'
            }else{Write-Host "HTTP: $url (localhost only). DICOM port: $dicomPort"}
            Write-Host 'INSTALL PASS: Apache, Worker, Receiver. All set to automatic startup.' -ForegroundColor Green
            if(-not $NoBrowser){try{Start-Process $url}catch{Write-Warning "Open $url manually."}}
        }
        'Start' {Apache Start;Start-Background}
        'Stop' {Stop-Background receiver;Stop-Background worker;Apache Stop}
        'Restart' {Stop-Background receiver;Stop-Background worker;Apache Restart;Start-Background}
        'Status' {Apache Status;foreach($kind in @('worker','receiver')){$svc=Get-Background $kind;if($svc){$svc.Dispose();Get-CimInstance Win32_Service -Filter "Name='$($ids[$kind])'"|Select-Object Name,State,StartMode,StartName,ProcessId|Format-List}else{Write-Host "$kind service not installed."}};Show-OwnedFirewallRules}
        'Uninstall' {if((Read-Host 'Remove all three services from this installation? Data and configuration are kept. [Y/N]') -notmatch '^[Yy]$'){throw 'Uninstall cancelled.'};Remove-Background receiver;Remove-Background worker;Apache Uninstall; $existingRules=@(Get-OwnedFirewallRules);if($existingRules.Count){if((Read-Host 'Remove this installation managed firewall rules? [Y/N]') -match '^[Yy]$'){Remove-OwnedFirewallRules}else{Write-Warning 'Managed firewall rules retained.'}}}
    }
    $exitCode=0
}catch{
    Write-Host "FAILED: $($_.Exception.Message)" -ForegroundColor Red
    if($Action -eq 'Install' -and $firewallTouched){try{Remove-OwnedFirewallRules}catch{Write-Warning "Firewall cleanup failed: $_"}}
    if($Action -eq 'Install' -and $backgroundTouched){foreach($kind in @('receiver','worker')){try{Stop-Background $kind;$svc=Get-Background $kind;if($svc){$svc.Dispose();Native $sc @('config',$ids[$kind],'start=','demand')}}catch{Write-Warning "Could not stop/disable $kind : $_"}};Write-Warning 'Incomplete background installation stopped/manual where possible. Apache and initialized data remain. Rerun INSTALL after correcting the error.'}
    Write-Host "Logs: $runtime\state\logs ; $data\logs ; Windows Event Viewer."
}finally{if($lock){if($locked){$lock.ReleaseMutex()};$lock.Dispose()};$env:Path=$oldPath;$env:PHP_INI_SCAN_DIR=$oldScan;$env:PHPRC=$oldPHPRC}
exit $exitCode
