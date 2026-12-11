# Dokumentasi Kontrak API Integrasia

- **Base URL lokal:** `http://localhost:8000/api`
- **Autentikasi:** Laravel Sanctum (cookie sesi stateful). Permintaan mutasi (`POST`/`PUT`/`PATCH`/`DELETE`) memerlukan header `X-XSRF-TOKEN` dan `Accept: application/json`.

## Kode Status Standar

| Kode | Makna |
| :--- | :--- |
| `200` / `201` | Berhasil |
| `401` | Belum terautentikasi atau sisa umur token SSO kurang dari batas minimal (`ACADEMIA_SISA_TOKEN`) |
| `403` | Peran aktif tidak berwenang, akun nonaktif, atau mencoba sinkronisasi tanpa login via SSO |
| `404` | Data / periode / berkas tidak ditemukan, atau fitur dimatikan (`LOGIN_LOKAL=false`, `APP_ENV!=local`) |
| `409` | Konflik status (sinkronisasi sedang berjalan, periode terkunci, atau sudah terverifikasi) |
| `422` | Validasi input gagal |
| `429` | Melebihi batas permintaan (*rate limit*) |
| `502` | Layanan eksternal (SSO PNJ / SISTER / Open API PNJ) tidak terjangkau |

## 1. Autentikasi & Sesi

| Method & Endpoint | Akses | Batas | Payload / Keterangan |
| :--- | :--- | :--- | :--- |
| `POST /auth/sso/mulai` | Publik | 20/mnt | Menghasilkan state + PKCE dan mengembalikan URL otorisasi OIDC PNJ |
| `POST /auth/sso/callback` | Publik | 20/mnt | `{ code, state }` — Menukar kode, mengikat `sso_sub`, menyimpan `oidc_access_token` di sesi |
| `POST /auth/login` | Publik | 30/mnt | `{ username, password }` — Login akun lokal (`metode_login = 'lokal'`, max 5 gagal/mnt/akun+IP) |
| `POST /dev-login` | Publik (`local`) | 30/mnt | `{ role }` — Login cepat pengembangan (404 di produksi) |
| `GET /me` | Login | — | Mengembalikan `nip`, `name`, `role` aktif, dan daftar `roles` |
| `GET /profil` | Login | — | Data profil lengkap pengguna yang sedang login |
| `POST /role` | Login | — | `{ role }` — Berpindah peran aktif (divalidasi server) |
| `POST /logout` | Login | — | Mengakhiri sesi lokal & mengembalikan `logout_url` OIDC bila login via SSO |

## 2. Referensi Umum (Semua Peran Login)

| Method & Endpoint | Keterangan |
| :--- | :--- |
| `GET /periode` | Daftar periode semester (`id_smt`, `label`, `terkunci`) |
| `GET /tarif` | Ketentuan SKS wajib, tarif umum, dan pengaturan PPh |
| `GET /dokumen-referensi` | Daftar dokumen Perdir beserta flag `adaBerkas` |
| `GET /dokumen-referensi/{id}/berkas` | Mengirim PDF `inline` dari storage privat (`storage/app/perdir/`) |

## 3. Area Dosen (`peran:dosen`)

Seluruh ID dosen diambil dari sesi pengguna; NIDN/NIP/NUPTK disamarkan di *view*.

| Method & Endpoint | Query | Keterangan |
| :--- | :--- | :--- |
| `GET /dosen/profil` | — | Profil dosen, golongan, jurusan |
| `GET /dosen/riwayat` | — | Riwayat honor lintas periode |
| `GET /dosen/kelas` | `?periode=...` | Daftar kelas ajar periode terpilih |
| `GET /dosen/honor` | `?periode=...` | Rincian honor pengajaran & mingguan |
| `GET /dosen/non-pengajaran` | `?periode=...` | Kegiatan non-pengajaran & status BKD |
| `GET /dosen/academia` | `?periode=...` | Rincian pertemuan & honor mingguan dari Academia (`honor_minggu`) |

