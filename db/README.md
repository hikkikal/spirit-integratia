# Panduan Basis Data Integrasia (`db/`)

Integrasia menggunakan **PostgreSQL 14+** dengan skema yang dikelola langsung melalui berkas SQL. **Jangan jalankan `php artisan migrate`** (migrasi Laravel di `backend/database/migrations/` hanya membuat tabel bawaan framework dan tidak dipakai untuk skema aplikasi).

## 1. Berkas di Folder Ini

| Berkas | Fungsi |
| :--- | :--- |
| `integrasia_db.sql` | Skrip penyelarasan skema lengkap **sampai migrasi 16**: kolom tambahan, tabel baru (`tarif_nonpengajaran`, `academia_hasil`, `prodi_academia`, `tarif_honor_personalia`, `riwayat_kepegawaian`, `honor_minggu`, `honor_minggu_kelas`, `ref_jabstruk_personalia`, `rekap_penghasilan_academia`, dll.), fungsi `samarkan()` dan `kepegawaian_pada()`, serta ke-13 *view* terbaru. Idempoten: aman dijalankan ulang di HeidiSQL (`F9`) maupun `psql`, dan tidak menghapus data pengguna atau hasil sinkronisasi. |

> **Penting:** skrip ini **menyelaraskan database yang sudah ada**. Ia mengandaikan tabel dasar (`users`, `roles`, `user_roles`, `dosen`, `periode`, `pengaturan`, `pengaturan_pajak`, `perhitungan`, `sinkronisasi`, dll.) sudah dibuat oleh skema dasar. Skema dasar (`schema.sql`) dan data awalnya (`seed.sql`) **belum ada di repositori ini**, sehingga skrip ini saja belum cukup untuk membangun database dari nol (lihat CHANGELOG, tugas `#3`).

Isi migrasi yang sudah termuat di `integrasia_db.sql` (ringkas):

| Migrasi | Isi |
| :--- | :--- |
| 11 | `prodi_academia`, `tarif_honor_personalia`, `riwayat_kepegawaian` |
| 12 | `honor_minggu`, `honor_minggu_kelas`, pengaturan `basis_honor_minggu` |
| 13 | `ref_jabstruk_personalia`, `rekap_penghasilan_academia` |
| 14 | `v_dosen_golongan` (koreksi manual > riwayat Personalia > turunan jabfung) dan `v_detail_honor_kelas` dari `honor_minggu_kelas` |
| 15 | `dosen.id_jurusan` dikosongkan untuk dosen dari Personalia (homebase adalah prodi, jurusan kembali dari SISTER atau diisi manual) |
| 16 | `v_detail_honor_kelas` memakai SKS minggu dengan beban penuh (SKS tertinggi) dan menjumlah rupiah semua minggu |

Setelah menjalankan skrip pada database yang sudah berisi data, jalankan **Hitung ulang honor** (atau sinkronisasi penuh) supaya ringkasan semester mengikuti aturan terbaru. Setelah migrasi 15, jalankan sinkronisasi SISTER agar jurusan terisi kembali.

## 2. Menjalankan

```bash
export PGCLIENTENCODING=UTF8
psql -U postgres -h 127.0.0.1 -d integrasia -f db/integrasia_db.sql
```

Selalu backup dahulu bila database berisi data:

```bash
pg_dump -U postgres -h 127.0.0.1 -Fc integrasia > backup_integrasia_$(date +%Y%m%d_%H%M).dump
```

## 3. Data Referensi Minimal

Data dosen, jurusan, prodi, tarif pengajaran, distribusi SKS, jadwal pertemuan, BKD, dan kegiatan non-pengajaran **tidak perlu di-seed**: seluruhnya ditarik lewat tombol **Sinkronisasi Data** (Personalia → Academia → SISTER). Yang perlu ada sebelum aplikasi dipakai adalah tabel referensi berikut. `tarif_nonpengajaran` dan pengaturan `basis_honor_minggu` sudah diisi oleh `integrasia_db.sql`, sisanya diisi dengan skrip di bawah (semua `ON CONFLICT DO NOTHING`, aman diulang).

