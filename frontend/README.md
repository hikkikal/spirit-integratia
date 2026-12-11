# Integrasia – Frontend

Antarmuka Single Page Application (SPA) berbasis **Vue 3 (`^3.5`)**, **Vue Router 4**, dan **Vite 6** untuk sistem Integrasia.

## Instalasi & Menjalankan

```bash
npm install
cp .env.example .env.local
npm run dev -- --port 3000
```

> Akses melalui `http://localhost:3000` (bukan `127.0.0.1`) agar cookie sesi Sanctum, CORS backend, dan `OIDC_REDIRECT_URI` SSO PNJ cocok. Port ini harus sama dengan `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, dan `allowed_origins` di `backend/config/cors.php`. `vite.config.js` tidak menetapkan port, jadi tanpa `--port 3000` Vite memakai 5173 dan login/CORS akan gagal.

### Build Produksi
```bash
npm run build
npm run preview
```

## Konfigurasi `.env.local`

| Variabel | Nilai | Keterangan |
| :--- | :--- | :--- |
| `VITE_AUTH_MODE` | `sso` \| `dev` \| `mock` | `sso`: login SSO PNJ (OIDC) & akun lokal; `dev`: pilih peran cepat saat backend `APP_ENV=local`; `mock`: tanpa backend |
| `VITE_USE_MOCK` | `false` \| `true` | `false`: ambil data dari API Laravel; `true`: pakai data tiruan di `src/data/` |
| `VITE_API_URL` | `http://localhost:8000` | Alamat dasar backend Laravel |

> Nilai bawaan `.env.example` adalah mode **mock** (`VITE_AUTH_MODE=mock`, `VITE_USE_MOCK=true`). Untuk memakai backend sungguhan ubah menjadi `VITE_AUTH_MODE=sso` dan `VITE_USE_MOCK=false`.

## Struktur `src/`

```text
src/
├── assets/       # Logo aplikasi (Logo 1.png, logo.svg)
├── components/   # Komponen reusable (MingguanAcademia, PerhitunganMinggu, HasilHitung, RincianPeriode, KoreksiDosenModal, TarifNonPengajaranPanel, GantiAkunModal, Pager, ThUrut, dll.)
├── data/         # Data tiruan untuk mode mock
├── layouts/      # Layout utama aplikasi (AppLayout.vue)
├── lib/          # Format angka/tanggal, aturan peran, perhatian/anomali, dan composables (useHitung, useKoreksi, useTabel)
├── router/       # Definisi rute 5 peran & navigation guard (index.js)
├── services/     # Klien HTTP API (api, auth, data, academia, admin, koreksi, laporan, nonpengajaran, super, tarif)
├── stores/       # State reaktif sesi pengguna & periode honor (auth.js, honor.js)
└── views/
    ├── dosen/    # Dashboard Saya, Rincian Kelas, Riwayat Honor, Detail Honor, Non-Pengajaran, Profil
    ├── keuangan/ # Dashboard, Data Honor, Rincian Dosen (honor mingguan), Rincian Minggu (PertemuanPage), Non-Pengajaran, Tarif & Ketentuan, Laporan & Ekspor
    ├── admin/    # Dashboard Sinkronisasi (7 langkah + status sesi SSO + panel log proses), Log Sinkronisasi, Master Tarif (hanya-baca Personalia), Dokumen Perdir
    └── super/    # Manajemen Pengguna & Log Aktivitas
```

## Catatan Tampilan Penting

- **Rincian Minggu (`views/keuangan/PertemuanPage.vue`):** Satu halaman per minggu yang dibuka lewat tombol **Lihat rincian** di tabel rincian per minggu. Urutannya: kartu ringkasan, **Perhitungan honor minggu ini** (`components/PerhitunganMinggu.vue`: SKS wajib/lebih, tarif, rumus, subtotal, pajak, honor), perbandingan SKS dan pertemuan Academia vs SISTER (dengan filter "Hanya yang berbeda"), dan daftar pertemuan (tanggal, jam, ruang, metode, approval). Tanpa parameter minggu, halaman ini menampilkan perbandingan seluruh semester. Perbandingan SKS Academia memakai bagian dosen (SKS ÷ jumlah dosen) untuk kelas team teaching.
- **Rincian Mingguan (`components/MingguanAcademia.vue`):** Menampilkan rentang tanggal tiap minggu (tanpa label "Minggu ke-N"; nomor baris menjadi pembilang), honor neto/bruto, jabatan & golongan acuan pada Senin minggu tersebut, SKS wajib/lebih, dasar perhitungan (`rencana`/`realisasi`/`approval`), serta penanda kuning bila tarif tidak ditemukan.
- **Rincian Dosen (`components/RincianPeriode.vue`):** Header memuat jabatan fungsional, prodi (homebase Personalia), jurusan, dan jabatan struktural. Kartu SKS Wajib menjelaskan asal angkanya (jabatan struktural/tugas tambahan, dosen biasa, atau diatur manual Keuangan).
- **Hasil Hitung Ulang (`components/HasilHitung.vue`):** Daftar panjang kelas/kegiatan yang tidak dihitung (mis. tarif tidak ditemukan) dibuka di jendela terpisah yang bisa dicari lewat tombol "Lihat daftar", bukan ditampilkan memanjang di halaman.
- **Master Tarif (`views/admin/MasterTarifPage.vue`):** Bersifat **hanya-baca** dan menampilkan tarif resmi dari Personalia (`tarif_honor_personalia`), berdampingan dengan panel tarif non-pengajaran SBM 23/2026 (`TarifNonPengajaranPanel.vue`).
- **Koreksi Dosen (`components/KoreksiDosenModal.vue`):** Jabatan fungsional disembunyikan dan tidak dapat diedit sesuai arahan TIK; hanya menampilkan golongan (sumber Personalia) dan tugas tambahan. Tombol Koreksi tidak ditampilkan di daftar Data Honor.
- **Data Honor (`views/keuangan/DataHonorPage.vue`):** Nama ditampilkan seragam (huruf kapital di awal tiap kata). Dosen tanpa jabatan fungsional dan berhonor Rp0 (umumnya tendik) disembunyikan; tombol "Tampilkan" memunculkannya.
- **Status Sesi SSO & Log Proses (`views/admin/DashboardAdminPage.vue`):** Menghitung mundur sisa umur token SSO dan menonaktifkan tombol sinkronisasi otomatis bila pengguna belum login lewat SSO atau sisa sesi kurang dari 10 menit. Panel log di bawah progress bar membaca `GET /api/admin/sinkron/{id}/baris` dan menampilkan pesan jelas bila rute itu belum terpasang atau log belum ada.
