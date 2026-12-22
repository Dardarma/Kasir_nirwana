# Kasir Nirwana — Cetak Struk Thermal Otomatis

Aplikasi ini sudah dilengkapi **Windows Thermal Print Agent** agar tombol **Simpan dan Cetak Struk** langsung mencetak ke printer thermal tanpa popup dialog print browser.

> Panduan teknis lengkap agent juga tersedia di [`scripts/print-agent/README.md`](scripts/print-agent/README.md) dan paket siap ekstrak di [`scripts/kasir-nirwana-print-agent.zip`](scripts/kasir-nirwana-print-agent.zip).

## 1. Konfigurasi di Server Laravel (`.env`)

Tambahkan baris berikut di file `.env` server (lokal atau hosting/VPS):

```env
THERMAL_PRINT_ENABLED=true
THERMAL_PRINT_AGENT_TOKEN=ganti-dengan-token-rahasia-bebas
THERMAL_PRINT_PAPER_WIDTH=58
THERMAL_PRINT_AUTO_CUT=true
```

- Ubah `THERMAL_PRINT_PAPER_WIDTH` ke `80` jika menggunakan kertas 80mm.
- Ubah `THERMAL_PRINT_AUTO_CUT=false` jika printer tidak memiliki auto-cutter.
- Pastikan migrasi database sudah dijalankan (`php artisan migrate`).
- Bersihkan/refresh config cache:
  ```bash
  php artisan config:clear
  ```

## 2. Setup Print Agent di PC Windows (Printer USB)

Gunakan folder [`scripts/print-agent`](scripts/print-agent) (atau ekstrak `scripts/kasir-nirwana-print-agent.zip` jika dipasang di PC lain).

1. **Cek nama persis printer di Windows**
   Jalankan **`list-printers.bat`**, lalu salin nilai di kolom **`Name`**.
2. **Buat `config.json`**
   Salin `config.example.json` menjadi `config.json`, lalu sesuaikan:
   ```json
   {
     "server_url": "http://127.0.0.1:8000",
     "token": "ganti-dengan-token-rahasia-bebas",
     "mode": "printer",
     "printer_name": "NAMA_PRINTER_DARI_LIST_PRINTERS",
     "poll_interval_ms": 1500
   }
   ```
   - `server_url`: URL aplikasi kasir (mis. `https://kasir.domainkamu.com`).
   - `token`: harus sama persis dengan `THERMAL_PRINT_AGENT_TOKEN` di `.env` server.
   - `mode`: wajib `"printer"` (bukan `"preview"`).
3. **Tes cetak**
   Jalankan **`test-print.bat`** untuk memastikan struk tes langsung keluar dari printer fisik.
4. **Jalankan agent & auto-start**
   - Jalankan **`start-print-agent.bat`** dan pastikan muncul log `Koneksi server OK!`.
   - Jalankan **`install-startup.bat`** agar Print Agent otomatis aktif setiap PC dinyalakan ulang.

## 3. Alur Saat Kasir Mencetak Struk

1. Kasir klik **Simpan dan Cetak** → **Simpan dan Cetak Struk**.
2. Aplikasi menyimpan transaksi dan mengirim request ke `POST /kasir/{id}/nota`.
3. Server membuat antrean ESC/POS di tabel `print_jobs`.
4. Print Agent mengambil antrean tiap 1,5 detik lalu langsung mencetak ke printer Windows.

> **Catatan:** Print Agent mengirim data **RAW ESC/POS** (cocok untuk printer thermal seperti Eppos, Xprinter, POS-58/80).

---

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
