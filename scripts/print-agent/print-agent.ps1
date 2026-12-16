param(
    [string]$ConfigPath = (Join-Path $PSScriptRoot "config.json"),
    [switch]$ListPrinters,
    [switch]$TestPrint,
    [switch]$Once
)

$ErrorActionPreference = "Stop"
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

Add-Type -TypeDefinition @"
using System;
using System.Runtime.InteropServices;

public class RawPrinterHelper
{
    [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Ansi)]
    public class DOCINFOA
    {
        [MarshalAs(UnmanagedType.LPStr)] public string pDocName;
        [MarshalAs(UnmanagedType.LPStr)] public string pOutputFile;
        [MarshalAs(UnmanagedType.LPStr)] public string pDataType;
    }

    [DllImport("winspool.Drv", EntryPoint = "OpenPrinterA", SetLastError = true, CharSet = CharSet.Ansi, ExactSpelling = true, CallingConvention = CallingConvention.StdCall)]
    public static extern bool OpenPrinter([MarshalAs(UnmanagedType.LPStr)] string szPrinter, out IntPtr hPrinter, IntPtr pd);

    [DllImport("winspool.Drv", EntryPoint = "ClosePrinter", SetLastError = true, ExactSpelling = true, CallingConvention = CallingConvention.StdCall)]
    public static extern bool ClosePrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "StartDocPrinterA", SetLastError = true, CharSet = CharSet.Ansi, ExactSpelling = true, CallingConvention = CallingConvention.StdCall)]
    public static extern bool StartDocPrinter(IntPtr hPrinter, Int32 level, [In, MarshalAs(UnmanagedType.LPStruct)] DOCINFOA di);

    [DllImport("winspool.Drv", EntryPoint = "EndDocPrinter", SetLastError = true, ExactSpelling = true, CallingConvention = CallingConvention.StdCall)]
    public static extern bool EndDocPrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "StartPagePrinter", SetLastError = true, ExactSpelling = true, CallingConvention = CallingConvention.StdCall)]
    public static extern bool StartPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "EndPagePrinter", SetLastError = true, ExactSpelling = true, CallingConvention = CallingConvention.StdCall)]
    public static extern bool EndPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.Drv", EntryPoint = "WritePrinter", SetLastError = true, ExactSpelling = true, CallingConvention = CallingConvention.StdCall)]
    public static extern bool WritePrinter(IntPtr hPrinter, IntPtr pBytes, Int32 dwCount, out Int32 dwWritten);

    public static void SendBytesToPrinter(string printerName, byte[] bytes, string docName)
    {
        IntPtr hPrinter = IntPtr.Zero;
        DOCINFOA di = new DOCINFOA();
        di.pDocName = string.IsNullOrEmpty(docName) ? "Kasir Nirwana Receipt" : docName;
        di.pDataType = "RAW";

        if (!OpenPrinter(printerName.Normalize(), out hPrinter, IntPtr.Zero))
        {
            throw new Exception("Gagal membuka printer '" + printerName + "' (Win32 error " + Marshal.GetLastWin32Error() + "). Pastikan nama printer sesuai list-printers.bat.");
        }

        IntPtr unmanagedBytes = IntPtr.Zero;
        try
        {
            if (!StartDocPrinter(hPrinter, 1, di))
            {
                throw new Exception("StartDocPrinter gagal (Win32 error " + Marshal.GetLastWin32Error() + ").");
            }

            try
            {
                if (!StartPagePrinter(hPrinter))
                {
                    throw new Exception("StartPagePrinter gagal (Win32 error " + Marshal.GetLastWin32Error() + ").");
                }

                try
                {
                    unmanagedBytes = Marshal.AllocCoTaskMem(bytes.Length);
                    Marshal.Copy(bytes, 0, unmanagedBytes, bytes.Length);

                    int written = 0;
                    if (!WritePrinter(hPrinter, unmanagedBytes, bytes.Length, out written))
                    {
                        throw new Exception("WritePrinter gagal (Win32 error " + Marshal.GetLastWin32Error() + ").");
                    }
                }
                finally
                {
                    EndPagePrinter(hPrinter);
                }
            }
            finally
            {
                EndDocPrinter(hPrinter);
            }
        }
        finally
        {
            if (unmanagedBytes != IntPtr.Zero)
            {
                Marshal.FreeCoTaskMem(unmanagedBytes);
            }
            ClosePrinter(hPrinter);
        }
    }
}
"@

