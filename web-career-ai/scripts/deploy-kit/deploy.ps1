# Update web-career di server Windows: hentikan service, tarik build terbaru, jalankan lagi, cek situs.
# Jalankan dari PowerShell (Administrator, karena Stop/Start-Service):  .\deploy\deploy.ps1
param(
  [string]$Service = "web-career",
  [int]$Port = 3000
)
$ErrorActionPreference = "Stop"
Set-Location (Join-Path $PSScriptRoot "..")

# Service dihentikan dulu: node mengunci file (mis. modul native di node_modules) dan git bisa gagal di tengah jalan.
Write-Host "> stop service $Service"
Stop-Service -Name $Service
try {
  Write-Host "> git pull (branch $(git branch --show-current))"
  git pull --ff-only
  if ($LASTEXITCODE -ne 0) {
    throw "git pull gagal. Bila pesannya 'dubious ownership': git config --global --add safe.directory '$((Get-Location).Path)'. Bila ada perubahan lokal (jangan edit file hasil build): git checkout -- ."
  }
}
finally {
  # Selalu dinyalakan lagi, supaya pull yang gagal tidak membuat situs mati.
  Write-Host "> start service $Service"
  Start-Service -Name $Service
}

Write-Host "> cek http://127.0.0.1:$Port/"
$ok = $false
foreach ($i in 1..15) {
  Start-Sleep -Seconds 2
  try {
    $r = Invoke-WebRequest -Uri "http://127.0.0.1:$Port/" -UseBasicParsing -TimeoutSec 5
    if ($r.StatusCode -eq 200) { $ok = $true; break }
  } catch { }
}
if (-not $ok) { throw "Situs tidak merespons 200 di port $Port. Cek folder logs\ dan file env." }
Write-Host "Selesai: situs berjalan."
