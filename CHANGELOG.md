# Changelog & Daftar Tugas Integrasia

## Riwayat Perubahan

### [0.9.5] — Pencocokan Kelas, Filter, Laporan & Status Dosen (Tahap 12–14)
- **Rincian per kelas lebih tahan data:** kelas dipasangkan ke kelompok rekap Academia juga lewat jenis kelas (Reguler -> R, Kerja Sama -> K-*) bila tarif Personalia kosong atau berbeda dari tarif rekap (tahap 12–13).
- **Filter Non-Pengajaran:** memilih lebih dari satu jenis kegiatan menampilkan dosen yang punya semuanya (sebelumnya salah satu); jenis yang difilter tampil lebih dulu di baris dosen.
- **Laporan dan ekspor:** kolom baru "Status struktural" (jabatan struktural yang masih berlaku) di tampilan, Excel, dan PDF; lebar kolom PDF disesuaikan.
- **Dashboard Dosen:** status honor pengajaran selalu tampil (Menunggu Verifikasi atau Terverifikasi), tidak hanya setelah terverifikasi.

### [0.9.4] — Aturan Verifikasi Berdasarkan Catatan (Tahap 11)
- **Verifikasi mengikuti catatan:** catatan yang memengaruhi angka (tarif tidak ditemukan/sementara, golongan atau jabatan fungsional belum diketahui, non-pengajaran tanpa tarif/golongan/jumlah mahasiswa tidak lazim) MENGUNCI tombol verifikasi sampai data diperbaiki. Catatan selisih dengan Academia (kelas tidak bisa dirinci, rekap kurang dari distribusi SKS, minggu berkelas tidak ada di rekap) tidak mengunci, tetapi verifikasi butuh alasan tertulis yang dicatat di log. Catatan info (non-pengajaran "Lainnya") tidak memengaruhi. Server memeriksa ulang (HTTP 422).
- Honor Rp0 dengan data dosen lengkap (jabatan fungsional, DS/DT) tetap bisa diverifikasi.
- Catatan tingkat dosen baru dari penerapan rekap: jabatan fungsional belum diketahui, N minggu kelas tidak cocok, N minggu rekap kurang dari distribusi SKS, N minggu berkelas tidak ada di rekap.
- Kategori "tugas tambahan belum dipetakan" dihapus (SKS wajib kini hanya dari Personalia).
- Tombol "Hitung ulang" menjadi "Terapkan rekap Academia" (honor pengajaran disalin dari rekap tersimpan, non-pengajaran dihitung ulang).

### [0.9.3] — Rename Integrasia, Tombol Kembali Mengingat Keadaan & Ekspor Seragam (Tahap 8–10)
**Ditambahkan & Diubah**
- **Nama sistem menjadi Integrasia** (sebelumnya Integratia) di kode, dokumen, judul halaman, nama paket, kunci localStorage (`integrasia.user`, `integrasia.periode`), perintah artisan (`integrasia:atur-password`), dan nilai pengaturan `sumber_honor` (`integrasia`). Berkas `db/integratia_db.sql` menjadi `db/integrasia_db.sql`.
- **Tombol Kembali tidak lagi mereset:** Kembali memakai riwayat browser, sehingga halaman, urutan, pencarian, filter, dan kategori catatan (`?cek=`) pulih persis seperti sebelum membuka detail. Daftar Data Honor, Non-Pengajaran, dan Laporan menyimpan keadaannya di memori (`lib/ingat.js`, `lib/kembali.js`, `useTabel` opsi `simpan`/`pemicu`). Halaman hanya kembali ke 1 bila filter/pencarian benar-benar berubah. Keadaan hilang saat browser di-refresh atau logout.
- **Ekspor Excel/PDF seragam:** Excel memakai Arial (setara metrik Helvetica pada PDF); nama dosen dirapikan sama dengan tampilan layar dan diurutkan A–Z; gelar tidak lagi rusak (`S.Kom.`, `M.T.`, `Ph.D.`).
- **Jurusan & SKS wajib (Tahap 8):** jurusan dipetakan lewat AcademiaV2 dan, bila kosong, dari kelas yang diajar; SKS wajib hanya dari jabatan struktural Personalia (DT-1/2/3) dan koreksi manual. Endpoint SISTER 11 dilewati.
- **Rincian minggu per kelas dari rekap Academia (Tahap 10b):** tiap kelas ditautkan ke kelompok tarif rekap lewat tarif Personalia, lalu jatah 100%/50%/0%/wajib kelompok dibagikan ke kelas-kelasnya (angka Academia, tidak dihitung ulang). Bila SKS kelas tidak cocok dengan rekap, tampil per kelompok tarif seperti sebelumnya.
- **Honor dari rekap penghasilan Academia (Tahap 9, migrasi 17):** Integrasia menyalin rekap (per minggu) sebagai pembanding/validasi; perhitungan sendiri dapat dinyalakan lagi lewat pengaturan `sumber_honor = 'integrasia'`.

