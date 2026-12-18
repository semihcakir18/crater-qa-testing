# KISI 1 - Tum Backend Testlerini (Unit + API + Security = 26 Test) PHP 8.1 + Pest ile Calistir
$repoRoot = Split-Path $PSScriptRoot -Parent
$portablePhpDir = Join-Path (Split-Path $repoRoot -Parent) "crater-tools\php81"

if ($env:CRATER_PHP_BIN -and (Test-Path $env:CRATER_PHP_BIN)) {
    $phpBin = $env:CRATER_PHP_BIN
} elseif (Test-Path (Join-Path $portablePhpDir "php.exe")) {
    $env:PATH = "$portablePhpDir;$env:PATH"
    $phpBin = Join-Path $portablePhpDir "php.exe"
} else {
    $phpBin = "php"
}

Set-Location $repoRoot
Write-Host "Kullanilan PHP: $phpBin" -ForegroundColor Gray

Write-Host "`n=== 1/3: BIRIM TESTLERI (TC-INV-001 .. TC-INV-012) ===" -ForegroundColor Cyan
& $phpBin vendor/bin/pest tests/Unit/Person1/InvoiceRecurringUnitTest.php

Write-Host "`n=== 2/3: API & ENTEGRASYON TESTLERI (TC-INV-013 .. TC-INV-022) ===" -ForegroundColor Cyan
& $phpBin vendor/bin/pest tests/Feature/Person1/InvoiceRecurringApiTest.php

Write-Host "`n=== 3/3: GUVENLIK & SINIR DEGER TESTLERI (TC-INV-039 .. TC-INV-042) ===" -ForegroundColor Cyan
& $phpBin vendor/bin/pest tests/Feature/Person1/InvoiceSecurityBoundaryTest.php
