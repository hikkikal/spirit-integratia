# Integratia – Backend API

REST API berbasis **Laravel 13 (PHP 8.3+)** dan **Laravel Sanctum 4** (sesi cookie stateful) dengan lapisan kueri PostgreSQL terpusat (`app/Support/Kueri.php`) dan formatter respons (`app/Support/Bentuk.php`).

## Prasyarat PHP & Ekstensi

Pastikan ekstensi berikut aktif di `php.ini` yang dipakai server (`php --ini`):
- `pdo_pgsql`, `pgsql` (koneksi PostgreSQL)
- `zip` (wajib untuk ekspor laporan Excel `.xlsx` via `ZipArchive`)
- `fileinfo` (validasi MIME unggahan Perdir PDF)
- `curl`, `mbstring`, `openssl`, `xml`

Pengaturan unggahan `php.ini`:
```ini
upload_max_filesize = 20M
post_max_size = 25M
max_execution_time = 300
```

## Konfigurasi `.env`

Salin `.env.example` menjadi `.env`, jalankan `php artisan key:generate`, lalu sesuaikan variabel berikut (jangan pernah commit `.env`):

```env
APP_ENV=local
APP_URL=http://localhost:8000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=integratia
DB_USERNAME=postgres
DB_PASSWORD=

SESSION_DRIVER=file
SESSION_DOMAIN=localhost
CACHE_STORE=file
QUEUE_CONNECTION=sync
SANCTUM_STATEFUL_DOMAINS=localhost:8081

# Autentikasi lokal (set false di produksi jika hanya memakai SSO)
LOGIN_LOKAL=true

# SSO PNJ (OpenID Connect: Authorization Code + PKCE)
OIDC_ISSUER=https://dev-id.pnj.ac.id/cas/oidc
OIDC_CLIENT_ID=
OIDC_CLIENT_SECRET=
OIDC_REDIRECT_URI=http://localhost:8081/auth/callback
OIDC_SCOPES="openid profile email publicacademia.read publicpersonalia.read"
OIDC_VERIFY_TLS=true

# SISTER (kosongkan SISTER_BASE_URL untuk mode simulasi)
SISTER_BASE_URL=
SISTER_USERNAME=
SISTER_PASSWORD=
SISTER_ID_PENGGUNA=

# Open API PNJ (menggunakan access token SSO pengguna yang sedang login)
PNJ_API_URL=https://dev-api.pnj.ac.id
ACADEMIA_SISA_TOKEN=600
ACADEMIA_VERIFY_TLS=true
```

> **Catatan:** Jangan jalankan `php artisan migrate`. Skema database dikelola di folder `../db/`.

## Arsitektur Modul (`app/Support/`)

- **`SinkronPersonalia.php`** — Menarik jurusan/prodi (`/academia/public/jurusan`, `/program-studi`), tarif honor (`/personalia/public/ref/tarif-honor`), referensi jabatan struktural DT/DS (`/personalia/public/ref/jabstruk`), serta daftar & detail pegawai pendidik (`/personalia/public/pegawai`) beserta pencatatan `riwayat_kepegawaian`.
- **`SinkronAkademik.php`** — Menarik distribusi SKS (`/academia/public/distribusi-sks-dosen`), kelas kuliah, rencana jadwal, kalender akademik (kebal 403), dan rekap penghasilan (`/academia/public/rekap-penghasilan-dosen-bydosen`) untuk seluruh dosen aktif dari Personalia.
- **`SinkronSister.php`** — Menarik validasi beban lebih BKD (`/bkd/ajar`, `/bkd/laporan_akhir_bkd`) dan kelebihan non-pengajaran (`/bimbingan_mahasiswa`, `/pengujian_mahasiswa`, `/bkd/tunjang`). Endpoint pengajaran, tugas tambahan, dan jabfung SISTER otomatis dilewati.
- **`SinkronLog.php`** — Format log seragam 22 endpoint terurut (`URUTAN`: Personalia → Academia → SISTER → Hitung Honor).
- **`TokenSso.php`** — Menitipkan access token SSO terenkripsi melalui cache (dibaca sekali) ke proses sinkronisasi latar belakang.
- **`HonorMinggu.php`, `HitungHonor.php`, `HitungNonPengajaran.php`** — Mesin perhitungan honor mingguan (tarif Personalia + riwayat tanggal acuan Senin) dan non-pengajaran SBM 23/2026.
- **`Oidc.php` & `SsoPencocok.php`** — Alur OIDC PKCE dan pengikatan identitas permanen `sso_sub`.
- **`Ekspor/Xlsx.php` & `Ekspor/Pdf.php`** — Pembuat laporan Excel (memakai `ZipArchive` murni tanpa library berat) dan PDF.

## Perintah Artisan CLI

```bash
# Sinkronisasi SISTER manual (memakai daftar dosen Personalia yang sudah ada di DB)
php artisan sinkron:sister [20252] [--id-sdm=UUID] [--maks=3]

# Hitung ulang honor pengajaran mingguan & non-pengajaran dari data DB
php artisan honor:hitung [20252]

# Mengatur password akun lokal (minimal 12 karakter)
php artisan integratia:atur-password <username>

# Pengelolaan pola kelas kerja sama
php artisan pola-kelas:cek
```

> **Catatan Token SSO:** Karena Open API Personalia & Academia memakai access token SSO pengguna yang sedang login, sinkronisasi lengkap (Personalia + Academia + SISTER + Hitung Honor) dijalankan lewat tombol **Sinkronisasi Data** di aplikasi setelah login via SSO PNJ.

## Pengujian (`uji/`)

```bash
PGHOST=127.0.0.1 PGUSER=postgres PGPASSWORD=... php uji/uji_kueri.php
php uji/uji_hitung.php
php uji/uji_pola.php
```