**Perlu dilakukan saat memasang:** timpa berkas, hapus `db/integratia_db.sql` lama, dan jalankan `db/migrasi_17.sql`. Pengguna akan keluar sekali (kunci localStorage berganti).

### [0.9.2] — Rincian Minggu Terpadu, Info Jabatan Struktural & Ketahanan Sinkronisasi (Tahap 7d–7h)
**Ditambahkan & Diubah**
- **Halaman Rincian Minggu terpadu:** tombol "Lihat pertemuan" dan "Lihat perhitungan" digabung menjadi satu tombol **Lihat rincian**. `PertemuanPage.vue` kini memuat ringkasan, **Perhitungan honor minggu ini** (komponen baru `PerhitunganMinggu.vue`), perbandingan Academia vs SISTER, dan daftar pertemuan dalam satu halaman. Berlaku juga untuk peran Dosen (`rincian/pertemuan`).
- **Hasil Hitung Ulang di jendela terpisah:** daftar panjang kelas/kegiatan yang tidak dihitung (tarif tidak ditemukan) tidak lagi memenuhi halaman; dibuka lewat tombol "Lihat daftar" (komponen baru `HasilHitung.vue`, `useHitung.js` mengembalikan `rincian`). Berlaku di Data Honor dan Non-Pengajaran.
- **Jabatan struktural & asal SKS wajib:** header Rincian Dosen menampilkan jabatan fungsional, prodi, jurusan, dan jabatan struktural; kartu SKS Wajib menjelaskan asalnya (`wajibKet`). Email kosong tidak lagi tampil sebagai "-".
- **Panel log sinkronisasi selalu terlihat** selama sinkronisasi berjalan, dengan pesan jelas bila rute `baris` belum terpasang atau log belum ada.
- **Rekap penghasilan Academia (endpoint 22) tahan 504:** endpoint `rekap-penghasilan-dosen-bydosen` kini diambil massal dengan halaman kecil (`size=25`); bila gagal, otomatis beralih ke per dosen (parameter `dosen`). Sebelumnya `size=100` tanpa filter dosen membuat gateway kehabisan waktu (504).

**Perlu dilakukan saat memasang:** tambahkan satu baris rute di `backend/routes/api.php` (grup admin, di bawah rute `/sinkron/{id}/status`): `Route::get('/sinkron/{id}/baris', [AdminInputController::class, 'baris'])->whereUuid('id');` lalu `php artisan route:clear`.

