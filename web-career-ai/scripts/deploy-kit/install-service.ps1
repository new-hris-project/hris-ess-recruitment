# Pasang web-career sebagai Windows service lewat NSSM (sekali saja).
# PowerShell (Administrator):  .\deploy\install-service.ps1 -EnvFile C:\config\web-career.env
# Prasyarat: Node.js 22+ dan nssm (https://nssm.cc) ada di PATH.
param(
  [Parameter(Mandatory = $true)][string]$EnvFile,
  [string]$Service = "web-career",
  [int]$Port = 3000
)
$ErrorActionPreference = "Stop"
$app = (Resolve-Path (Join-Path $PSScriptRoot "..")).Path
if (-not (Test-Path $EnvFile)) { throw "File env tidak ditemukan: $EnvFile (salin deploy\web-career.env.example ke sana dan isi)." }
$EnvFile = (Resolve-Path $EnvFile).Path
if ($EnvFile.StartsWith($app + "\", [StringComparison]::OrdinalIgnoreCase)) { throw "File env harus DI LUAR folder aplikasi ($app), supaya git pull tidak menyentuhnya." }
$node = (Get-Command node).Source
New-Item -ItemType Directory -Force (Join-Path $app "logs") | Out-Null

# node --env-file gagal bila file tidak ada, jadi salah path langsung ketahuan saat start.
# Argumen diberikan lewat AppParameters (satu string) supaya path ber-spasi tidak rusak.
nssm install $Service $node
nssm set $Service AppParameters "--env-file=`"$EnvFile`" server.js"
nssm set $Service AppDirectory $app
# Hanya menerima koneksi dari mesin ini; IIS yang membuka ke luar.
nssm set $Service AppEnvironmentExtra "PORT=$Port" "HOSTNAME=127.0.0.1"
nssm set $Service AppStdout (Join-Path $app "logs\out.log")
nssm set $Service AppStderr (Join-Path $app "logs\err.log")
nssm set $Service AppRotateFiles 1
nssm set $Service AppRotateBytes 10485760
nssm set $Service Start SERVICE_AUTO_START
nssm start $Service
Write-Host "Service $Service terpasang dan berjalan di http://127.0.0.1:$Port/"
