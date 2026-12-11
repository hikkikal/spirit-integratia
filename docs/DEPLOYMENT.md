# Panduan Build, Migrasi Database & Deployment Integrasia

## 1. Prasyarat Server Produksi

- **Web Server:** Nginx + PHP-FPM 8.3+ *(jangan jalankan `php artisan serve` di produksi: sinkronisasi penuh ratusan dosen berjalan sebagai proses PHP terpisah di latar belakang)*
- **Ekstensi PHP Wajib:** `pdo_pgsql`, `pgsql`, `zip`, `fileinfo`, `curl`, `mbstring`, `openssl`, `xml`
- **Konfigurasi `php.ini`:**
  ```ini
  extension=pdo_pgsql
  extension=pgsql
  extension=zip
  extension=fileinfo
  upload_max_filesize = 20M
  post_max_size = 25M
  max_execution_time = 300
  ```
- **Database:** PostgreSQL 14+
- **Jaringan:** Server backend harus dapat menjangkau jaringan internal PNJ (`dev-id.pnj.ac.id` / `id.pnj.ac.id`, `dev-api.pnj.ac.id` / `api.pnj.ac.id`, dan host SISTER). Open API PNJ hanya dapat dijangkau dari jaringan PNJ; server di luar jaringan itu tidak akan bisa menyinkronkan Personalia, Academia, dan AcademiaV2 kecuali TIK PNJ membuka aksesnya (lihat bagian 7).

## 2. Build Frontend Produksi

1. Siapkan `frontend/.env.production`:
   ```env
   VITE_AUTH_MODE=sso
   VITE_USE_MOCK=false
   VITE_API_URL=https://api-integrasia.pnj.ac.id
   ```
2. Build aset statis:
   ```bash
   cd frontend
   npm ci
   npm run build
   ```
3. Sajikan folder `frontend/dist/` di Nginx dengan *fallback* SPA:
   ```nginx
   location / {
       try_files $uri $uri/ /index.html;
   }
   ```

## 3. Setup Backend Produksi

```bash
cd backend
composer install --no-dev --optimize-autoloader
php artisan config:cache
php artisan route:cache
```

Variabel `backend/.env` produksi (sesuaikan domain):
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api-integrasia.pnj.ac.id
FRONTEND_URL=https://integrasia.pnj.ac.id

LOGIN_LOKAL=false
OIDC_VERIFY_TLS=true
OIDC_LOG_CLAIMS=false
OIDC_REDIRECT_URI=https://integrasia.pnj.ac.id/auth/callback
ACADEMIA_VERIFY_TLS=true

# Cookie sesi lintas subdomain / domain
SESSION_DRIVER=file
SESSION_DOMAIN=.pnj.ac.id
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SANCTUM_STATEFUL_DOMAINS=integrasia.pnj.ac.id
CACHE_STORE=file
```

Hal yang **tidak** otomatis mengikuti `.env`:
- `backend/config/cors.php` menetapkan `allowed_origins` ke `http://localhost:3000`. Ubah ke domain frontend produksi (mis. aktifkan baris `env('FRONTEND_URL', ...)` yang dikomentari dan hapus baris localhost) sebelum `config:cache`.
- Daftarkan `OIDC_REDIRECT_URI` dan alamat logout frontend sebagai redirect URI klien OIDC di SSO PNJ (hubungi TIK PNJ). Tanpa itu login SSO ditolak.
- Pastikan user PHP-FPM (`www-data`) memiliki izin tulis ke `backend/storage/logs/`, `backend/storage/framework/`, dan `backend/storage/app/perdir/`.
- Setelah memasang rute baru (mis. `GET /admin/sinkron/{id}/baris`), jalankan `php artisan route:clear` (atau `route:cache` ulang).

## 4. Alur Database PostgreSQL

> **Penting:** Jangan pernah menjalankan `php artisan migrate`. Detail isi skrip ada di [`db/README.md`](../db/README.md).

### Pembaruan Database yang Sudah Berjalan
1. Backup terlebih dahulu:
   ```bash
   pg_dump -U postgres -h 127.0.0.1 -Fc integrasia > backup_integrasia_$(date +%Y%m%d_%H%M).dump
   ```
2. Jalankan skrip penyelarasan skema lengkap sampai migrasi 16 (`db/integrasia_db.sql`):
   ```bash
   export PGCLIENTENCODING=UTF8
   psql -U postgres -h 127.0.0.1 -d integrasia -f db/integrasia_db.sql
   ```
   *(Skrip ini idempoten, aman dijalankan di HeidiSQL maupun `psql`, dan tidak menghapus data pengguna atau hasil sinkronisasi. Ia membangun ulang seluruh *view*, jadi ada jeda singkat saat *view* belum ada.)*