## 4. Area Keuangan, Pimpinan & Admin Input (Baca Data)

Middleware: `peran:keuangan,pimpinan,admin`.

| Method & Endpoint | Query / Path | Keterangan |
| :--- | :--- | :--- |
| `GET /dashboard` | `?periode=...` | Ringkasan verifikasi pengajaran & non-pengajaran, Bruto/Pajak/Neto, anomali *Perlu perhatian*, rekap jurusan |
| `GET /data-honor` | `?periode=&jurusan=&q=&semua=` | Daftar honor seluruh dosen (membaca `v_data_honor` termasuk `catatan`). Secara bawaan dosen tanpa jabatan fungsional dan berhonor Rp0 (umumnya tendik) disembunyikan dan jumlahnya dikembalikan sebagai `tanpaJabatan`; `semua=1` menyertakan mereka. Nama dosen dinormalkan huruf kapital di awal tiap kata. |
| `GET /data-honor/{id}` | UUID `id`, `?periode=` | Ringkasan profil & kelas satu dosen. Profil memuat jabatan fungsional, prodi (homebase Personalia), jurusan, dan jabatan struktural; kartu ringkasan memuat `wajibKet` (asal SKS wajib: jabatan struktural/tugas tambahan, dosen biasa, atau manual) dan daftar `mingguan` (rentang tanggal, SKS, bruto/neto per minggu). |
| `GET /data-honor/{id}/detail` | UUID `id`, `?periode=`, `?minggu=` | Detail honor per kelas (membaca `v_detail_honor_kelas` dari `honor_minggu_kelas`). Tanpa `minggu`: ringkasan semester, dengan SKS dari minggu beban penuh dan rupiah jumlah semua minggu. Dengan `minggu=N`: kelas, SKS (100%/50%/0%), tarif, subtotal, pajak, dan honor minggu itu saja. |
| `GET /data-honor/{id}/academia` | UUID `id`, `?periode=` | Jadwal pertemuan & rincian honor per minggu dosen, plus perbandingan SKS dan pertemuan Academia vs SISTER per kelas. Realisasi pertemuan dibaca dari `status_approval` (0 = belum, lebih dari 0 = sudah; arti ini asumsi dari respons Academia dan belum dikonfirmasi TIK). Daftar pertemuan memuat tanggal, jam, ruang, metode, dan approval. |
| `GET /non-pengajaran` | `?periode=&jurusan=&jenis=&q=` | Daftar dosen dengan kegiatan non-pengajaran |
| `GET /non-pengajaran/{id}` | UUID `id`, `?periode=` | Detail kegiatan non-pengajaran satu dosen |
| `GET /laporan`, `GET /laporan/data` | `?periode=&jurusan=` | Data rekap laporan pengajaran & non-pengajaran |
| `GET /tarif/daftar` | — | Daftar tarif honor pengajaran |
| `GET /tarif/non-pengajaran` | — | 9 baris tarif non-pengajaran SBM Internal 23/2026 |

## 5. Operasional Keuangan, Koreksi & Ekspor

