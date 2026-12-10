# Only manage this installation's exact, path-derived persistent rules.
function Get-OwnedFirewallRules {
    foreach($kind in @('HTTP','DICOM')){
        $ruleName="OpenVetPACS-$suffix-$kind"
        $rule=Get-NetFirewallRule -PolicyStore PersistentStore -Name $ruleName -ErrorAction SilentlyContinue
        if($rule){
            if(@($rule).Count -ne 1 -or $rule.Description -cne "OpenVetPACS Full owner: $root"){throw "Firewall rule ownership mismatch: $ruleName. No foreign rule will be modified."}
            $rule
        }
    }
}
function Remove-OwnedFirewallRules {
    $rules=@(Get-OwnedFirewallRules)
    foreach($rule in $rules){Remove-NetFirewallRule -PolicyStore PersistentStore -Name $rule.Name -ErrorAction Stop;Write-Host "Removed firewall rule: $($rule.Name)"}
}
function Set-OwnedFirewallRules($lan,[int]$webPort,[int]$dicomPort) {
    # Validate ownership before changing anything. Failed updates leave no new allow rules.
    $null=@(Get-OwnedFirewallRules)
    Remove-OwnedFirewallRules
    try{
        foreach($kind in @('HTTP','DICOM')){
            $program=if($kind -eq 'HTTP'){Join-Path $root 'apache\bin\httpd.exe'}else{Join-Path $root 'dcmtk\bin\storescp.exe'}
            $rulePort=if($kind -eq 'HTTP'){$webPort}else{$dicomPort}
            $ruleName="OpenVetPACS-$suffix-$kind"
            New-NetFirewallRule -PolicyStore PersistentStore -Name $ruleName -DisplayName "OpenVet PACS $kind ($suffix)" -Description "OpenVetPACS Full owner: $root" -Direction Inbound -Action Allow -Enabled True -Profile Domain,Private -Protocol TCP -LocalPort $rulePort -LocalAddress $lan.IP -RemoteAddress $lan.Subnet -Program $program -EdgeTraversalPolicy Block | Out-Null
        }
        $rules=@(Get-OwnedFirewallRules)
        if($rules.Count -ne 2){throw 'Expected two firewall rules.'}
        foreach($rule in $rules){
            $active=Get-NetFirewallRule -PolicyStore ActiveStore -Name $rule.Name -ErrorAction SilentlyContinue
            if(-not $active){throw "Rule not present in active policy: $($rule.Name). Check group policy."}
            Write-Host "PASS: firewall rule $($rule.Name) in active policy." -ForegroundColor Green
        }
        $profiles=@(Get-NetFirewallProfile -PolicyStore ActiveStore | Where-Object {$_.Name -in @('Private','Domain')})
        foreach($fwProfile in $profiles){if([string]$fwProfile.Enabled -ne 'True' -or [string]$fwProfile.DefaultInboundAction -eq 'Allow'){Write-Warning "Firewall profile $($fwProfile.Name) is disabled or defaults to Allow; these allow rules do not enforce isolation. Review existing policy."}}
    }catch{try{Remove-OwnedFirewallRules}catch{Write-Warning "Firewall cleanup failed: $_"};throw}
}
function Show-OwnedFirewallRules {
    $rules=@(Get-OwnedFirewallRules)
    if(-not $rules.Count){Write-Host 'No managed firewall rules.';return}
    foreach($rule in $rules){
        $rule|Select-Object Name,Enabled,Profile,Action|Format-List
        $rule|Get-NetFirewallPortFilter|Select-Object Protocol,LocalPort|Format-List
        $rule|Get-NetFirewallAddressFilter|Select-Object LocalAddress,RemoteAddress|Format-List
    }
}
