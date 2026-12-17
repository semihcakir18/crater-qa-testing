# KISI 2 - Sistem Testlerini Playwright Etkilesimli GUI Modunda Calistir (TC-CUS-033 .. TC-CUS-038)
# Hocaniza sistem testlerini gorsel olarak sunmak icin bu scripti calistirin.
Set-Location $PSScriptRoot
Write-Host "Playwright Interactive UI Mode GUI aciliyor (Kisi 2 Musteri & Teklif Yasam Dongusu Testleri)..." -ForegroundColor Cyan
Write-Host "Crater yerel sunucusu (PHP 8.1) otomatik baslatilacaktir." -ForegroundColor Gray
npx playwright test tests/person2.system.spec.ts --ui
