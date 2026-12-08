# Panduan Build, Migrasi Database & Deployment Integratia

## 1. Prasyarat Server Produksi

- **Web Server:** Nginx + PHP-FPM 8.3+ *(jangan jalankan `php artisan serve` di produksi karena sinkronisasi penuh ratusan dosen berjalan di proses latar belakang)*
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
- **Jaringan:** Server backend harus dapat menjangkau jaringan internal PNJ (`dev-id.pnj.ac.id` / `id.pnj.ac.id`, `dev-api.pnj.ac.id` / `api.pnj.ac.id`, dan host SISTER).

## 2. Build Frontend Produksi

1. Siapkan `frontend/.env.production`:
   ```env
   VITE_AUTH_MODE=sso
   VITE_USE_MOCK=false
   VITE_API_URL=https://api-integratia.pnj.ac.id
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

Pastikan variabel keamanan produksi di `backend/.env`:
```env
APP_ENV=production
APP_DEBUG=false
LOGIN_LOKAL=false
OIDC_VERIFY_TLS=true
OIDC_LOG_CLAIMS=false
ACADEMIA_VERIFY_TLS=true
CACHE_STORE=file
SESSION_DRIVER=file
```
Pastikan user PHP-FPM (`www-data`) memiliki izin tulis ke `backend/storage/logs/`, `backend/storage/framework/`, dan `backend/storage/app/perdir/`.

## 4. Alur Database PostgreSQL

> **Penting:** Jangan pernah menjalankan `php artisan migrate`.

### Pembaruan Database yang Sudah Berjalan
1. Backup terlebih dahulu:
   ```bash
   pg_dump -U postgres -h 127.0.0.1 -Fc integratia > backup_integratia_$(date +%Y%m%d_%H%M).dump
   ```
2. Jalankan skrip penyelarasan skema lengkap hingga migrasi 14 (`db/integratia_db.sql`):
   ```bash
   export PGCLIENTENCODING=UTF8
   psql -U postgres -h 127.0.0.1 -d integratia -f db/integratia_db.sql
   ```
   *(Skrip ini idempoten, aman dijalankan di HeidiSQL maupun `psql`, dan tidak menghapus data pengguna atau hasil sinkronisasi.)*

### Instalasi Database Kosong (Dari Nol)
Untuk server baru dengan database kosong, muat skema dasar + `seed.sql` terlebih dahulu, lalu jalankan `db/integratia_db.sql` untuk menyelaraskan seluruh tabel, fungsi, dan 13 *view* terbaru.

## 5. Operasional Sinkronisasi & Penjadwalan

- **Sinkronisasi Penuh (Personalia + Academia + SISTER + Hitung Honor):** Dijalankan melalui tombol **Sinkronisasi Data** oleh Admin Input yang login lewat **SSO PNJ** (minimal sisa sesi token 10 menit).
- **Hitung Ulang CLI (tanpa menarik ulang API):**
  ```bash
  php artisan honor:hitung 20252
  ```
- **Log Proses Latar:** Pantau `backend/storage/logs/sinkron.log`, `sinkron_keluar.log`, dan `sinkron_galat.log`.

## 6. Prosedur Rollback

1. Aktifkan mode pemeliharaan: `cd backend && php artisan down`
2. Kembalikan kode ke commit/tag stabil sebelumnya: `git checkout <tag-stabil>` lalu `php artisan config:cache && php artisan route:cache`.
3. Jika perlu memulihkan database:
   ```bash
   pg_restore -U postgres -h 127.0.0.1 --clean --if-exists -d integratia backup_integratia_YYYYMMDD_HHMM.dump
   ```
4. Aktifkan kembali layanan: `php artisan up`
