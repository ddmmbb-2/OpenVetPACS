# Shared Windows PowerShell 5.1 deployment network helpers. No changes on load.
function Get-ListenerDetails([int]$port) {
    $listeners=@(Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction SilentlyContinue)
    foreach($entry in $listeners) {
        $processId=[int]$entry.OwningProcess
        $chain=@(); $cursor=$processId
        for($depth=0;$cursor -gt 0 -and $depth -lt 12;$depth++) {
            $proc=Get-CimInstance Win32_Process -Filter "ProcessId=$cursor" -ErrorAction SilentlyContinue
            if(-not $proc -or $chain -contains $cursor){break}
            $chain+=$cursor; $cursor=[int]$proc.ParentProcessId
        }
        $process=Get-Process -Id $processId -ErrorAction SilentlyContinue
        $related=@(Get-CimInstance Win32_Service -Filter 'State="Running"' | Where-Object { $_.ProcessId -ne 0 -and $chain -contains [int]$_.ProcessId })
        [pscustomobject]@{Address=$entry.LocalAddress;Port=$port;ProcessId=$processId;ProcessName=$process.ProcessName;Services=$related}
    }
}
function Show-PortOwners([int]$port) {
    $owners=@(Get-ListenerDetails $port)
    if(-not $owners.Count){Write-Warning 'No listening TCP owner found; port may be reserved or occupied by a non-listening socket.';return}
    foreach($owner in $owners){
        Write-Host "TCP $($owner.Address):$port PID $($owner.ProcessId) $($owner.ProcessName)"
        foreach($related in $owner.Services){Write-Host "  Service: $($related.Name) | $($related.PathName)"}
    }
}
function Test-BindPort([int]$port,[string]$address) {
    $listener=[Net.Sockets.TcpListener]::new([Net.IPAddress]::Parse($address),$port)
    try{$listener.ExclusiveAddressUse=$true;$listener.Start();return $true}catch{return $false}finally{$listener.Stop()}
}
function Select-FreeHttpPort([int]$port) {
    while(-not (Test-BindPort $port '127.0.0.1')){
        Show-PortOwners $port
        $answer=Read-Host 'HTTP port conflict. Enter another port (1024-65535), or Q to cancel'
        if($answer -match '^[Qq]$'){throw 'HTTP port selection cancelled.'}
        $candidate=0
        if([int]::TryParse($answer,[ref]$candidate) -and $candidate -ge 1024 -and $candidate -le 65535){$port=$candidate}else{Write-Warning 'Invalid port.'}
    }
    return $port
}
function Get-LanCandidates {
    $profiles=@(Get-NetConnectionProfile -ErrorAction SilentlyContinue)
    foreach($addr in @(Get-NetIPAddress -AddressFamily IPv4 -AddressState Preferred -ErrorAction Stop | Sort-Object InterfaceIndex,IPAddress)){
        if($addr.IPAddress -match '^(127\.|169\.254\.|0\.)' -or $addr.PrefixLength -lt 1 -or $addr.PrefixLength -gt 32 -or $addr.SkipAsSource){continue}
        $connectionProfile=$profiles | Where-Object {$_.InterfaceIndex -eq $addr.InterfaceIndex} | Select-Object -First 1
        [pscustomobject]@{IP=[string]$addr.IPAddress;Prefix=[int]$addr.PrefixLength;Interface=[string]$addr.InterfaceAlias;Category=[string]$connectionProfile.NetworkCategory}
    }
}
function Get-IPv4Subnet([string]$address,[int]$prefix) {
    $parsed=[Net.IPAddress]::Parse($address)
    if($parsed.AddressFamily -ne [Net.Sockets.AddressFamily]::InterNetwork -or $prefix -lt 1 -or $prefix -gt 32){throw 'Invalid IPv4 subnet.'}
    $bytes=$parsed.GetAddressBytes()
    for($i=0;$i -lt 4;$i++){$bits=[Math]::Max(0,[Math]::Min(8,$prefix-8*$i));$mask=256-[int][Math]::Pow(2,8-$bits);$bytes[$i]=[byte]([int]$bytes[$i] -band $mask)}
    return (($bytes -join '.')+'/'+$prefix)
}
function Select-Lan {
    $candidates=@(Get-LanCandidates)
    if(-not $candidates.Count){Write-Warning 'No usable LAN IPv4 found. HTTP remains localhost only.';return $null}
    Write-Host 'Detected IPv4 addresses (select a trusted clinic network):'
    for($i=0;$i -lt $candidates.Count;$i++){$c=$candidates[$i];Write-Host "  $($i+1). $($c.IP)/$($c.Prefix) | $($c.Interface) | $($c.Category)"}
    $trusted=@($candidates | Where-Object {$_.Category -in @('Private','DomainAuthenticated')})
    $default=0
    if($trusted.Count -eq 1){for($i=0;$i -lt $candidates.Count;$i++){if($candidates[$i].IP -eq $trusted[0].IP){$default=$i+1;break}}}
    while($true){
        $answer=Read-Host "LAN IPv4 number or exact local IPv4; 0 = localhost only [$default]"
        if(-not $answer){$answer=[string]$default}; if($answer -eq '0'){return $null}
        $number=0; $chosen=$null
        if([int]::TryParse($answer,[ref]$number) -and $number -ge 1 -and $number -le $candidates.Count){$chosen=$candidates[$number-1]}
        else{$chosen=$candidates|Where-Object {$_.IP -eq $answer}|Select-Object -First 1}
        if(-not $chosen){Write-Warning 'Choose a listed IPv4.';continue}
        if($chosen.Category -notin @('Private','DomainAuthenticated')){Write-Warning 'This adapter is not Private/Domain. Change the Windows network profile yourself if this is a trusted clinic LAN, or choose 0.';continue}
        $subnet=Get-IPv4Subnet $chosen.IP $chosen.Prefix
        Write-Host "Selected LAN: $($chosen.IP) / $subnet. Use a fixed IP or DHCP reservation; rerun INSTALL if it changes."
        return [pscustomobject]@{IP=$chosen.IP;Subnet=$subnet;Interface=$chosen.Interface;Category=$chosen.Category}
    }
}