function Write-Log {
    param([string]$Message, [string]$Level = "INFO")
    $ts = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
    $color = switch ($Level) {
        "OK"    { "Green" }
        "WARN"  { "Yellow" }
        "ERROR" { "Red" }
        default { "Cyan" }
    }
    Write-Host "[$ts] [$Level] $Message" -ForegroundColor $color
}

function Show-InstalledPrinters {
    Write-Host ""
    Write-Host "=== Daftar Printer Terinstall di Windows ===" -ForegroundColor Cyan
    try {
        $printers = Get-Printer | Select-Object Name, DriverName, PortName, PrinterStatus
        if ($printers) {
            $printers | Format-Table -AutoSize
        } else {
            Write-Host "Tidak ada printer terdeteksi." -ForegroundColor Yellow
        }
    } catch {
        Get-WmiObject -Class Win32_Printer | Select-Object Name, DriverName, PortName | Format-Table -AutoSize
    }
    Write-Host "Salin kolom 'Name' persis ke field 'printer_name' di config.json." -ForegroundColor Gray
    Write-Host ""
}

if ($ListPrinters) {
    Show-InstalledPrinters
    exit 0
}

function Save-Preview {
    param([string]$Kode, [string]$PreviewText)
    $previewDir = Join-Path $PSScriptRoot "previews"
    if (-not (Test-Path $previewDir)) {
        New-Item -ItemType Directory -Path $previewDir | Out-Null
    }
    $safeKode = ($Kode -replace '[^A-Za-z0-9\-_]', '_')
    $fileName = "{0}_{1}.txt" -f (Get-Date -Format "yyyyMMdd_HHmmss"), $safeKode
    $filePath = Join-Path $previewDir $fileName
    Set-Content -Path $filePath -Value $PreviewText -Encoding UTF8

    Write-Host ""
    Write-Host "+------------------------------------------------+" -ForegroundColor DarkGray
    Write-Host $PreviewText -ForegroundColor White
    Write-Host "+------------------------------------------------+" -ForegroundColor DarkGray
    Write-Log "Mode PREVIEW: struk disimpan ke $filePath" "OK"
}

function Load-Config {
    if (-not (Test-Path $ConfigPath)) {
        $examplePath = Join-Path $PSScriptRoot "config.example.json"
        if (Test-Path $examplePath) {
            Copy-Item $examplePath $ConfigPath
            Write-Log "File config.json belum ada, dibuat otomatis dari config.example.json." "WARN"
        } else {
            throw "File config.json tidak ditemukan di: $ConfigPath"
        }
    }

    $cfg = Get-Content -Path $ConfigPath -Raw -Encoding UTF8 | ConvertFrom-Json
    return $cfg
}

$config = Load-Config
$mode = if ($config.mode) { $config.mode.ToString().ToLower() } else { "preview" }
$printerName = if ($config.printer_name) { $config.printer_name.ToString() } else { "" }

if ($TestPrint) {
    $sampleText = @(
        "         KASIR NIRWANA          ",
        "         TES CETAK 58MM         ",
        "================================",
        "Nota: TEST-001",
        ("Tgl : " + (Get-Date -Format "dd-MM-yyyy HH:mm")),
        "Cust: Pengujian Lokal",
        "--------------------------------",
        "Contoh Item Barang",
        " 2 pcs x Rp15.000        Rp30.000",
        "--------------------------------",
        "TOTAL                    Rp30.000",
        "================================",
        "   Tes printer thermal sukses!  "
    ) -join "`n"

    $esc = [char]27
    $gs = [char]29
    $rawString = "${esc}@${sampleText}`n`n`n`n${gs}V$([char]66)$([char]0)"
    $rawBytes = [System.Text.Encoding]::ASCII.GetBytes($rawString)

    if ($mode -eq "printer") {
        if ([string]::IsNullOrWhiteSpace($printerName)) {
            throw "printer_name di config.json masih kosong. Jalankan list-printers.bat dulu."
        }
        Write-Log "Mengirim test print ke printer '$printerName'..."
        [RawPrinterHelper]::SendBytesToPrinter($printerName, $rawBytes, "Kasir Nirwana Test Print")
        Write-Log "Test print berhasil dikirim ke '$printerName'." "OK"
    } else {
        Save-Preview -Kode "TEST-001" -PreviewText $sampleText
    }
    exit 0
}

