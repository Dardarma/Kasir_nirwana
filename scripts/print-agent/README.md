# Kasir Nirwana — Windows Thermal Print Agent

Print Agent ringan berbasis **Windows PowerShell bawaan** (tidak perlu install Node.js, Python, atau PHP di PC produksi).

## 1. Pengujian Lokal (Tanpa Printer Fisik)
1. Salin `config.example.json` menjadi `config.json`.
2. Pastikan di `.env` server Laravel sudah diisi:
   ```env
   THERMAL_PRINT_ENABLED=true
   THERMAL_PRINT_AGENT_TOKEN=isi-token-rahasia-kamu
   THERMAL_PRINT_PAPER_WIDTH=58
   ```
3. Isi `config.json`:
   ```json
   {
     "server_url": "http://127.0.0.1:8000",
     "token": "isi-token-rahasia-kamu",
     "mode": "preview",
     "printer_name": "POS-58",
     "poll_interval_ms": 1500
   }
   ```
4. Klik dua kali **`test-print.bat`** untuk melihat contoh preview struk 58mm di layar (dan tersimpan di folder `previews/`).
5. Klik dua kali **`start-print-agent.bat`**, lalu klik **Cetak Thermal** dari halaman Kasir (bisa dari browser laptop atau HP dalam 1 Wi-Fi).

## 2. Setup di PC Standby Area Produksi (Printer Fisik USB)
1. Download `scripts/kasir-nirwana-print-agent.zip` langsung dari GitHub lalu ekstrak.
2. Install driver printer thermal USB (mis. Eppos EP58M / Xprinter) di Windows.
3. Klik dua kali **`list-printers.bat`** untuk melihat nama printer persis yang terdaftar di Windows.
4. Salin `config.example.json` menjadi `config.json`, lalu ubah:
   * `"server_url"` -> URL server asli (mis. `https://kasir.domainkamu.com`)
   * `"token"` -> sama persis dengan `THERMAL_PRINT_AGENT_TOKEN` di `.env` server
   * `"mode"` -> ubah ke `"printer"`
   * `"printer_name"` -> nama printer dari langkah 3
5. Klik dua kali **`test-print.bat`** untuk memastikan printer fisik langsung mencetak.
6. Klik dua kali **`install-startup.bat`** agar Print Agent otomatis berjalan setiap PC dinyalakan, lalu jalankan **`start-print-agent.bat`**.
