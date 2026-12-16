$ErrorActionPreference = "Stop"
$ProgressPreference = "SilentlyContinue"

$sourceDir = Join-Path $PSScriptRoot "print-agent"
$zipPath = Join-Path $PSScriptRoot "kasir-nirwana-print-agent.zip"

$includeFiles = @(
    "print-agent.ps1",
    "config.example.json",
    "start-print-agent.bat",
    "list-printers.bat",
    "test-print.bat",
    "install-startup.bat",
    "README.md"
)

$pathsToZip = @()
foreach ($file in $includeFiles) {
    $fullPath = Join-Path $sourceDir $file
    if (-not (Test-Path $fullPath)) {
        throw "File wajib tidak ditemukan: $fullPath"
    }
    $pathsToZip += $fullPath
}

if (Test-Path $zipPath) {
    Remove-Item $zipPath -Force
}

Compress-Archive -Path $pathsToZip -DestinationPath $zipPath -CompressionLevel Optimal
Write-Host "ZIP berhasil dibuat: $zipPath" -ForegroundColor Green
