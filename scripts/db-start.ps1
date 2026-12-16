# Ξεκινά την τοπική MariaDB του SoftifyOS (θύρα 3308, μόνο localhost).
$ErrorActionPreference = 'Stop'
$root    = Split-Path -Parent $PSScriptRoot
$data    = Join-Path $root '.localdb\data'
$bin     = 'C:\Program Files\MariaDB 13.0\bin'
$ini     = Join-Path $data 'my.ini'

if (-not (Test-Path $ini)) { throw "Δεν βρέθηκε η τοπική βάση στο $data" }

$listening = Get-NetTCPConnection -LocalPort 3308 -State Listen -ErrorAction SilentlyContinue
if ($listening) { Write-Host 'Η τοπική βάση τρέχει ήδη στη θύρα 3308.'; exit 0 }

Start-Process -FilePath (Join-Path $bin 'mariadbd.exe') `
    -ArgumentList "--defaults-file=`"$ini`"" -WindowStyle Hidden

for ($i = 0; $i -lt 30; $i++) {
    Start-Sleep -Milliseconds 500
    if (Get-NetTCPConnection -LocalPort 3308 -State Listen -ErrorAction SilentlyContinue) {
        Write-Host 'Η τοπική βάση ξεκίνησε (127.0.0.1:3308).'; exit 0
    }
}
throw 'Η βάση δεν ξεκίνησε. Δείτε το .localdb\data\*.err'
