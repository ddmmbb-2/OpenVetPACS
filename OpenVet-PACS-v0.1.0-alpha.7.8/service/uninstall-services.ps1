$ErrorActionPreference = 'Stop'
try {
    if (-not ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) { throw 'Run as administrator.' }
    foreach ($kind in @('receiver','worker')) {
        $base = Join-Path $PSScriptRoot $kind
        if (-not (Test-Path -LiteralPath "$base.xml")) { continue }
        [xml]$config = Get-Content -LiteralPath "$base.xml" -Raw
        $id = [string]$config.service.id
        if ($id -notmatch '^OpenVetPACS(Worker|Receiver)[a-f0-9]{12}$') { throw 'Invalid service ID.' }
        $svc = Get-Service -Name $id -ErrorAction SilentlyContinue
        if (-not $svc) { continue }
        if ($svc.Status -ne 'Stopped') {
            & "$env:SystemRoot\System32\sc.exe" stop $id
            if ($LASTEXITCODE -ne 0 -and $LASTEXITCODE -ne 1062 -and $LASTEXITCODE -ne 1061) { throw 'Could not stop service.' }
            $svc.WaitForStatus('Stopped',[TimeSpan]::FromSeconds(60))
        }
        & "$base.exe" uninstall
        if ($LASTEXITCODE -ne 0) { throw 'Uninstall failed.' }
    }
    Write-Host 'Services removed. All imaging files and database preserved.' -ForegroundColor Green
} catch { Write-Host $_ -ForegroundColor Red; exit 1 }
