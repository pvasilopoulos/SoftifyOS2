# Ξεκινά τη βάση (αν δεν τρέχει) και την εφαρμογή στο http://localhost:8000
$root = Split-Path -Parent $PSScriptRoot
& (Join-Path $PSScriptRoot 'db-start.ps1')
Write-Host 'Εφαρμογή: http://localhost:8000  (Ctrl+C για τερματισμό)'
php -S localhost:8000 -t (Join-Path $root 'public') (Join-Path $root 'public\index.php')