### [0.9.1] — Perapian Data Honor, Honor Mingguan & Log Sinkronisasi (Tahap 5–7c)
**Ditambahkan & Diubah**
- **Log sinkronisasi seragam (Tahap 5–6):** semua tarikan memakai satu penomoran 1–22 sesuai urutan jalan (Personalia 1–4, Academia 5–9, SISTER 10–21, hitung honor 22) dengan baris mulai, kemajuan (jumlah, persen, waktu terpakai, perkiraan sisa), selesai/dilewati/gagal, serta baris pembuka dan penutup. Nomor di tabel `sinkronisasi_endpoint` tidak berubah. Panel log proses ditambahkan di dashboard Admin Input (`GET /admin/sinkron/{id}/baris`).
- **Jurusan kembali ke sumber awal (Tahap 7, migrasi 15):** Personalia tidak lagi mengisi `dosen.id_jurusan` karena `homebase` Personalia adalah prodi; jurusan diisi SISTER atau manual dan homebase ditampilkan sebagai prodi.
- **Data Honor (Tahap 7):** nama dosen seragam huruf kapital di awal tiap kata, tombol Koreksi dihapus dari daftar, dan dosen tanpa jabatan fungsional berhonor Rp0 disembunyikan (tombol "Tampilkan").
- **Rincian per minggu (Tahap 7):** label "Minggu ke-N" dihapus (rentang tanggal saja); "Lihat perhitungan" kini per minggu dengan angka bulat; halaman Pertemuan memakai perbandingan Academia vs SISTER dengan ringkasan, sorotan selisih, dan daftar pertemuan. Realisasi pertemuan dibaca dari `status_approval`.
- **Ringkasan semester (Tahap 7b, migrasi 16):** SKS terlaksana/wajib/lebih dan pembagian 100%/50%/0% memakai minggu dengan beban penuh (SKS tertinggi), bukan rata-rata antarminggu, sehingga tidak ada SKS desimal kecuali kelas team teaching. Rupiah tetap jumlah semua minggu. `v_detail_honor_kelas` mengikuti aturan yang sama.
- **Pembagian SKS wajib/lebih atas seluruh kelas semester (Tahap 7c):** wajib diisi dari tarif terendah dan lebih dari tarif tertinggi dihitung atas semua kelas dosen, lalu tiap minggu hanya membayar kelas yang hadir. Minggu yang hanya berisi kelas bertarif tinggi kini dibayar sebagai beban lebih. Halaman "Total semester" dihapus.

**Perlu dilakukan saat memasang:** jalankan `db/integrasia_db.sql` (sudah memuat migrasi 15–16), lalu **Hitung ulang honor** karena pembagian SKS berubah.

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
| `#3` | Menyamakan skrip *fresh install* database kosong (gabungan `schema.sql` + `seed.sql` + `integrasia_db.sql`) di folder `db/`; skema dasar dan seed belum ada di repositori | Database | Sedang | Perlu dirapikan |
| `#4` | Uji coba akhir & *deployment* di server produksi **Nginx + PHP-FPM** | DevOps / QA | Tinggi | Siap diuji |
| `#5` | Konfirmasi ke TIK: akses Open API PNJ dari luar jaringan PNJ (hosting publik), redirect URI SSO untuk domain staging/produksi | Integrasi / DevOps | Tinggi | Menunggu konfirmasi TIK |
| `#6` | Konfirmasi ke TIK: satuan tarif `honor`, arti `id_jabatan` di tarif vs jabatan pegawai, dan apakah `sks` distribusi Academia adalah SKS kelas penuh atau bagian dosen | Integrasi / Bisnis | Sedang | Menunggu konfirmasi TIK |
| `#7` | Tarif tidak ditemukan untuk sebagian kelas (cek jabatan fungsional kosong atau ejaan jenis kelas) dan dosen tanpa jurusan | Data | Sedang | Diselidiki (`cek_data.sql`) |
| `#8` | Bersihkan 852 berkas `frontend/node_modules/` yang ikut ter-commit: `git rm -r --cached frontend/node_modules` | Repositori | Rendah | Belum dikerjakan |
| `#9` | `config/cors.php` masih mengunci `http://localhost:3000`; jadikan dari `FRONTEND_URL` sebelum deploy | DevOps | Tinggi | Belum dikerjakan |
