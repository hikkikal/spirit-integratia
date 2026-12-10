-- =============================================================================
-- INTEGRATIA PNJ — Skrip Sinkronisasi & Upgrade Skema Lengkap (s.d. Migrasi 16)
-- =============================================================================
-- Dirancang untuk dijalankan LANGSUNG di atas database `integratia` yang SUDAH ADA
-- (aman diulang, TIDAK menghapus data pengguna / hasil sinkronisasi, bebas DO $$ BEGIN
-- sehingga 100% aman dijalankan di HeidiSQL maupun psql).
--
-- Mencakup seluruh pembaruan dari skema lama hingga migrasi_16.sql:
--   • Kolom tambahan di perhitungan, sinkronisasi, dosen, users, tugas_tambahan_dosen,
--     kegiatan_nonpengajaran, dan jurusan
--   • Constraint jenis kegiatan ('Lainnya') & sumber tugas tambahan
--   • Tabel: tarif_nonpengajaran, tugas_tambahan_diabaikan, tugas_tambahan_kelompok,
--     academia_hasil, prodi_academia, tarif_honor_personalia, riwayat_kepegawaian,
--     honor_minggu, honor_minggu_kelas, ref_jabstruk_personalia, rekap_penghasilan_academia
--   • Fungsi: samarkan(), kepegawaian_pada()
--   • Seluruh VIEW terbaru: v_dosen_golongan (migrasi 14), v_profil_dosen,
--     v_riwayat_honor_dosen, v_rincian_kelas, v_data_honor (dengan catatan),
--     v_dashboard_jurusan, v_detail_honor_kelas (migrasi 14), v_tarif_aktif,
--     v_nonpengajaran_dosen, v_np_honor, v_tugas_belum_dipetakan,
--     v_prodi_belum_dikenal, v_kelas_belum_dikenali
-- =============================================================================

-- ============ 1. KOLOM & CONSTRAINT TAMBAHAN PADA TABEL LAMA ============

ALTER TABLE perhitungan ADD COLUMN IF NOT EXISTS catatan text;
ALTER TABLE sinkronisasi ADD COLUMN IF NOT EXISTS terakhir_aktif timestamptz;

ALTER TABLE users ADD COLUMN IF NOT EXISTS sso_sub text;
CREATE UNIQUE INDEX IF NOT EXISTS ux_users_sso_sub ON users (sso_sub) WHERE sso_sub IS NOT NULL;

ALTER TABLE dosen
    ADD COLUMN IF NOT EXISTS jabfung_manual     boolean NOT NULL DEFAULT false,
    ADD COLUMN IF NOT EXISTS koreksi_oleh       uuid REFERENCES users,
    ADD COLUMN IF NOT EXISTS koreksi_pada       timestamptz,
    ADD COLUMN IF NOT EXISTS kategori_pegawai   text,
    ADD COLUMN IF NOT EXISTS pangkat_golongan   text,
    ADD COLUMN IF NOT EXISTS homebase_id        uuid,
    ADD COLUMN IF NOT EXISTS homebase_nama      text,
    ADD COLUMN IF NOT EXISTS jabatan_struktural text,
    ADD COLUMN IF NOT EXISTS level_struktural   text,
    ADD COLUMN IF NOT EXISTS personalia_diambil timestamptz;

ALTER TABLE jurusan ADD COLUMN IF NOT EXISTS id_academia uuid;
CREATE UNIQUE INDEX IF NOT EXISTS ux_jurusan_id_academia ON jurusan (id_academia) WHERE id_academia IS NOT NULL;

ALTER TABLE tugas_tambahan_dosen
    ADD COLUMN IF NOT EXISTS sumber      text NOT NULL DEFAULT 'sister',
    ADD COLUMN IF NOT EXISTS alasan      text,
    ADD COLUMN IF NOT EXISTS dibuat_oleh uuid REFERENCES users,
    ADD COLUMN IF NOT EXISTS dibuat_pada timestamptz;

