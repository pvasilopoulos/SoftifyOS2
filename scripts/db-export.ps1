# Εξάγει την τοπική βάση softifyos σε αρχείο .sql για εισαγωγή στο Plesk (phpMyAdmin).
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$pw   = (Get-Content (Join-Path $root '.localdb\root-password.txt') -Raw).Trim()
$out  = Join-Path $root ("database\export-" + (Get-Date -Format 'yyyyMMdd-HHmm') + '.sql')

& 'C:\Program Files\MariaDB 13.0\bin\mariadb-dump.exe' -h 127.0.0.1 -P 3308 -u root "--password=$pw" `
    --single-transaction --routines --skip-lock-tables --default-character-set=utf8mb4 `
    "--result-file=$out" softifyos
if ($LASTEXITCODE -ne 0) { throw 'Η εξαγωγή απέτυχε.' }
Write-Host "Εξαγωγή: $out"