3. Jalankan **Hitung ulang honor** (atau sinkronisasi penuh) supaya ringkasan semester mengikuti aturan terbaru, dan sinkronisasi SISTER bila jurusan dosen perlu terisi kembali setelah migrasi 15.

### Instalasi Database Kosong (Dari Nol)
`db/integrasia_db.sql` hanya menyelaraskan database yang sudah memiliki tabel dasar. Skema dasar (`schema.sql`) dan `seed.sql` belum ada di repositori (CHANGELOG `#3`), jadi database kosong belum bisa dibangun hanya dari berkas di repo ini. Setelah tabel dasar tersedia, jalankan `db/integrasia_db.sql`, isi data referensi minimal dan akun SSO pertama sesuai [`db/README.md`](../db/README.md).

## 5. Operasional Sinkronisasi & Penjadwalan

- **Sinkronisasi Penuh (Personalia + Academia + SISTER + Hitung Honor):** Dijalankan melalui tombol **Sinkronisasi Data** oleh Admin Input yang login lewat **SSO PNJ** (minimal sisa sesi token 10 menit). Aplikasi menjalankan `php artisan sinkron:sister --id-sinkron=...` sebagai proses terpisah. Sinkronisasi Academia dapat memakan waktu lebih dari satu jam untuk seluruh dosen.
- **Hitung Ulang CLI (tanpa menarik ulang API):**
  ```bash
  php artisan honor:hitung 20252
  ```
- **Log Proses Latar** (`backend/storage/logs/`): `sinkron.log` (log berformat per sinkronisasi, dibaca panel log dashboard), `sinkron_keluar.log` (keluaran proses), dan `sinkron_galat.log` (galat proses, hanya pada Windows). Bila panel log di dashboard kosong, pastikan rute `GET /api/admin/sinkron/{id}/baris` terpasang, berkas log bisa ditulis, dan sinkronisasi dimulai setelah berkas terbaru terpasang.
- **Proses macet:** Sinkronisasi yang prosesnya mati (restart server, deploy ulang) ditutup otomatis sebagai gagal setelah denyutnya berhenti; jalankan ulang dari tombol.

## 6. Prosedur Rollback

1. Aktifkan mode pemeliharaan: `cd backend && php artisan down`
2. Kembalikan kode ke commit/tag stabil sebelumnya: `git checkout <tag-stabil>` lalu `php artisan config:cache && php artisan route:cache`.
3. Jika perlu memulihkan database:
   ```bash
   pg_restore -U postgres -h 127.0.0.1 --clean --if-exists -d integrasia backup_integrasia_YYYYMMDD_HHMM.dump
   ```
4. Aktifkan kembali layanan: `php artisan up`

## 7. Hosting Terpisah (mis. Vercel untuk Frontend, Railway untuk Backend)

Pola ini bisa dipakai untuk **staging**, dengan catatan berikut.

| Hal | Yang perlu diperhatikan |
| :--- | :--- |
| Akses Open API PNJ | Server di luar jaringan PNJ kemungkinan besar tidak dapat menjangkau `dev-api.pnj.ac.id` / `api.pnj.ac.id`. Konfirmasikan ke TIK PNJ (buka akses/whitelist IP atau gunakan VPN) sebelum mengandalkan sinkronisasi. Alternatif: jalankan sinkronisasi dari server/laptop di jaringan PNJ yang menulis ke database yang sama. |
| SSO | Daftarkan domain frontend (`OIDC_REDIRECT_URI` dan alamat logout) ke TIK PNJ. |
| CORS & cookie | Ubah `allowed_origins` di `config/cors.php`; set `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN`, `SESSION_SECURE_COOKIE=true`, dan `SESSION_SAME_SITE` sesuai domain (domain berbeda total membutuhkan `none` + `Secure`, atau pakai subdomain dari domain yang sama). Frontend memakai `VITE_API_URL` ke domain backend. |
| Proses latar & log | Sinkronisasi berjalan sebagai proses terpisah yang bisa mati saat deploy/restart. Penyimpanan disk platform seperti Railway bersifat sementara, jadi `storage/logs/` (termasuk `sinkron.log`) hilang tiap deploy kecuali memakai volume persisten. Dokumen Perdir di `storage/app/perdir/` juga membutuhkan volume persisten. |
| Rahasia | Jangan commit `.env`. Putar (ganti) kredensial yang pernah terekspos (client secret OIDC, kata sandi database, kredensial SISTER) sebelum deploy. |
| Data | Aplikasi menyimpan data honor, golongan, dan identitas dosen. Pastikan lokasi hosting disetujui PNJ sebelum data asli dimasukkan. |
| Akun lokal | Matikan dengan `LOGIN_LOKAL=false` dan hapus akun demo bila ada. |