ALTER TABLE tugas_tambahan_dosen DROP CONSTRAINT IF EXISTS tugas_sumber_cek;
ALTER TABLE tugas_tambahan_dosen ADD CONSTRAINT tugas_sumber_cek CHECK (sumber IN ('sister', 'manual'));

-- ============ 2. TABEL BARU (MIGRASI 3, 6, 8, 11, 12, 13) ============

-- Migrasi 3: Tarif non-pengajaran SBM Internal 23/2026
CREATE TABLE IF NOT EXISTS tarif_nonpengajaran (
    kode       text PRIMARY KEY,
    nama       text NOT NULL,
    satuan     text NOT NULL,
    tarif_iv   integer NOT NULL CHECK (tarif_iv >= 0),
    tarif_iii  integer NOT NULL CHECK (tarif_iii >= 0),
    urutan     smallint NOT NULL,
    keterangan text
);

INSERT INTO tarif_nonpengajaran (kode, nama, satuan, tarif_iv, tarif_iii, urutan, keterangan) VALUES
 ('skripsi_penguji_proposal','Penguji Proposal Skripsi/Tugas Akhir','per mahasiswa',50000,44750,1,'SBM 23/2026 3.B.1'),
 ('skripsi_penguji','Penguji Skripsi/Tugas Akhir','per mahasiswa',75000,67100,2,'SBM 23/2026 3.B.1'),
 ('skripsi_pembimbing','Pembimbing Skripsi/Tugas Akhir','per mahasiswa',350000,310000,3,'Dibimbing lebih dari 1 dosen: pembimbing 1 = 60%, pembimbing 2 = 40%'),
 ('tesis_penguji_proposal','Penguji Seminar Proposal Tesis','per mahasiswa',50000,44750,4,'SBM 23/2026 3.B.2'),
 ('tesis_penguji_hasil','Penguji Seminar Hasil Penelitian Tesis','per mahasiswa',200000,178950,5,'SBM 23/2026 3.B.2'),
 ('tesis_pembimbing_utama','Pembimbing Tesis Utama','per mahasiswa',750000,671100,6,'Minimal Doktor (S3)'),
 ('tesis_pembimbing_pendamping','Pembimbing Tesis Pendamping','per mahasiswa',500000,447300,7,'Minimal Doktor (S3)'),
 ('pkl_pembimbing','Pembimbing Magang/Praktik Lapangan/On Job Training','per mahasiswa',200000,178900,8,'SBM 23/2026 3.C'),
 ('pembimbing_akademik','Pembimbing Akademik','per mahasiswa per semester',20000,17900,9,'SBM 23/2026 3.D')
ON CONFLICT (kode) DO NOTHING;

ALTER TABLE kegiatan_nonpengajaran
    ADD COLUMN IF NOT EXISTS jumlah_mhs integer NOT NULL DEFAULT 1 CHECK (jumlah_mhs >= 1),
    ADD COLUMN IF NOT EXISTS kode_tarif text REFERENCES tarif_nonpengajaran,
    ADD COLUMN IF NOT EXISTS catatan    text,
    ADD COLUMN IF NOT EXISTS detail     jsonb;

ALTER TABLE kegiatan_nonpengajaran DROP CONSTRAINT IF EXISTS kegiatan_nonpengajaran_jenis_check;
ALTER TABLE kegiatan_nonpengajaran
    ADD CONSTRAINT kegiatan_nonpengajaran_jenis_check
    CHECK (jenis IN ('Skripsi','Tesis','Tugas Akhir','Seminar Proposal','PKL/Magang','Pembimbing Akademik','Lainnya'));

