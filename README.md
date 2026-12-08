# CODEVA TECH — DiagnoLap

Aplikasi web layanan servis dan sistem pakar diagnosis kerusakan laptop menggunakan metode **Forward Chaining**. Project skripsi ini menyediakan halaman diagnosis untuk pengunjung serta portal admin dan teknisi untuk mengelola basis pengetahuan dan melihat hasil diagnosis.

## Fitur

- Landing page layanan servis laptop CODEVA TECH.
- Diagnosis berdasarkan gejala, dengan pilihan merek/model laptop atau informasi manual.
- Pencocokan aturan dengan kondisi gejala positif dan negasi, disertai hasil kerusakan, penyebab, dan solusi.
- Pengelolaan kategori, gejala, kerusakan, penyebab, solusi, dan aturan diagnosis oleh admin.
- Katalog merek dan model laptop.
- Portal teknisi untuk melihat basis pengetahuan dan riwayat diagnosis.
- Riwayat diagnosis dan unduh laporan PDF khusus teknisi.
- Dashboard, analisis kerusakan, pengelolaan pengguna, dan pencatatan aktivitas.
- Pembatasan akses berdasarkan peran admin/teknisi dan rate limiting untuk login serta diagnosis.
- Service Tracking: teknisi membuat tiket manual/dari diagnosis, memperbarui enam tahap pengerjaan, dan membagikan tautan tracking guest.

## Teknologi

| Bagian | Teknologi |
| --- | --- |
| Backend | PHP 8.2+, Laravel 12 |
| Tampilan | Blade, CSS, JavaScript, SweetAlert2 |
| Tooling frontend | Vite 7, Tailwind CSS 4 |
| Database | SQLite untuk setup awal; konfigurasi MySQL tersedia |
| Laporan PDF | barryvdh/laravel-dompdf |
| Pengujian | PHPUnit 11 |

## Kebutuhan

- PHP 8.2 atau lebih baru beserta ekstensi yang diminta Composer, termasuk PDO SQLite untuk setup awal.
- Composer 2.
- Node.js 22.12+ dan npm untuk tooling frontend.
- Git.

Jika memakai XAMPP, pastikan PHP CLI mengarah ke versi yang sesuai dan ekstensi SQLite aktif. MySQL dari XAMPP bersifat opsional jika menggunakan konfigurasi SQLite bawaan.

## Instalasi lokal

### 1. Clone dan pasang dependency

```bash
git clone https://github.com/ilhamramdhani04/codevatech.git
cd codevatech
composer install
```

### 2. Siapkan environment

Salin file contoh jika `.env` belum dibuat oleh Composer.

PowerShell:

```powershell
Copy-Item .env.example .env
```

Linux/macOS:

```bash
cp .env.example .env
```

Lalu buat application key:

```bash
php artisan key:generate
```

### 3. Siapkan database dan data awal

Secara default, `.env.example` memakai SQLite. Buat file database kosong jika belum ada:

```bash
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
```

Seeder mengisi basis pengetahuan, katalog laptop, dan akun demo. Jalankan pada database lokal baru; seeder akun memakai `updateOrCreate` sehingga dapat mengatur ulang akun demo yang sudah ada.