$serverUrl = ($config.server_url.ToString()).TrimEnd("/")
$token = $config.token.ToString()
$pollMs = if ($config.poll_interval_ms -and [int]$config.poll_interval_ms -ge 500) { [int]$config.poll_interval_ms } else { 1500 }

if ([string]::IsNullOrWhiteSpace($serverUrl) -or [string]::IsNullOrWhiteSpace($token) -or $token -eq "ganti-dengan-THERMAL_PRINT_AGENT_TOKEN") {
    Write-Log "Silakan isi 'server_url' dan 'token' (sesuai THERMAL_PRINT_AGENT_TOKEN di .env server) pada config.json." "ERROR"
    exit 1
}

if ($mode -eq "printer" -and [string]::IsNullOrWhiteSpace($printerName)) {
    Write-Log "Mode 'printer' aktif tetapi 'printer_name' kosong. Jalankan list-printers.bat lalu isi config.json." "ERROR"
    exit 1
}

$headers = @{
    "Authorization" = "Bearer $token"
    "Accept"        = "application/json"
}

Write-Host ""
Write-Host "==============================================" -ForegroundColor Cyan
Write-Host "  KASIR NIRWANA - THERMAL PRINT AGENT" -ForegroundColor Cyan
Write-Host "==============================================" -ForegroundColor Cyan
Write-Log "Server   : $serverUrl"
Write-Log "Mode     : $mode $(if ($mode -eq 'printer') { "(Printer: $printerName)" } else { '(Simulasi Lokal)' })"
Write-Log "Interval : ${pollMs}ms"

try {
    $health = Invoke-RestMethod -Method Get -Uri "$serverUrl/api/print-agent/health" -Headers $headers -TimeoutSec 10
    Write-Log "Koneksi server OK! Antrean pending saat ini: $($health.pending_count)" "OK"
} catch {
    Write-Log "Gagal cek koneksi awal ke server: $($_.Exception.Message)" "WARN"
    Write-Log "Agent tetap berjalan dan akan mencoba ulang otomatis..." "WARN"
}

Write-Host "Tekan Ctrl+C untuk menghentikan agent." -ForegroundColor Gray
Write-Host ""

while ($true) {
    try {
        $res = Invoke-RestMethod -Method Post -Uri "$serverUrl/api/print-agent/jobs/next" -Headers $headers -TimeoutSec 15
        if ($null -ne $res -and $null -ne $res.job) {
            $job = $res.job
            Write-Log "Menerima antrean #$($job.id) ($($job.kode_transaksi), $($job.paper_width)mm)..."

            try {
                if ($mode -eq "printer") {
                    $bytes = [Convert]::FromBase64String($job.payload_base64)
                    [RawPrinterHelper]::SendBytesToPrinter($printerName, $bytes, "Struk $($job.kode_transaksi)")
                    Write-Log "Struk #$($job.id) ($($job.kode_transaksi)) tercetak ke '$printerName'." "OK"
                } else {
                    Save-Preview -Kode $job.kode_transaksi -PreviewText $job.preview_text
                }

                Invoke-RestMethod -Method Post -Uri "$serverUrl/api/print-agent/jobs/$($job.id)/complete" -Headers $headers -TimeoutSec 10 | Out-Null
            } catch {
                $errMsg = $_.Exception.Message
                Write-Log "Gagal mencetak #$($job.id): $errMsg" "ERROR"
                try {
                    $failBody = @{ error_message = $errMsg } | ConvertTo-Json -Compress
                    Invoke-RestMethod -Method Post -Uri "$serverUrl/api/print-agent/jobs/$($job.id)/fail" -Headers $headers -ContentType "application/json" -Body $failBody -TimeoutSec 10 | Out-Null
                } catch {
                    Write-Log "Gagal melapor status error ke server: $($_.Exception.Message)" "WARN"
                }
            }

            if ($Once) {
                break
            }
            continue
        }
    } catch {
        Write-Log "Gangguan koneksi server: $($_.Exception.Message)" "WARN"
        if ($Once) {
            exit 1
        }
        Start-Sleep -Milliseconds ([Math]::Max(3000, $pollMs))
        continue
    }

    if ($Once) {
        Write-Log "Tidak ada antrean cetak pending."
        break
    }

    Start-Sleep -Milliseconds $pollMs
}
