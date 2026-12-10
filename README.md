# Integratia

Sistem Integrasi & Perhitungan Honor Dosen Politeknik Negeri Jakarta (PNJ). Integratia mengintegrasikan data kepegawaian & tarif dari **Personalia**, distribusi SKS, jadwal pertemuan, serta rekap penghasilan dari **Open API Academia**, dan validasi beban lebih BKD serta kelebihan non-pengajaran dari **SISTER** dalam satu platform terpadu.

> **Status Pengembangan:** ~90% (Siap Uji Coba Menyeluruh / Pra-Produksi)

## Sumber Data Resmi (Arsitektur Terkini)

| Domain Data | Sistem Sumber | Keterangan |
| :--- | :--- | :--- |
| **Identitas, Jafung, Golongan, DT/DS & Homebase** | **Personalia** | `/personalia/public/pegawai`, `/pegawai/{id}`, `/ref/jabstruk` (mencatat riwayat perubahan di `riwayat_kepegawaian`) |
| **Tarif Honor Pengajaran** | **Personalia** | `/personalia/public/ref/tarif-honor` (tampil hanya-baca di halaman Master Tarif) |
| **Jurusan & Program Studi** | **Academia** | `/academia/public/jurusan`, `/program-studi` |
| **Distribusi SKS, Jadwal Pertemuan & Pembayaran** | **Academia** | `/academia/public/distribusi-sks-dosen`, `/kelas-kuliah`, `/rencana-jadwal`, `/rekap-penghasilan-dosen-bydosen` |
| **Validasi Beban Lebih & Non-Pengajaran** | **SISTER** | `/bkd/ajar`, `/bkd/laporan_akhir_bkd`, `/bimbingan_mahasiswa`, `/pengujian_mahasiswa`, `/bkd/tunjang` |

## Struktur Proyek

```text
integratia/
├── backend/              # REST API Laravel 13 (PHP 8.3+), Sanctum, mesin hitung mingguan & sinkronisasi 22 endpoint
├── frontend/             # SPA Vue 3 + Vite 6 + Vue Router 4
├── db/                   # Skrip SQL PostgreSQL (integratia_db.sql, s.d. migrasi 16) & panduan basis data
├── docs/                 # Dokumentasi kontrak API & panduan deployment
│   ├── API.md
│   └── DEPLOYMENT.md
├── CHANGELOG.md          # Riwayat rilis & daftar sisa pekerjaan menuju v1.0
├── README.md
└── .gitignore
```

Dokumentasi detail per bagian:
- [Dokumentasi Backend (`backend/README.md`)](./backend/README.md)
- [Dokumentasi Frontend (`frontend/README.md`)](./frontend/README.md)
- [Dokumentasi Kontrak API (`docs/API.md`)](./docs/API.md)
- [Panduan Build, Migrasi & Deployment (`docs/DEPLOYMENT.md`)](./docs/DEPLOYMENT.md)
- [Changelog & Daftar Issue (`CHANGELOG.md`)](./CHANGELOG.md)

## Peran Pengguna (Multi-Role)

Satu akun dapat memiliki beberapa peran sekaligus dengan fitur **Ganti Akun/Peran** yang divalidasi di server (`PeranAktif`):

| Peran | Cakupan Fitur |
| :--- | :--- |
| **Dosen** | Dashboard Saya, rincian kelas & honor mingguan (Academia), riwayat honor, kegiatan non-pengajaran, profil |
| **Keuangan** | Dashboard laporan, data honor dosen, hitung ulang honor, verifikasi pengajaran & non-pengajaran, koreksi manual beralasan (golongan & tugas tambahan), tarif & ketentuan, ekspor XLSX & PDF |
| **Pimpinan** | Pemantauan baca-saja untuk dashboard, data honor, pertemuan mingguan, non-pengajaran, tarif, dan laporan |
| **Admin Input** | Panel status sesi SSO & tombol **Sinkronisasi Data** 7 langkah (22 endpoint terurut via `SinkronLog`) dengan panel log proses langsung, log sinkronisasi rinci, Master Tarif hanya-baca (Personalia) + tarif SBM 23/2026, dokumen Perdir PDF privat, ekspor laporan |
| **Admin Super** | Manajemen pengguna & multi-role (pengaman min. 1 Admin Super aktif) serta pemantauan Audit Log Aktivitas |

## Ringkasan Aturan Perhitungan Honor

- **Honor Pengajaran Mingguan (`HonorMinggu`):** Setiap minggu dihitung tersendiri dari SKS pertemuan minggu tersebut berdasarkan data **Academia** dengan tanggal acuan hari **Senin** minggu itu. Jabatan fungsional, golongan (pajak), DT/DS, dan masa berlaku tarif Personalia (`tarif_honor_personalia`) diambil sesuai tanggal acuan sehingga kenaikan jabatan/golongan di tengah semester otomatis tercermin pada minggu berikutnya.
- **Pembagian SKS Wajib dan Lebih:** Ditentukan atas **seluruh kelas dosen pada semester itu**: SKS wajib (DS 10, DT1 4, DT2 5, DT3 6) diisi dari kelas bertarif terendah, SKS lebih dibayar dari kelas bertarif tertinggi (6 SKS pertama 100%, 4 SKS berikutnya 50%, sisanya 0%). Tiap minggu hanya kelas yang hadir minggu itu yang dibayar, sehingga minggu yang hanya berisi kelas bertarif tinggi tetap dibayar sebagai beban lebih. Ringkasan semester memakai minggu dengan beban penuh (SKS tertinggi), sedangkan rupiah adalah jumlah semua minggu.
- **Honor Non-Pengajaran (`HitungNonPengajaran`):** Mengacu pada 9 kategori tarif **SBM Internal 23/2026** (Golongan IV & III) dengan rumus `tarif × jumlah mahasiswa × proporsi` (Skripsi/TA >1 pembimbing: 60% / 40%), khusus status BKD **Beban lebih** dari SISTER.
- **Pajak PPh 21 & Penguncian:** Golongan III = 5%, Golongan IV = 15% (prioritas: koreksi manual > riwayat Personalia > turunan jabfung). Data yang sudah **terverifikasi**, **disesuaikan**, atau berada pada periode **terkunci** tidak berubah saat hitung ulang.

## Prasyarat & Menjalankan Lokal

- **PHP 8.3+** dengan ekstensi `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `xml`, `curl`, `fileinfo`, dan **`zip`** (wajib untuk ekspor Excel `.xlsx`)
- **Composer**, **Node.js 20+**, **PostgreSQL 14+**

```bash
# 1. Backend (port 8000)
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan config:clear && php artisan serve

# 2. Frontend (port 3000 — harus sama dengan FRONTEND_URL, CORS, Sanctum & OIDC_REDIRECT_URI di backend)
cd frontend
npm install
cp .env.example .env.local
npm run dev -- --port 3000
```

> **Catatan Database:** Jangan jalankan `php artisan migrate`. Seluruh skema PostgreSQL (tabel, fungsi `samarkan()` / `kepegawaian_pada()`, dan 13 *view*) dikelola melalui berkas SQL di folder `db/` (lihat [`db/README.md`](./db/README.md)).

> **Catatan Jaringan:** Open API PNJ (Personalia, Academia, AcademiaV2) hanya dapat dijangkau dari jaringan PNJ dan memakai token SSO pengguna yang sedang login. Sinkronisasi dari server di luar jaringan PNJ (mis. hosting publik) akan gagal kecuali TIK PNJ membuka aksesnya. Lihat [`docs/DEPLOYMENT.md`](./docs/DEPLOYMENT.md).