Untuk memakai MySQL, buat database kosong terlebih dahulu, lalu sesuaikan bagian berikut di `.env` sebelum menjalankan migrasi:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=codevatech
DB_USERNAME=root
DB_PASSWORD=
```

### 4. Build aset dan jalankan aplikasi

```bash
npm ci
npm run build
php artisan serve
```

Buka **http://127.0.0.1:8000**. Untuk mengerjakan aset frontend, jalankan `npm run dev` di terminal terpisah.

Jika menggunakan Apache/XAMPP, arahkan document root atau VirtualHost ke folder **`public/`**, aktifkan rewrite, dan sesuaikan `APP_URL`. Folder `storage/` dan `bootstrap/cache/` harus dapat ditulis oleh proses PHP.

## Akun demo lokal

Login melalui **`/admin/login`** untuk kedua peran.

| Peran | Email | Password | Portal |
| --- | --- | --- | --- |
| Admin | `admin@diagnolap.com` | `password123` | `/admin` |
| Teknisi | `teknisi@diagnolap.com` | `password123` | `/teknisi` |

Akun ini dibuat oleh seeder untuk pengembangan. Ganti password sebelum aplikasi digunakan di server publik dan hindari menjalankan seeder akun demo pada database production.

## Alur diagnosis

1. Pengunjung membuka `/diagnosis` dan memilih gejala yang dialami.
2. Sistem membandingkan pilihan tersebut dengan kondisi setiap aturan dalam basis pengetahuan.
3. Aturan cocok jika seluruh gejala positif dipilih dan seluruh gejala negasi tidak dipilih.
4. Sistem menampilkan kerusakan yang cocok beserta penyebab dan solusi, lalu menyimpan riwayat diagnosis.

Mesin inferensi berada di [`app/Services/ForwardChainingService.php`](app/Services/ForwardChainingService.php).

## Service Tracking

Menu **Service Tracking** berada di portal teknisi (`/teknisi/service`). Setiap teknisi mengelola tiket yang dibuatnya sendiri. Tiket dapat dibuat manual atau melalui **Buat tiket servis** pada detail riwayat diagnosis. Satu diagnosis maksimal memiliki satu tiket; tiket manual tidak memerlukan diagnosis.

Tahapan: **Laptop diterima → Dalam pemeriksaan → Dalam perbaikan → Quality Control → Siap diambil → Diserahkan**. QC yang belum lolos dapat kembali ke Dalam perbaikan. Setelah Diserahkan, tiket ditutup. Halaman guest menampilkan status dan catatan terbaru, tanpa timeline riwayat lengkap. Perubahan dicatat pada `activity_logs` existing.

Tambahan skema hanya tabel `service_tickets`, dengan FK wajib `teknisi_id → users.id` (hapus akun dibatasi) dan FK nullable/unique `diagnosis_history_id → diagnosis_histories.id` (hapus permanen diagnosis mengosongkan relasi). Data penerimaan disimpan langsung pada tiket. Akun admin dan guest tidak dapat membuat atau memperbarui tiket.

Teknisi menyalin tautan rahasia dari detail tiket. Guest membukanya tanpa login; halaman mengecek status setiap 5 detik saat terlihat, menjeda saat tab tersembunyi, memperlambat percobaan saat koneksi gagal, dan berhenti otomatis setelah Diserahkan. Tombol Perbarui sekarang tetap tersedia. Endpoint status hanya mengirim status, label, catatan, dan waktu pembaruan.

Token akses diturunkan dengan HMAC-SHA256 dari nomor tiket dan APP_KEY, sehingga tautan yang sama dapat disalin ulang tanpa menyimpan token mentah atau menambah kolom. Hanya SHA-256 token disimpan pada `tracking_token_hash`. Pertahankan APP_KEY; menggantinya mengubah tautan yang dihasilkan. Halaman tracking memakai `no-store`, `no-referrer`, `noindex`, serta rate limiter tersendiri. Batasi akses log web server dan hindari pencatatan/pengiriman URL tracking ke analytics karena tautan memberikan hak baca tiket.

Untuk database lokal yang sudah ada, jalankan migration tambahan setelah memeriksa koneksi database:

```bash
php artisan migrate --path=database/migrations/2026_12_08_000001_create_service_tickets_table.php
```

Panduan upgrade Hostinger ada pada [dokumentasi deployment](docs/hostinger-deployment.md). Migration tidak mengubah riwayat diagnosis lama menjadi tiket dan tidak memerlukan seeder.

## Pengujian

```bash
php artisan test
```

Konfigurasi di `phpunit.xml` menggunakan SQLite `:memory:`. Pengujian mencakup login, otorisasi, pengelolaan pengguna/kategori, alur diagnosis, dan akses laporan PDF. Endpoint cetak serta ekspor CSV saat ini dinonaktifkan (HTTP 403).

Status verifikasi terbaru: **26 test lolos, 70 assertion, 0 gagal** dengan `php artisan test --compact` (PHP 8.2, SQLite in-memory). Build frontend juga berhasil saat persiapan repository.

Lima kegagalan sebelumnya diperbaiki dengan menyesuaikan test terhadap perilaku aplikasi:

| Test sebelumnya | Perbaikan dan hasil yang diperiksa |
| --- | --- |
| Cetak riwayat admin/teknisi | Memastikan HTTP 403 melalui portal masing-masing karena fitur dinonaktifkan |
| Ekspor CSV | Memastikan HTTP 403 untuk admin dan teknisi melalui portal masing-masing |
| Unduh PDF teknisi | Menggunakan `/teknisi/riwayat/{id}/pdf`, memeriksa HTTP 200, tipe konten, nama unduhan, dan signature `%PDF-` |
| Halaman login | Memeriksa nama CODEVA TECH yang ditampilkan saat ini |
| Dashboard dan riwayat teknisi | Menggunakan `/teknisi` dan `/teknisi/riwayat` |

Empat test tambahan memeriksa redirect login teknisi ke portalnya, larangan akses teknisi ke dashboard/riwayat admin, larangan unduh PDF oleh admin, dan redirect tamu ke login saat mencoba unduh PDF. Perbaikan ini mengubah test dan dokumentasi; aturan akses serta fitur aplikasi tetap sama.

## Struktur project

```text
app/
  Http/Controllers/    Controller halaman publik dan panel
  Http/Middleware/    Autentikasi, peran, dan header keamanan
  Models/             Model data
  Services/           Mesin inferensi Forward Chaining