| Method & Endpoint | Peran | Keterangan |
| :--- | :--- | :--- |
| `POST /hitung-honor?periode=...` | `keuangan` (6/mnt) | Hitung ulang honor mingguan (`HonorMinggu`) & non-pengajaran berstatus `draf`. Respons `data`: `periode`, `dihitung`, `dilewati {terverifikasi, terkunci, disesuaikan}`, `nonPengajaran`, dan `tanpaTarif` (daftar kelas/kegiatan yang tidak dihitung karena tarif belum ditemukan; UI menampilkannya di jendela terpisah). |
| `POST /data-honor/{id}/verifikasi` | `keuangan` | Menandai honor pengajaran dosen sebagai `terverifikasi` |
| `POST /non-pengajaran/{id}/verifikasi` | `keuangan` | Menandai honor non-pengajaran dosen sebagai `terverifikasi` |
| `GET /laporan/ekspor` | `keuangan,admin` (20/mnt) | Unduh laporan `?periode=&format=xlsx\|pdf` (XLSX butuh ekstensi PHP `zip`) |
| `GET /laporan/riwayat` | `keuangan,admin` | Riwayat ekspor laporan |
| `GET /dosen-koreksi/{id}` | `keuangan,admin` | Detail golongan & daftar tugas tambahan dosen |
| `PUT /dosen-koreksi/{id}/golongan` | `keuangan,admin` | Koreksi manual golongan (`III`/`IV`) dengan `alasan` wajib |
| `PUT /dosen-koreksi/{id}/jabatan` | `keuangan,admin` | *(Disembunyikan di UI sesuai arahan TIK)* |
| `POST /dosen-koreksi/{id}/tugas*` | `keuangan,admin` | Tambah, kelompokkan (1–3), abaikan, atau pulihkan tugas tambahan beralasan |

## 6. Area Admin Input (`peran:admin`)

| Method & Endpoint | Keterangan |
| :--- | :--- |
| `GET /admin/sinkron/koneksi` | Status koneksi SISTER, id sinkron berjalan, serta status sesi SSO (`via`, `sisaDetik`, `cukup`, `minimalDetik`) |
| `GET /admin/sinkron` | Riwayat sinkronisasi |
| `POST /admin/sinkron` | `{ periode? }` (10/mnt) — Menjalankan sinkronisasi 22 endpoint (Personalia → Academia → SISTER → Hitung Honor) memakai token SSO pengguna |
| `GET /admin/sinkron/{id}/status` | Polling 7 langkah progres dan persentase sinkronisasi |
| `GET /admin/sinkron/{id}/baris` | Baris log proses (`storage/logs/sinkron.log`) milik satu sinkronisasi untuk panel log dashboard, boleh dibaca selagi berjalan. Respons `data`: paling banyak 400 baris terakhir `[{waktu, pesan, tingkat: mulai\|selesai\|lewat\|gagal\|info}]` dari 2 MB terakhir berkas log. 404 bila id tidak ada. |
| `GET /admin/sinkron/{id}` | Log rinci 22 endpoint beserta jumlah rekord dan keterangan |
| `GET /admin/tarif` | Daftar tarif honor dari **`tarif_honor_personalia`** (sumber Personalia, hanya-baca di UI) |
| `POST /admin/tarif`, `PUT /admin/tarif/{id}` | Rute tarif master lama yang masih terdaftar di backend tetapi tidak dipakai UI (tarif kini bersumber dari Personalia dan hanya-baca). Jangan dipakai untuk klien baru. |
| `GET /admin/tarif-np`, `PUT /admin/tarif-np/{kode}` | Lihat & ubah 9 tarif non-pengajaran SBM 23/2026 (`tarif_iii <= tarif_iv`) |
| `GET/POST/PATCH/DELETE /admin/perdir*` | Pengelolaan dokumen Perdir PDF di storage privat (maks. 20 MB) |

## 7. Area Admin Super (`peran:admin_super`)

| Method & Endpoint | Keterangan |
| :--- | :--- |
| `GET /admin-super/pengguna` | Daftar akun pengguna beserta peran & status aktif |
| `PUT /admin-super/pengguna/{username}/role` | Mengubah daftar peran pengguna (menjaga minimal 1 Admin Super aktif) |
| `PATCH /admin-super/pengguna/{username}` | Mengaktifkan/menonaktifkan akun (Admin Super tidak bisa menonaktifkan diri sendiri) |
| `GET /admin-super/log`, `GET /admin-super/log/aksi` | Audit log aktivitas (`?hari=7\|30\|0&status=&aksi=&q=`) & daftar jenis aksi |