-- Migrasi 6: Koreksi tugas tambahan
CREATE TABLE IF NOT EXISTS tugas_tambahan_diabaikan (
    id_tugas uuid PRIMARY KEY,
    id_dosen uuid NOT NULL REFERENCES dosen ON DELETE CASCADE,
    alasan   text NOT NULL,
    oleh     uuid REFERENCES users,
    waktu    timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS tugas_tambahan_kelompok (
    id_tugas uuid PRIMARY KEY,
    id_dosen uuid NOT NULL REFERENCES dosen ON DELETE CASCADE,
    kelompok smallint NOT NULL CHECK (kelompok BETWEEN 1 AND 3),
    alasan   text NOT NULL,
    oleh     uuid REFERENCES users,
    waktu    timestamptz NOT NULL DEFAULT now()
);

-- Migrasi 8: Cache hasil Academia
CREATE TABLE IF NOT EXISTS academia_hasil (
    id_dosen uuid NOT NULL REFERENCES dosen ON DELETE CASCADE,
    id_smt   char(5) NOT NULL,
    data     jsonb NOT NULL,
    diambil  timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (id_dosen, id_smt)
);

-- Migrasi 11: Prodi Academia, Tarif Personalia, Riwayat Kepegawaian
CREATE TABLE IF NOT EXISTS prodi_academia (
    id_prodi_academia uuid PRIMARY KEY,
    kode              text,
    nama              text NOT NULL,
    id_jurusan        uuid REFERENCES jurusan
);

CREATE TABLE IF NOT EXISTS tarif_honor_personalia (
    id_ref_honor     uuid PRIMARY KEY,
    honor            numeric(14,2) NOT NULL,
    expired_date     date,
    id_jabatan       uuid,
    nama_jabatan     text,
    id_golongan      uuid,
    kode_golongan    text,
    nama_pangkat     text,
    id_jenis_kelas   uuid,
    nama_pt          text,
    nama_jenis_kelas text,
    diambil          timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS tarif_honor_personalia_cari ON tarif_honor_personalia (id_jabatan, id_jenis_kelas);

CREATE TABLE IF NOT EXISTS riwayat_kepegawaian (
    id             bigserial PRIMARY KEY,
    id_dosen       uuid NOT NULL REFERENCES dosen ON DELETE CASCADE,
    jenis          text NOT NULL CHECK (jenis IN ('jabfung','golongan','struktural')),
    nilai          text NOT NULL,
    nilai_id       text,
    berlaku_mulai  date,
    berlaku_sampai date,
    sumber         text NOT NULL DEFAULT 'personalia',
    dicatat        timestamptz NOT NULL DEFAULT now(),
    CHECK (berlaku_sampai IS NULL OR berlaku_mulai IS NULL OR berlaku_sampai >= berlaku_mulai)
);
CREATE UNIQUE INDEX IF NOT EXISTS riwayat_kepegawaian_terbuka ON riwayat_kepegawaian (id_dosen, jenis) WHERE berlaku_sampai IS NULL;
CREATE INDEX IF NOT EXISTS riwayat_kepegawaian_cari ON riwayat_kepegawaian (id_dosen, jenis, berlaku_mulai);

-- Migrasi 12: Honor Mingguan (Academia + Tarif Personalia)
CREATE TABLE IF NOT EXISTS honor_minggu (
    id_dosen        uuid NOT NULL REFERENCES dosen ON DELETE CASCADE,
    id_smt          char(5) NOT NULL REFERENCES periode,
    minggu          smallint NOT NULL,
    dari            date,
    sampai          date,
    tanggal_acuan   date NOT NULL,
    sks             numeric(6,2) NOT NULL,
    sks_wajib       numeric(6,2) NOT NULL,
    sks_lebih       numeric(6,2) NOT NULL,
    sks_100         numeric(6,2) NOT NULL DEFAULT 0,
    sks_50          numeric(6,2) NOT NULL DEFAULT 0,
    sks_0           numeric(6,2) NOT NULL DEFAULT 0,
    jabfung         text,
    golongan        text,
    pph             numeric(5,4) NOT NULL DEFAULT 0,
    bruto           bigint NOT NULL,
    pajak           bigint NOT NULL,
    netto           bigint NOT NULL,
    bruto_rencana   bigint NOT NULL,
    pajak_rencana   bigint NOT NULL,
    netto_rencana   bigint NOT NULL,
    basis           text NOT NULL CHECK (basis IN ('rencana','realisasi','approval')),
    catatan         text,
    dihitung_pada   timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (id_dosen, id_smt, minggu)
);

CREATE TABLE IF NOT EXISTS honor_minggu_kelas (
    id_dosen           uuid NOT NULL,
    id_smt             char(5) NOT NULL,
    minggu             smallint NOT NULL,
    urutan             smallint NOT NULL,
    id_kelas           text,
    mata_kuliah        text NOT NULL,
    kelas              text NOT NULL,
    jenis_kelas        text,
    id_jenis_kelas     text,
    sks_kelas          numeric(5,2) NOT NULL,
    sks_wajib_terpakai numeric(5,2) NOT NULL DEFAULT 0,
    sks_100            numeric(5,2) NOT NULL DEFAULT 0,
    sks_50             numeric(5,2) NOT NULL DEFAULT 0,
    sks_0              numeric(5,2) NOT NULL DEFAULT 0,
    tarif_per_sks      integer NOT NULL,
    id_ref_honor       uuid,
    bruto              bigint NOT NULL,
    pajak              bigint NOT NULL,
    netto              bigint NOT NULL,
    PRIMARY KEY (id_dosen, id_smt, minggu, urutan),
    FOREIGN KEY (id_dosen, id_smt, minggu) REFERENCES honor_minggu ON DELETE CASCADE
);

INSERT INTO pengaturan (kunci, nilai, catatan) VALUES
  ('basis_honor_minggu', 'rencana', 'Pertemuan yang dihitung pada honor mingguan: rencana / realisasi / approval.')
ON CONFLICT (kunci) DO NOTHING;

-- Migrasi 13: Referensi Jabstruk Personalia & Rekap Pembayaran Academia
CREATE TABLE IF NOT EXISTS ref_jabstruk_personalia (
    id_jabstruk           uuid PRIMARY KEY,
    nama_jabstruk         text NOT NULL,
    nama_level_struktural text,
    wajib_mengajar        integer,
    batasan_100           integer,
    batasan_50            integer,
    diambil               timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS rekap_penghasilan_academia (
    id_dosen uuid NOT NULL REFERENCES dosen ON DELETE CASCADE,
    id_smt   char(5) NOT NULL,
    data     jsonb NOT NULL,
    diambil  timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (id_dosen, id_smt)
);

-- ============ 3. FUNGSI BANTU ============

CREATE OR REPLACE FUNCTION samarkan(teks text) RETURNS text LANGUAGE sql IMMUTABLE AS $$
    SELECT CASE WHEN teks IS NULL OR teks = '' THEN NULL
                WHEN length(teks) <= 4 THEN repeat('*', length(teks))
                ELSE left(teks, 2) || repeat('*', length(teks) - 4) || right(teks, 2) END
$$;

CREATE OR REPLACE FUNCTION kepegawaian_pada(p_dosen uuid, p_jenis text, p_tanggal date)
RETURNS TABLE (nilai text, nilai_id text) LANGUAGE sql STABLE AS $$
    SELECT r.nilai, r.nilai_id FROM riwayat_kepegawaian r
    WHERE r.id_dosen = p_dosen AND r.jenis = p_jenis
      AND (r.berlaku_mulai IS NULL OR r.berlaku_mulai <= p_tanggal)
      AND (r.berlaku_sampai IS NULL OR r.berlaku_sampai >= p_tanggal)
    ORDER BY r.berlaku_mulai DESC NULLS LAST LIMIT 1
$$;

-- ============ 4. BANGUN ULANG SELURUH VIEW TERBARU (s.d. MIGRASI 14) ============

DROP VIEW IF EXISTS v_dashboard_jurusan;
DROP VIEW IF EXISTS v_data_honor;
DROP VIEW IF EXISTS v_detail_honor_kelas;
DROP VIEW IF EXISTS v_np_honor;
DROP VIEW IF EXISTS v_nonpengajaran_dosen;
DROP VIEW IF EXISTS v_profil_dosen;
DROP VIEW IF EXISTS v_riwayat_honor_dosen;
DROP VIEW IF EXISTS v_rincian_kelas;
DROP VIEW IF EXISTS v_tarif_aktif;
DROP VIEW IF EXISTS v_tugas_belum_dipetakan;
DROP VIEW IF EXISTS v_prodi_belum_dikenal;
DROP VIEW IF EXISTS v_kelas_belum_dikenali;
DROP VIEW IF EXISTS v_dosen_golongan;

-- Migrasi 14: Golongan dosen (koreksi manual > riwayat Personalia > turunan jabfung)
CREATE VIEW v_dosen_golongan AS
SELECT d.id_dosen,
       coalesce(
           d.golongan,
           (SELECT CASE WHEN r.nilai ~* '^\s*IV' THEN 'IV' WHEN r.nilai ~* '^\s*III' THEN 'III' END
              FROM riwayat_kepegawaian r
             WHERE r.id_dosen = d.id_dosen AND r.jenis = 'golongan' AND r.berlaku_sampai IS NULL
             ORDER BY r.berlaku_mulai DESC NULLS LAST, r.id DESC LIMIT 1),
           (SELECT m.golongan FROM pemetaan_jabfung_golongan m
             WHERE lower(jf.nama_jabfung) LIKE lower(m.awalan_jabfung) || '%'
             ORDER BY length(m.awalan_jabfung) DESC LIMIT 1)) AS golongan
FROM dosen d LEFT JOIN jabatan_fungsional jf USING (id_jabfung);

CREATE VIEW v_profil_dosen AS
SELECT d.id_dosen, d.nama_sdm AS nama, jf.nama_jabfung || ' (Gol ' || coalesce(g.golongan, '-') || ')' AS jabatan,
       j.nama_jurusan AS jurusan, d.jenis_sdm, d.status_pegawai,
       samarkan(d.nidn) AS nidn_samar, samarkan(d.nip) AS nip_samar, samarkan(d.nuptk) AS nuptk_samar
FROM dosen d
LEFT JOIN v_dosen_golongan g USING (id_dosen)
LEFT JOIN jabatan_fungsional jf USING (id_jabfung)
LEFT JOIN jurusan j USING (id_jurusan);

CREATE VIEW v_riwayat_honor_dosen AS
SELECT p.id_dosen, p.id_smt, pr.label AS periode, p.sks_wajib, p.sks_terlaksana, p.sks_lebih,
       p.bruto, p.pajak, p.netto, p.status_verifikasi,
       CASE WHEN p.status_verifikasi IN ('terverifikasi','terkunci') THEN 'Terverifikasi' ELSE 'Menunggu Verifikasi' END AS status_tampil
FROM perhitungan p JOIN periode pr USING (id_smt)
ORDER BY pr.id_smt DESC;

CREATE VIEW v_rincian_kelas AS
SELECT pg.id_dosen, pg.id_smt, pg.id_pengajaran, pg.mata_kuliah AS mk, pg.kelas, pg.kode_matakuliah,
       pg.program_studi, pg.jenjang_pendidikan, pg.jenis_kelas, pg.sks
FROM pengajaran pg;

CREATE VIEW v_data_honor AS
SELECT p.id_smt, pr.label AS periode, d.id_dosen, d.nama_sdm AS nama,
       jf.nama_jabfung AS jabatan, g.golongan, j.nama_jurusan AS jurusan,
       p.sks_wajib, p.sks_terlaksana, p.sks_lebih, p.bruto, p.pajak, p.netto, p.status_verifikasi,
       CASE WHEN p.status_verifikasi IN ('terverifikasi','terkunci') THEN 'Terverifikasi' ELSE 'Menunggu Verifikasi' END AS status_tampil,
       ba.simpulan_asesor AS simpulan, p.catatan
FROM perhitungan p
JOIN dosen d USING (id_dosen)
JOIN periode pr USING (id_smt)
LEFT JOIN v_dosen_golongan g USING (id_dosen)
LEFT JOIN jabatan_fungsional jf USING (id_jabfung)
LEFT JOIN jurusan j USING (id_jurusan)
LEFT JOIN bkd_akhir ba ON ba.id_dosen = p.id_dosen AND ba.id_smt = p.id_smt;

CREATE VIEW v_dashboard_jurusan AS
SELECT id_smt, periode, coalesce(jurusan, '(tanpa jurusan)') AS jurusan,
       count(*) AS jumlah_dosen,
       count(*) FILTER (WHERE status_verifikasi IN ('terverifikasi','terkunci')) AS terverifikasi,
       round(100.0 * count(*) FILTER (WHERE status_verifikasi IN ('terverifikasi','terkunci')) / count(*), 1) AS persen_terverifikasi,
       sum(sks_lebih) AS sks_lebih, sum(bruto) AS bruto, sum(pajak) AS pajak, sum(netto) AS netto
FROM v_data_honor
GROUP BY id_smt, periode, jurusan;

-- Migrasi 14: Detail honor per kelas dari honor_minggu_kelas
CREATE VIEW v_detail_honor_kelas AS
WITH puncak AS (
    SELECT DISTINCT ON (id_dosen, id_smt) id_dosen, id_smt, minggu FROM honor_minggu ORDER BY id_dosen, id_smt, sks DESC, minggu
)
SELECT k.id_dosen, k.id_smt,
       (row_number() OVER (PARTITION BY k.id_dosen, k.id_smt ORDER BY k.mata_kuliah, k.kelas))::int AS no,
       k.mata_kuliah AS mk, k.kelas, coalesce(k.jenis_kelas, '-') AS jenis_kelas,
       coalesce(max(kp.sks_kelas), max(k.sks_kelas)) AS sks_kelas,
       coalesce(max(kp.sks_wajib_terpakai), max(k.sks_wajib_terpakai)) AS sks_wajib_terpakai,
       coalesce(max(kp.sks_100), max(k.sks_100)) AS sks_100,
       coalesce(max(kp.sks_50), max(k.sks_50)) AS sks_50,
       coalesce(max(kp.sks_0), max(k.sks_0)) AS sks_0,
       max(k.tarif_per_sks) AS tarif_per_sks,
       max(m.pph) AS tarif_pph,
       sum(k.bruto)::bigint AS bruto, sum(k.pajak)::bigint AS pajak, sum(k.netto)::bigint AS netto,
       (SELECT pg.program_studi FROM pengajaran pg WHERE pg.id_dosen = k.id_dosen AND pg.id_smt = k.id_smt AND pg.mata_kuliah = k.mata_kuliah AND pg.kelas = k.kelas LIMIT 1) AS prodi,
       (SELECT pg.jenjang_pendidikan FROM pengajaran pg WHERE pg.id_dosen = k.id_dosen AND pg.id_smt = k.id_smt AND pg.mata_kuliah = k.mata_kuliah AND pg.kelas = k.kelas LIMIT 1) AS jenjang
FROM honor_minggu_kelas k
JOIN honor_minggu m ON m.id_dosen = k.id_dosen AND m.id_smt = k.id_smt AND m.minggu = k.minggu
LEFT JOIN puncak pk ON pk.id_dosen = k.id_dosen AND pk.id_smt = k.id_smt
LEFT JOIN honor_minggu_kelas kp ON kp.id_dosen = k.id_dosen AND kp.id_smt = k.id_smt AND kp.minggu = pk.minggu AND kp.mata_kuliah = k.mata_kuliah AND kp.kelas = k.kelas
GROUP BY k.id_dosen, k.id_smt, k.mata_kuliah, k.kelas, k.jenis_kelas;

CREATE VIEW v_tarif_aktif AS
SELECT t.id_tarif, t.jenis_kelas, coalesce(t.jabatan, t.golongan, 'Semua') AS golongan, t.tarif_per_sks, t.berlaku_mulai,
       d.nomor AS dokumen, d.tentang, d.berlaku AS dokumen_berlaku
FROM master_tarif t LEFT JOIN perdir_dokumen d USING (id_dokumen)
WHERE t.aktif AND (t.jabatan IS NULL OR t.jenis_kelas = 'Reguler');

CREATE VIEW v_nonpengajaran_dosen AS
SELECT k.id_smt, pr.label AS periode, d.id_dosen, d.nama_sdm AS nama, jf.nama_jabfung AS jabatan, j.nama_jurusan AS jurusan,
       count(*)::int AS jumlah_kegiatan, sum(k.honor_bruto)::bigint AS bruto,
       string_agg(DISTINCT k.jenis, '|' ORDER BY k.jenis) AS jenis_gabung,
       coalesce(v.status_verifikasi, 'menunggu') AS status_verifikasi,
       ba.simpulan_asesor AS simpulan,
       (count(*) FILTER (WHERE k.stat_bkd = 'Beban lebih'))::int AS jumlah_beban_lebih
FROM kegiatan_nonpengajaran k
JOIN dosen d USING (id_dosen)
JOIN periode pr USING (id_smt)
LEFT JOIN jabatan_fungsional jf USING (id_jabfung)
LEFT JOIN jurusan j USING (id_jurusan)
LEFT JOIN verifikasi_nonpengajaran v ON v.id_dosen = k.id_dosen AND v.id_smt = k.id_smt
LEFT JOIN bkd_akhir ba ON ba.id_dosen = k.id_dosen AND ba.id_smt = k.id_smt
GROUP BY k.id_smt, pr.label, d.id_dosen, d.nama_sdm, jf.nama_jabfung, j.nama_jurusan, v.status_verifikasi, ba.simpulan_asesor;

CREATE VIEW v_np_honor AS
SELECT n.id_smt, n.periode, n.id_dosen, n.nama, n.jabatan, n.jurusan, g.golongan, n.jumlah_kegiatan,
       coalesce(n.bruto, 0)::bigint AS bruto,
       round(coalesce(n.bruto, 0) * coalesce(pj.tarif_pph, (SELECT tarif_pph FROM pengaturan_pajak WHERE golongan = 'III'), 0))::bigint AS pajak,
       (coalesce(n.bruto, 0) - round(coalesce(n.bruto, 0) * coalesce(pj.tarif_pph, (SELECT tarif_pph FROM pengaturan_pajak WHERE golongan = 'III'), 0)))::bigint AS netto,
       n.status_verifikasi
FROM v_nonpengajaran_dosen n
LEFT JOIN v_dosen_golongan g USING (id_dosen)
LEFT JOIN pengaturan_pajak pj ON pj.golongan = g.golongan;

CREATE VIEW v_tugas_belum_dipetakan AS
SELECT t.jenis_tugas, count(*)::int AS jumlah_tugas, count(DISTINCT t.id_dosen)::int AS jumlah_dosen
FROM tugas_tambahan_dosen t
WHERE NOT EXISTS (SELECT 1 FROM pemetaan_tugas_tambahan m WHERE lower(m.jenis_tugas) = lower(trim(t.jenis_tugas)))
GROUP BY t.jenis_tugas ORDER BY count(*) DESC;

CREATE VIEW v_prodi_belum_dikenal AS
SELECT p.program_studi, p.jenjang_pendidikan, count(*)::int AS jumlah_kelas
FROM pengajaran p
WHERE p.program_studi IS NOT NULL AND NOT EXISTS (SELECT 1 FROM program_studi ps WHERE lower(ps.nama_prodi) = lower(trim(p.program_studi)))
GROUP BY p.program_studi, p.jenjang_pendidikan ORDER BY count(*) DESC;

CREATE VIEW v_kelas_belum_dikenali AS
SELECT pg.kelas, count(*)::int AS jumlah, min(pg.program_studi) AS contoh_prodi, min(pg.mata_kuliah) AS contoh_mk
FROM pengajaran pg
WHERE pg.jenis_kelas = 'Reguler' AND upper(trim(pg.kelas)) !~ '^([A-Z]{1,6}[ -]?)?[0-9]{1,2}[ -]?[A-Z]?$'
GROUP BY pg.kelas ORDER BY count(*) DESC;

-- ============ 5. PENYELARASAN DATA (MIGRASI 5, 9, 10, 14) ============

UPDATE dosen d SET golongan = NULL
 WHERE d.golongan IS NOT NULL
   AND d.golongan = (SELECT CASE WHEN r.nilai ~* '^\s*IV' THEN 'IV' WHEN r.nilai ~* '^\s*III' THEN 'III' END
                       FROM riwayat_kepegawaian r
                      WHERE r.id_dosen = d.id_dosen AND r.jenis = 'golongan' AND r.berlaku_sampai IS NULL
                      ORDER BY r.berlaku_mulai DESC NULLS LAST, r.id DESC LIMIT 1);

UPDATE kegiatan_nonpengajaran k
SET stat_bkd = s.st
FROM (
    SELECT k2.id_kegiatan, min(b.stat_kegiatan) AS st, count(DISTINCT b.stat_kegiatan) AS n
    FROM kegiatan_nonpengajaran k2
    JOIN bkd_pengajaran b
      ON b.id_dosen = k2.id_dosen AND b.id_smt = k2.id_smt
     AND lower(trim(b.nm_kat)) = lower(trim(k2.kategori))
     AND lower(trim(b.judul_keg)) = lower(trim(b.nm_kat))
    WHERE k2.jenis = 'Pembimbing Akademik' AND k2.stat_bkd IS NULL AND b.unsur = 'ajar' AND b.stat_kegiatan IS NOT NULL
    GROUP BY k2.id_kegiatan
) s
WHERE k.id_kegiatan = s.id_kegiatan AND s.n = 1;

UPDATE kegiatan_nonpengajaran k
SET stat_bkd = s.st
FROM (
    SELECT k2.id_kegiatan, min(b.stat_kegiatan) AS st, count(DISTINCT b.stat_kegiatan) AS n
    FROM kegiatan_nonpengajaran k2
    JOIN bkd_pengajaran b
      ON b.id_dosen = k2.id_dosen AND b.id_smt = k2.id_smt
     AND lower(trim(b.nm_kat)) = lower(trim(k2.kategori))
     AND lower(trim(b.judul_keg)) = lower(trim(k2.judul))
    WHERE k2.stat_bkd IS NULL AND k2.sumber = 'sister_bimbingan' AND b.unsur = 'ajar' AND b.stat_kegiatan IS NOT NULL
    GROUP BY k2.id_kegiatan
) s
WHERE k.id_kegiatan = s.id_kegiatan AND s.n = 1;

UPDATE kegiatan_nonpengajaran k
SET stat_bkd = s.st
FROM (
    SELECT k2.id_kegiatan, min(b.stat_kegiatan) AS st, count(DISTINCT b.stat_kegiatan) AS n
    FROM kegiatan_nonpengajaran k2
    JOIN bkd_pengajaran b ON b.id_dosen = k2.id_dosen AND b.id_smt = k2.id_smt AND b.id_katgiat = 110601
    WHERE k2.jenis = 'Pembimbing Akademik' AND k2.stat_bkd IS NULL AND b.unsur = 'ajar' AND b.stat_kegiatan IS NOT NULL
    GROUP BY k2.id_kegiatan
) s
WHERE k.id_kegiatan = s.id_kegiatan AND s.n = 1;

-- ============ 6. MIGRASI 15 ============
-- Jurusan dosen kembali ke pengaturan awal (diisi dari SISTER atau manual). Sinkronisasi Personalia tidak lagi mengisi dosen.id_jurusan,
-- jadi nilai lama dari homebase (prodi) dikosongkan; sinkronisasi SISTER berikutnya mengisinya kembali.
UPDATE dosen SET id_jurusan = NULL WHERE personalia_diambil IS NOT NULL;
