# Σταματά την τοπική MariaDB του SoftifyOS με κανονικό τερματισμό.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$pw   = (Get-Content (Join-Path $root '.localdb\root-password.txt') -Raw).Trim()
& 'C:\Program Files\MariaDB 13.0\bin\mariadb-admin.exe' -h 127.0.0.1 -P 3308 -u root "--password=$pw" shutdown
Write-Host 'Η τοπική βάση σταμάτησε.'