```sql
-- 1) Daftar peran sistem
INSERT INTO roles (id_role, kode, nama_role) VALUES
  (1, 'dosen',       'Dosen'),
  (2, 'keuangan',    'Bidang Keuangan'),
  (3, 'pimpinan',    'Pimpinan'),
  (4, 'admin_input', 'Admin Input'),
  (5, 'admin_super', 'Admin Super')
ON CONFLICT (id_role) DO NOTHING;

-- 2) Aturan dasar SKS wajib dan batas pembayaran
INSERT INTO pengaturan (kunci, nilai, catatan) VALUES
  ('sks_wajib_ds',       '10',      'Perdir 11/2025: dosen biasa (DS)'),
  ('sks_wajib_dt1',      '4',       'Kelompok 1: Direktur'),
  ('sks_wajib_dt2',      '5',       'Kelompok 2: Wakil Direktur, Ketua Jurusan, dst.'),
  ('sks_wajib_dt3',      '6',       'Kelompok 3: Kepala Prodi, dst.'),
  ('batas_sks_100',      '6',       'SKS lebih pertama dibayar 100%'),
  ('batas_sks_50',       '4',       'SKS lebih berikutnya dibayar 50%'),
  ('basis_honor_minggu', 'rencana', 'Basis pertemuan: rencana / realisasi / approval')
ON CONFLICT (kunci) DO NOTHING;

-- 3) Tarif PPh 21
INSERT INTO pengaturan_pajak (golongan, tarif_pph, catatan) VALUES
  ('III', 0.05, 'PPh 21 Golongan III (5%)'),
  ('IV',  0.15, 'PPh 21 Golongan IV (15%)')
ON CONFLICT (golongan) DO NOTHING;

-- 4) Periode semester awal (sesuaikan tahun ajaran aktif; id_smt = tahun awal tahun ajaran + 1 untuk Ganjil atau 2 untuk Genap)
INSERT INTO periode (id_smt, label, semester, tahun_ajaran) VALUES
  ('20251', 'Ganjil 2025/2026', 'Ganjil', '2025/2026'),
  ('20252', 'Genap 2025/2026',  'Genap',  '2025/2026')
ON CONFLICT (id_smt) DO NOTHING;
```

> Nilai SKS wajib, batas 100%/50%, dan tarif PPh di atas adalah aturan bisnis yang saat ini berlaku (Perdir 11/2025; PPh Golongan III 5% dan IV 15% menurut Keuangan). `basis_honor_minggu` tetap `rencana` sampai TIK mengonfirmasi arti `status_approval`; setelah itu ubah menjadi `approval`.

## 4. Mendaftarkan Akun SSO Admin Pertama

Setelah referensi di atas terisi, daftarkan minimal satu akun SSO dengan peran Keuangan, Admin Input, dan Admin Super (ganti `USERNAME_SSO` dan `NAMA_LENGKAP`):

```sql
WITH u AS (
  INSERT INTO users (id_user, username, nama, metode_login, status_aktif)
  VALUES (gen_random_uuid(), 'USERNAME_SSO', 'NAMA_LENGKAP', 'sso', true)
  ON CONFLICT (username) DO UPDATE SET status_aktif = true
  RETURNING id_user
)
INSERT INTO user_roles (id_user, id_role)
SELECT id_user, r FROM u, unnest(ARRAY[2, 4, 5]) AS r
ON CONFLICT DO NOTHING;
```

Peran **Dosen** (`id_role` 1) hanya valid untuk akun yang tertaut ke satu dosen (`users.id_dosen` terisi); pengaturan peran lain dilakukan Admin Super lewat menu **Pengguna**.

## 5. Akun Login Lokal

Akun lokal (`metode_login = 'lokal'`) hanya untuk pengembangan dan harus dimatikan di produksi dengan `LOGIN_LOKAL=false`. Kata sandi diatur lewat `php artisan integrasia:atur-password <username>` (minimal 12 karakter). Jangan menyimpan akun demo dengan kata sandi yang pernah dibagikan di tempat umum.
