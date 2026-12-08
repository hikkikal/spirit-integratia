# Panduan Basis Data Integratia (`db/`)

Integratia menggunakan **PostgreSQL 14+** dengan skema yang dikelola langsung melalui berkas SQL (jangan jalankan `php artisan migrate`).

## 1\. Berkas di Folder Ini

* **`integratia\_db.sql`** — Skrip penyelarasan skema lengkap. Aman dijalankan ulang di HeidiSQL (`F9`) maupun `psql` tanpa menghapus data yang sudah ada.

## 2\. Data Referensi Minimal (Database Baru / Kosong)

Data dosen, jurusan, prodi, tarif pengajaran, distribusi SKS, jadwal pertemuan, BKD, dan kegiatan non-pengajaran **tidak perlu di-seed** karena seluruhnya ditarik otomatis lewat tombol **Sinkronisasi Data** (Personalia → Academia → SISTER).

Untuk instalasi baru pada database kosong, cukup isi 5 tabel referensi wajib berikut (ditambah 1 akun SSO Admin Super pertama):

```sql
-- 1) Daftar peran sistem
INSERT INTO roles (id\_role, kode, nama\_role) VALUES
  (1, 'dosen',       'Dosen'),
  (2, 'keuangan',    'Bidang Keuangan'),
  (3, 'pimpinan',    'Pimpinan'),
  (4, 'admin\_input', 'Admin Input'),
  (5, 'admin\_super', 'Admin Super')
ON CONFLICT (id\_role) DO NOTHING;

-- 2) Aturan dasar perhitungan SKS \& basis honor mingguan
INSERT INTO pengaturan (kunci, nilai, catatan) VALUES
  ('sks\_wajib\_ds',       '10',      'Perdir 11/2025: dosen biasa (DS)'),
  ('sks\_wajib\_dt1',      '4',       'Kelompok 1: Direktur'),
  ('sks\_wajib\_dt2',      '5',       'Kelompok 2: Wakil Direktur, Ketua Jurusan, dst.'),
  ('sks\_wajib\_dt3',      '6',       'Kelompok 3: Kepala Prodi, dst.'),
  ('batas\_sks\_100',      '6',       'SKS lebih pertama dibayar 100%'),
  ('batas\_sks\_50',       '4',       'SKS lebih berikutnya dibayar 50%'),
  ('basis\_honor\_minggu', 'rencana', 'Basis pertemuan: rencana / realisasi / approval')
ON CONFLICT (kunci) DO NOTHING;

-- 3) Tarif PPh 21
INSERT INTO pengaturan\_pajak (golongan, tarif\_pph, catatan) VALUES
  ('III', 0.05, 'PPh 21 Golongan III (5%)'),
  ('IV',  0.15, 'PPh 21 Golongan IV (15%)')
ON CONFLICT (golongan) DO NOTHING;

-- 4) Tarif non-pengajaran (SBM Internal PNJ 23/2026)
INSERT INTO tarif\_nonpengajaran (kode, nama, satuan, tarif\_iv, tarif\_iii, urutan, keterangan) VALUES
  ('skripsi\_penguji\_proposal',    'Penguji Proposal Skripsi/Tugas Akhir',                      'per mahasiswa',              50000,  44750,  1, 'SBM 23/2026 3.B.1'),
  ('skripsi\_penguji',             'Penguji Skripsi/Tugas Akhir',                               'per mahasiswa',              75000,  67100,  2, 'SBM 23/2026 3.B.1'),
  ('skripsi\_pembimbing',          'Pembimbing Skripsi/Tugas Akhir',                            'per mahasiswa',              350000, 310000, 3, 'Lebih dari 1 dosen: 60% / 40%'),
  ('tesis\_penguji\_proposal',      'Penguji Seminar Proposal Tesis',                            'per mahasiswa',              50000,  44750,  4, 'SBM 23/2026 3.B.2'),
  ('tesis\_penguji\_hasil',         'Penguji Seminar Hasil Penelitian Tesis',                    'per mahasiswa',              200000, 178950, 5, 'SBM 23/2026 3.B.2'),
  ('tesis\_pembimbing\_utama',      'Pembimbing Tesis Utama',                                    'per mahasiswa',              750000, 671100, 6, 'Minimal Doktor (S3)'),
  ('tesis\_pembimbing\_pendamping', 'Pembimbing Tesis Pendamping',                               'per mahasiswa',              500000, 447300, 7, 'Minimal Doktor (S3)'),
  ('pkl\_pembimbing',              'Pembimbing Magang/Praktik Lapangan/On Job Training',        'per mahasiswa',              200000, 178900, 8, 'SBM 23/2026 3.C'),
  ('pembimbing\_akademik',         'Pembimbing Akademik',                                       'per mahasiswa per semester', 20000,  17900,  9, 'SBM 23/2026 3.D')
ON CONFLICT (kode) DO NOTHING;

-- 5) Periode semester awal (sesuaikan tahun ajaran aktif)
INSERT INTO periode (id\_smt, label, semester, tahun\_ajaran) VALUES
  ('20251', 'Ganjil 2025/2026', 'Ganjil', '2025/2026'),
  ('20252', 'Genap 2025/2026',  'Genap',  '2025/2026')
ON CONFLICT (id\_smt) DO NOTHING;



## 3\. Mendaftarkan Akun SSO Admin Pertama

Setelah referensi di atas terisi, daftarkan minimal satu akun SSO dengan peran Admin Input dan Admin Super (ganti USERNAME\_SSO dan NAMA\_LENGKAP):

```sql

WITH u AS (

&#x20; INSERT INTO users (id\_user, username, nama, metode\_login, status\_aktif)

&#x20; VALUES (gen\_random\_uuid(), 'USERNAME\_SSO', 'NAMA\_LENGKAP', 'sso', true)

&#x20; ON CONFLICT (username) DO UPDATE SET status\_aktif = true

&#x20; RETURNING id\_user

)

INSERT INTO user\_roles (id\_user, id\_role)

SELECT id\_user, r FROM u, unnest(ARRAY\[2, 4, 5]) AS r

ON CONFLICT DO NOTHING;

