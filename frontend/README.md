# Integratia – Frontend

Antarmuka Single Page Application (SPA) berbasis **Vue 3 (`^3.5`)**, **Vue Router 4**, dan **Vite 6** untuk sistem Integratia.

## Instalasi & Menjalankan

```bash
npm install
cp .env.example .env.local
npm run dev -- --port 8081
```

> Akses melalui `http://localhost:8081` (bukan `127.0.0.1`) agar cookie sesi Sanctum, CORS backend, dan `OIDC_REDIRECT_URI` SSO PNJ cocok.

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

## Struktur `src/`

```text
src/
├── assets/       # Logo aplikasi (Logo 1.png, logo.svg)
├── components/   # Komponen reusable (MingguanAcademia, KoreksiDosenModal, TarifNonPengajaranPanel, GantiAkunModal, Pager, ThUrut, dll.)
├── data/         # Data tiruan untuk mode mock
├── layouts/      # Layout utama aplikasi (AppLayout.vue)
├── lib/          # Format angka/tanggal, aturan peran, perhatian/anomali, dan composables (useHitung, useKoreksi, useTabel)
├── router/       # Definisi rute 5 peran & navigation guard (index.js)
├── services/     # Klien HTTP API (api, auth, data, academia, admin, koreksi, laporan, nonpengajaran, super, tarif)
├── stores/       # State reaktif sesi pengguna & periode honor (auth.js, honor.js)
└── views/
    ├── dosen/    # Dashboard Saya, Rincian Kelas, Riwayat Honor, Detail Honor, Non-Pengajaran, Profil
    ├── keuangan/ # Dashboard, Data Honor, Rincian Dosen (honor mingguan), Detail Honor, Pertemuan, Non-Pengajaran, Tarif & Ketentuan, Laporan & Ekspor
    ├── admin/    # Dashboard Sinkronisasi (7 langkah + status sesi SSO), Log Sinkronisasi, Master Tarif (hanya-baca Personalia), Dokumen Perdir
    └── super/    # Manajemen Pengguna & Log Aktivitas
```

## Catatan Tampilan Penting

- **Master Tarif (`views/admin/MasterTarifPage.vue`):** Bersifat **hanya-baca** dan menampilkan tarif resmi dari Personalia (`tarif_honor_personalia`), berdampingan dengan panel tarif non-pengajaran SBM 23/2026 (`TarifNonPengajaranPanel.vue`).
- **Koreksi Dosen (`components/KoreksiDosenModal.vue`):** Jabatan fungsional disembunyikan dan tidak dapat diedit sesuai arahan TIK; hanya menampilkan golongan (sumber Personalia) dan tugas tambahan.
- **Rincian Mingguan (`components/MingguanAcademia.vue`):** Menampilkan rincian honor neto/bruto per minggu, jabatan & golongan acuan pada Senin minggu tersebut, SKS wajib/lebih, dasar perhitungan (`rencana`/`realisasi`/`approval`), serta penanda kuning bila tarif tidak ditemukan.
- **Status Sesi SSO (`views/admin/DashboardAdminPage.vue`):** Menghitung mundur sisa umur token SSO dan menonaktifkan tombol sinkronisasi otomatis bila pengguna belum login lewat SSO atau sisa sesi kurang dari 10 menit.
