# Changelog & Daftar Tugas Integratia

## Riwayat Perubahan

### [0.9.0] — Perombakan Penuh Arsitektur Personalia + Academia + SISTER Validasi (Tahap 1–4)
**Ditambahkan & Dirombak**
- **Personalia sebagai Sumber Data Pegawai & Tarif:** Menarik dosen aktif (`/personalia/public/pegawai`), tarif honor (`/personalia/public/ref/tarif-honor` → `tarif_honor_personalia`), dan referensi jabatan struktural DT/DS (`/personalia/public/ref/jabstruk` → `ref_jabstruk_personalia`), lengkap dengan tabel `riwayat_kepegawaian` dan fungsi `kepegawaian_pada()`.
- **Honor Mingguan Berbasis Academia:** Mesin hitung baru `HonorMinggu.php` menghitung honor tiap minggu berdasarkan distribusi SKS & pertemuan Academia dengan tanggal acuan hari Senin (`honor_minggu` & `honor_minggu_kelas`). Menarik juga rekap penghasilan dosen (`/academia/public/rekap-penghasilan-dosen-bydosen` → `rekap_penghasilan_academia`).
- **SISTER Khusus Validasi Beban Lebih & Non-Pengajaran:** Penarikan `/pengajaran`, `/pengajaran/{id}`, `/tugas_tambahan`, dan `/jabatan_fungsional` dari SISTER dihentikan (otomatis dilewati). Urutan sinkronisasi kini **Personalia → Academia → SISTER (validasi) → Hitung Honor** dengan format log seragam 22 endpoint (`SinkronLog.php`).
- **Pembaruan View & Tampilan Tahap 4:**
  - `v_dosen_golongan` memprioritaskan koreksi manual > riwayat Personalia > turunan jabfung; `v_detail_honor_kelas` membaca langsung dari `honor_minggu_kelas`; `v_data_honor` menyertakan kolom `catatan`.
  - Halaman **Master Tarif** (`MasterTarifPage.vue`) diubah menjadi hanya-baca dari `tarif_honor_personalia`.
  - Dashboard Sinkronisasi menampilkan 7 langkah progres dan panel hitung mundur sesi **Akses Open API PNJ (SSO)**.
  - Menu koreksi dosen menyembunyikan jabatan fungsional sesuai arahan TIK.
- **Perbaikan Ketahanan Sinkronisasi:** Jurusan/prodi dialihkan ke `/academia/public/jurusan` (bebas 403), endpoint kalender AcademiaV2 kebal 403, validasi UUID `id_sdm`, dan pembaruan denyut `terakhir_aktif` agar proses panjang tidak dianggap macet.

### [0.7.0] — Inisialisasi Repositori GitHub
- Autentikasi SSO PNJ (OIDC PKCE + `sso_sub`), koreksi manual beralasan, tarif non-pengajaran SBM Internal 23/2026, ekspor XLSX & PDF, audit log, dan dokumentasi awal.

### [0.5.0] — Fondasi Sinkronisasi SISTER & Multi-Role
- Kerangka SPA Vue 3, REST API Laravel 13 + Sanctum, 5 peran pengguna, dokumen Perdir PDF privat, dan skema PostgreSQL awal.

---

## Sisa Pekerjaan Menuju Rilis v1.0 (~10%)

| ID | Tugas / Issue | Kategori | Prioritas | Status |
| :--- | :--- | :--- | :--- | :--- |
| `#1` | Konfirmasi arti `status_approval` & sumber data realisasi pertemuan ke TIK, lalu ubah `basis_honor_minggu` dari `rencana` ke `approval` | Integrasi / Bisnis | Tinggi | Menunggu konfirmasi TIK |
| `#2` | Fitur **Kunci Periode** (*lock/unlock*) penuh dari UI Keuangan/Admin | Fitur | Sedang | Belum dikerjakan |
| `#3` | Menyamakan skrip *fresh install* database kosong (gabungan `schema.sql` + `seed.sql` + `integratia_db.sql`) di folder `db/` | Database | Sedang | Perlu dirapikan |
| `#4` | Uji coba akhir & *deployment* di server produksi **Nginx + PHP-FPM** | DevOps / QA | Tinggi | Siap diuji |