database/
  migrations/         Struktur database
  seeders/            Basis pengetahuan, katalog, dan akun demo
public/               Entry point, gambar, dan aset statis
resources/            Blade, CSS, dan JavaScript
routes/web.php        Route publik, admin, dan teknisi
tests/                Pengujian unit dan fitur
```

Dokumentasi tambahan:

- [PRD](prd.md)
- [Basis pengetahuan](knowledge-base.md)
- [ERD](ERD.md)
- [Struktur database](struktur_db.md)
- [Analisis struktur database](hasil_analisis_struktur_db.md)
- [Skenario pengujian diagnosis](test-case-diagnosa.md)
- [Kebutuhan production](prod-requirement.md)

Dokumen kebutuhan dan rancangan dapat memuat rencana pengembangan. Perilaku aplikasi saat ini mengacu pada source code.

## Deployment

Untuk CI/CD GitHub Actions ke Hostinger melalui SSH, lihat [panduan deployment Hostinger](docs/hostinger-deployment.md). Workflow menjalankan test dan build sebelum deployment; deployment ke server tetap nonaktif sampai `HOSTINGER_DEPLOY_ENABLED=true` dan koneksi server dikonfigurasi. Sebelum aktivasi, script membuat backup privat lalu menjalankan hanya migration tambahan Service Tracking jika belum diterapkan. Migrasi pending lainnya dan seeder tidak dijalankan otomatis.

Siapkan `.env` khusus server dengan `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, application key, dan koneksi database yang sesuai. Web server harus mengarah ke `public/`.

Script [`deploy.sh`](deploy.sh) disediakan untuk pembaruan deployment Linux yang sudah disiapkan. Script menarik branch `main`, memasang dependency PHP, membangun cache, menjalankan migrasi, dan membangun aset jika npm tersedia. Backup database terlebih dahulu. Jika script berhenti saat maintenance, selesaikan error lalu jalankan `php artisan up`.

## File yang tidak diunggah

`.gitignore` mengecualikan environment rahasia (`.env` dan variannya), dependency (`vendor/`, `node_modules/`), database lokal/dump SQL, file unggahan, log, session, cache, hasil build, dan konfigurasi editor lokal.

`.env.example`, `composer.lock`, `package-lock.json`, migrasi, seeder, source code, gambar/aset statis, dan placeholder direktori Laravel tetap disertakan agar project dapat dipasang ulang setelah clone. Data lokal dan riwayat diagnosis tidak ikut diunggah.
