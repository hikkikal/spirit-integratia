<?php

namespace App\Support;

/**
 * Honor PER MINGGU dari data Academia (tabel academia_hasil, hasil sinkronisasi), dengan tarif dari Personalia (tarif_honor_personalia)
 * dan jabatan/golongan menurut tanggal (riwayat_kepegawaian). PHP murni: database lewat $baca / $tulis seperti HitungHonor.
 *
 * Aturan:
 *  - Tiap minggu dihitung sendiri dari SKS kelas yang punya pertemuan pada minggu itu (minggu 1 ada 12 SKS dihitung 12, minggu 2 ada 10 SKS dihitung 10).
 *    SKS kelas team teaching dibagi jumlah dosen (bagian dosen ini).
 *  - Tanggal acuan = Senin minggu itu. Jabatan fungsional, golongan (pajak), tugas tambahan (SKS wajib), dan masa berlaku tarif diambil pada tanggal itu,
 *    jadi minggu sebelum kenaikan jabatan memakai nilai lama dan minggu sesudahnya nilai baru.
 *  - Pembagian SKS wajib / 100% / 50% / 0% dan urutan tarif memakai HitungHonor::hitung (Perdir 11/2025), hanya saja per minggu.
 *  - Tarif: baris tarif_honor_personalia menurut jabatan fungsional + jenis kelas (+ golongan bila baris itu menyebut golongan). Dicocokkan lewat id,
 *    cadangan lewat nama. Tarif tidak ditemukan = honor kelas itu Rp0 dan ditandai (tidak ditebak). Beberapa tarif berbeda yang sama-sama cocok =
 *    dipakai yang terendah dan ditandai.
 *  - Basis (pengaturan basis_honor_minggu): rencana = semua pertemuan terjadwal, realisasi = pertemuan terealisasi, approval = pertemuan yang realisasinya
 *    disetujui. Proyeksi (rencana) selalu disimpan juga.
 *  - Dosen yang perhitungan semesternya sudah terverifikasi, disesuaikan, atau terkunci tidak dihitung ulang (minggunya dibekukan). Periode terkunci tidak disentuh.
 */
final class HonorMinggu
{
    public const DOSEN = "SELECT ah.id_dosen, ah.data, d.nama_sdm, p.status_verifikasi, p.sks_wajib::text AS sks_wajib, p.sumber_sks_wajib,
            jf.nama_jabfung AS jabfung_kini, g.golongan AS golongan_kini, d.golongan AS golongan_manual
        FROM academia_hasil ah JOIN dosen d ON d.id_dosen = ah.id_dosen
        LEFT JOIN perhitungan p ON p.id_dosen = ah.id_dosen AND p.id_smt = ah.id_smt
        LEFT JOIN jabatan_fungsional jf ON jf.id_jabfung = d.id_jabfung LEFT JOIN v_dosen_golongan g ON g.id_dosen = d.id_dosen
        WHERE ah.id_smt = :smt ORDER BY d.nama_sdm, d.id_dosen";
    public const RIWAYAT = "SELECT id_dosen::text AS id_dosen, jenis, nilai, nilai_id, berlaku_mulai::text AS mulai, berlaku_sampai::text AS sampai
        FROM riwayat_kepegawaian WHERE jenis IN ('jabfung', 'golongan', 'struktural')";
    public const TARIF = "SELECT id_ref_honor::text AS id_ref_honor, honor::text AS honor, expired_date::text AS expired, id_jabatan::text AS id_jabatan, nama_jabatan,
            id_golongan::text AS id_golongan, kode_golongan, nama_pangkat, id_jenis_kelas::text AS id_jenis_kelas, nama_jenis_kelas FROM tarif_honor_personalia";
    // Referensi jabatan struktural Personalia (endpoint 21). wajib_mengajar di API terisi 0, jadi yang dipakai adalah level (DT-1/2/3).
    public const JABSTRUK = "SELECT id_jabstruk::text AS id, lower(btrim(nama_jabstruk)) AS nama, nama_level_struktural AS level FROM ref_jabstruk_personalia";
    public const SIMPAN = HitungHonor::SIMPAN;
    public const BASIS = "SELECT nilai FROM pengaturan WHERE kunci = 'basis_honor_minggu'";
    public const HAPUS = "DELETE FROM honor_minggu WHERE id_dosen = CAST(:d AS uuid) AND id_smt = :s";
    public const TAMBAH_MINGGU = "INSERT INTO honor_minggu (id_dosen, id_smt, minggu, dari, sampai, tanggal_acuan, sks, sks_wajib, sks_lebih, sks_100, sks_50, sks_0,
            jabfung, golongan, pph, bruto, pajak, netto, bruto_rencana, pajak_rencana, netto_rencana, basis, catatan)
        VALUES (CAST(:d AS uuid), :s, :m, CAST(:dari AS date), CAST(:sampai AS date), CAST(:acuan AS date), CAST(:sks AS numeric), CAST(:wajib AS numeric), CAST(:lebih AS numeric),
            CAST(:s100 AS numeric), CAST(:s50 AS numeric), CAST(:s0 AS numeric), :jab, :gol, CAST(:pph AS numeric), :bruto, :pajak, :netto, :br, :pr, :nr, :basis, :cat)";
    public const TAMBAH_KELAS = "INSERT INTO honor_minggu_kelas (id_dosen, id_smt, minggu, urutan, id_kelas, mata_kuliah, kelas, jenis_kelas, id_jenis_kelas, sks_kelas,
            sks_wajib_terpakai, sks_100, sks_50, sks_0, tarif_per_sks, id_ref_honor, bruto, pajak, netto)
        VALUES (CAST(:d AS uuid), :s, :m, :u, :ik, :mk, :kl, :jk, :ijk, CAST(:sks AS numeric), CAST(:wajib AS numeric), CAST(:s100 AS numeric), CAST(:s50 AS numeric), CAST(:s0 AS numeric),
            :tarif, CAST(:ref AS uuid), :bruto, :pajak, :netto)";

    // ------------------------------------------------------------------ kepegawaian menurut tanggal

    /** Nilai yang berlaku pada $tanggal dari baris riwayat satu dosen dan satu jenis; yang tanggal mulainya paling akhir menang. @return array{nilai:string,nilai_id:?string}|null */
    /**
     * Kunci SKS wajib (dt1/dt2/dt3) dari jabatan struktural Personalia, atau null bila bukan DT-1/2/3.
     * Urutan: level pada teks jabatan -> referensi jabstruk menurut id jabatan -> referensi menurut nama jabatan (nama terpanjang yang cocok di awal).
     * Level DS/TPND, tidak dikenal, atau ambigu dianggap bukan DT.
     */
    public static function kunciStruktural(array $str, array $refId, array $refNama): ?string
    {
        $dt = fn (?string $t) => $t !== null && preg_match('/\bDT\s*-?\s*([123])\b/i', $t, $m) ? 'dt' . $m[1] : null;
        if (($k = $dt($str['nilai'])) !== null) {
            return $k;
        }
        if (! empty($str['nilai_id']) && isset($refId[$str['nilai_id']])) {
            return $dt($refId[$str['nilai_id']]);
        }
        $n = preg_replace('/\s+/', ' ', mb_strtolower(trim($str['nilai'])));
        $pilih = null;
        foreach ($refNama as $nama => $level) {
            if ($nama !== '' && str_starts_with($n, $nama) && ($pilih === null || strlen($nama) > strlen($pilih))) {
                $pilih = $nama;
            }
        }
        if ($pilih === null || count($refNama[$pilih]) !== 1) {
            return null;
        }
        return $dt((string) array_key_first($refNama[$pilih]));
    }

    public static function pada(array $baris, string $tanggal): ?array
    {
        $pilih = null;
        foreach ($baris as $r) {
            $r = (array) $r;
            if (($r['mulai'] === null || $r['mulai'] <= $tanggal) && ($r['sampai'] === null || $r['sampai'] >= $tanggal)
                && ($pilih === null || ($r['mulai'] !== null && ($pilih['mulai'] === null || $r['mulai'] > $pilih['mulai'])))) {
                $pilih = $r;
            }
        }
        return $pilih === null ? null : ['nilai' => (string) $pilih['nilai'], 'nilai_id' => $pilih['nilai_id'] ?? null];
    }

    /** Kode golongan dari teks "IV/a - Pembina": ['IV', 'IV/a'] (golongan pajak, kode lengkap), atau [null, kode/teks] bila bukan III/IV. */
    public static function uraiGolongan(?string $nama): array
    {
        $n = trim((string) $nama);
        if (preg_match('/^\s*(IV|III|II|I)\s*\/\s*([a-e])?/i', $n, $m)) {
            $g = strtoupper($m[1]);
            return [in_array($g, ['III', 'IV'], true) ? $g : null, $g . (isset($m[2]) && $m[2] !== '' ? '/' . strtolower($m[2]) : '')];
        }
        return [null, $n];
    }

    // ------------------------------------------------------------------ tarif

    private static function n(?string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string) $s))));
    }

    /**
     * Tarif per SKS dari tarif_honor_personalia untuk satu kelas pada satu tanggal.
     * @param list<object|array> $tarif
     * @return array{honor:int,id:?string,catatan:?string}|null  null = tidak ada tarif yang cocok
     */
    public static function pilihTarif(array $tarif, ?string $jabId, ?string $jabNama, ?string $golId, ?string $golKode, ?string $jkId, ?string $jkNama, string $tanggal): ?array
    {
        $baris = array_map(fn ($t) => (array) $t, $tarif);
        $aktif = array_values(array_filter($baris, fn ($t) => ($t['expired'] ?? null) === null || $t['expired'] >= $tanggal));
        // jenis kelas: id didahulukan; nama dipakai bila tidak ada baris yang cocok lewat id
        $cocokJk = fn (array $rows) => (($x = array_values(array_filter($rows, fn ($t) => $jkId !== null && $jkId !== '' && ($t['id_jenis_kelas'] ?? '') === $jkId))) !== [])
            ? $x : array_values(array_filter($rows, fn ($t) => $jkNama !== null && $jkNama !== '' && self::n($t['nama_jenis_kelas'] ?? '') === self::n($jkNama)));
        $cocokJab = fn (array $rows) => (($x = array_values(array_filter($rows, fn ($t) => $jabId !== null && $jabId !== '' && ($t['id_jabatan'] ?? '') === $jabId))) !== [])
            ? $x : array_values(array_filter($rows, fn ($t) => $jabNama !== null && $jabNama !== '' && HitungHonor::jabfungDasar($t['nama_jabatan'] ?? '') === HitungHonor::jabfungDasar($jabNama)));
        $cand = $cocokJab($cocokJk($aktif));
        // golongan: baris yang menyebut golongan hanya berlaku untuk golongan itu; yang tanpa golongan berlaku untuk semua
        $khusus = array_values(array_filter($cand, fn ($t) => ($t['id_golongan'] ?? '') !== '' || trim((string) ($t['kode_golongan'] ?? '')) !== ''));
        $cocokGol = array_values(array_filter($khusus, fn ($t) => ($golId !== null && $golId !== '' && ($t['id_golongan'] ?? '') === $golId)
            || ($golKode !== null && $golKode !== '' && trim((string) ($t['kode_golongan'] ?? '')) !== '' && self::n($t['kode_golongan']) === self::n($golKode))));
        $umum = array_values(array_filter($cand, fn ($t) => ($t['id_golongan'] ?? '') === '' && trim((string) ($t['kode_golongan'] ?? '')) === ''));
        $pakai = $cocokGol !== [] ? $cocokGol : $umum;
        if ($pakai === []) {
            return null;
        }
        usort($pakai, fn ($a, $b) => (int) $a['honor'] <=> (int) $b['honor']);
        $beda = count(array_unique(array_map(fn ($t) => (int) $t['honor'], $pakai))) > 1;
        return ['honor' => (int) $pakai[0]['honor'], 'id' => $pakai[0]['id_ref_honor'] ?? null,
            'catatan' => $beda ? 'ada beberapa tarif berbeda yang sama-sama cocok, dipakai yang terendah' : null];
    }

    // ------------------------------------------------------------------ satu periode

    /**
     * @param callable $baca  fn(string $sql, array $params): array (baris berupa objek)
     * @param callable $tulis fn(string $sql, array $params): void
     * @return array{periode:string,basis:string,dosen:int,dihitung:int,minggu:int,bruto:int,ditandai:int,dilewati:array,tanpa_tarif:string[],perlu_ditentukan:string[]}
     */
    public static function hitungPeriode(callable $baca, callable $tulis, string $idSmt, string $idDosen = ''): array
    {
        $per = $baca(HitungHonor::PERIODE, ['smt' => $idSmt])[0] ?? null;
        if ($per === null) {
            throw new \DomainException('Periode tidak ditemukan.', 404);
        }
        if ($per->terkunci) {
            throw new \DomainException('Periode ini sudah dikunci dan tidak dapat dihitung ulang.', 409);
        }
        // Arahan PNJ: Integrasia tidak menghitung honor sendiri. Bawaan: angka diambil dari rekap penghasilan Academia.
        // Pengaturan 'sumber_honor' = 'integrasia' menyalakan kembali perhitungan lama (cadangan).
        if (($baca("SELECT nilai FROM pengaturan WHERE kunci = 'sumber_honor'", [])[0]->nilai ?? 'academia') !== 'integrasia') {
            return RekapAcademia::terapkan($baca, $tulis, $idSmt, $idDosen, $per);
        }
        $hasil = ['periode' => $per->label, 'basis' => 'rencana', 'dosen' => 0, 'dihitung' => 0, 'minggu' => 0, 'bruto' => 0, 'ditandai' => 0,
            'dilewati' => ['disesuaikan' => 0, 'terverifikasi' => 0, 'terkunci' => 0], 'tanpa_tarif' => [], 'perlu_ditentukan' => []];
        $basis = $baca(self::BASIS, [])[0]->nilai ?? 'rencana';
        $basis = in_array($basis, ['rencana', 'realisasi', 'approval'], true) ? $basis : 'rencana';
        $hasil['basis'] = $basis;
        $kolomBasis = ['rencana' => 'rencana', 'realisasi' => 'realisasi', 'approval' => 'disetujui'][$basis];

        $aturan = array_column(array_map(fn ($a) => (array) $a, $baca(HitungHonor::ATURAN, [])), 'nilai', 'kunci');
        $pajak = array_column(array_map(fn ($a) => (array) $a, $baca(HitungHonor::PAJAK, [])), 'bp', 'golongan');
        $tarif = $baca(self::TARIF, []);
        $wajibAturan = ['ds' => HitungHonor::perseratus($aturan['sks_wajib_ds'] ?? 10), 'dt1' => HitungHonor::perseratus($aturan['sks_wajib_dt1'] ?? 4),
            'dt2' => HitungHonor::perseratus($aturan['sks_wajib_dt2'] ?? 5), 'dt3' => HitungHonor::perseratus($aturan['sks_wajib_dt3'] ?? 6)];
        $b100 = HitungHonor::perseratus($aturan['batas_sks_100'] ?? 6);
        $b50 = HitungHonor::perseratus($aturan['batas_sks_50'] ?? 4);
        $petaDasar = array_column(array_map(fn ($a) => (array) $a, $baca(HitungHonor::PEMETAAN, [])), 'kelompok', 'jenis');
        $riwayat = [];
        foreach ($baca(self::RIWAYAT, []) as $r) {
            $riwayat[$r->id_dosen][$r->jenis][] = (array) $r;
        }
        $refId = [];
        $refNama = [];
        foreach ($baca(self::JABSTRUK, []) as $r) {
            $refId[$r->id] = $r->level;
            $refNama[preg_replace('/\s+/', ' ', $r->nama)][$r->level ?? ''] = true;
        }
        $tugasPerTanggal = [];   // tanggal => [id_dosen => [jenis...]]; tugas dibaca sekali per tanggal acuan
        $petaPerTanggal = [];

        foreach ($baca(self::DOSEN, ['smt' => $idSmt]) as $d) {
            if ($idDosen !== '' && (string) $d->id_dosen !== $idDosen) {
                continue;
            }
            if ($d->status_verifikasi !== null && $d->status_verifikasi !== 'draf') {
                $hasil['dilewati'][$d->status_verifikasi]++;   // sudah disesuaikan/terverifikasi/terkunci: minggunya dibekukan
                continue;
            }
            $data = json_decode((string) $d->data, true);
            $tulis(self::HAPUS, ['d' => $d->id_dosen, 's' => $idSmt]);
            if (! is_array($data) || empty($data['minggu'])) {
                continue;
            }
            $info = [];
            foreach ($data['kelas'] ?? [] as $k) {
                $info[$k['id_kelas'] ?? ''] = $k;
            }
            // Seluruh kelas dosen pada semester ini (yang punya pertemuan terjadwal). Pembagian SKS wajib / lebih ditentukan atas SELURUH kelas ini
            // (wajib dari tarif terendah, lebih dari tarif tertinggi), lalu tiap minggu hanya membayar kelas yang hadir minggu itu. Dengan begitu
            // minggu yang kelasnya sedikit tidak menggeser kelas bertarif tinggi menjadi "wajib".
            $semuaKelas = [];
            foreach ($data['minggu'] as $mm) {
                foreach ($mm['kelas'] ?? [] as $kk) {
                    if ((int) ($kk['rencana'] ?? 0) > 0) {
                        $semuaKelas[($kk['id_kelas'] ?? '') . '|' . ($kk['mk'] ?? '') . '|' . ($kk['kelas'] ?? '')] ??= $kk;
                    }
                }
            }
            $manual = $d->status_verifikasi === 'draf' && $d->sumber_sks_wajib === 'manual';
            $adaMinggu = false;
            $ring = ['n' => 0, 'sks' => 0, 'wajib' => 0, 'lebih' => 0, 's100' => 0, 's50' => 0, 's0' => 0, 'bruto' => 0, 'pajak' => 0, 'netto' => 0];
            $flagDosen = [];
            $tanpaDosen = [];
            $sumberWajib = $manual ? 'manual' : 'default';
            foreach ($data['minggu'] as $m) {
                if (empty($m['kelas']) || empty($m['dari'])) {
                    continue;
                }
                $tgl = (new \DateTimeImmutable((string) $m['dari']))->modify('monday this week')->format('Y-m-d');
                $kelasBasis = array_values(array_filter($m['kelas'], fn ($k) => (int) ($k[$kolomBasis] ?? 0) > 0));
                $kelasRencana = array_values(array_filter($m['kelas'], fn ($k) => (int) ($k['rencana'] ?? 0) > 0));
                if ($kelasRencana === []) {
                    continue;
                }
                $flags = [];
                // jabatan dan golongan pada tanggal acuan
                $jab = self::pada($riwayat[(string) $d->id_dosen]['jabfung'] ?? [], $tgl);
                $jabNama = $jab['nilai'] ?? null;
                if ($jab === null && ($d->jabfung_kini ?? null) !== null) {
                    $jabNama = $d->jabfung_kini;
                    $flags[] = 'riwayat jabatan belum ada, dipakai jabatan fungsional saat ini (' . $jabNama . ')';
                }
                $gol = self::pada($riwayat[(string) $d->id_dosen]['golongan'] ?? [], $tgl);
                [$golPajak, $golKode] = $gol !== null ? self::uraiGolongan($gol['nilai']) : [null, null];
                if (($d->golongan_manual ?? null) !== null) {
                    $golPajak = $d->golongan_manual;   // koreksi manual Keuangan menimpa data Personalia (sama seperti KoreksiDosen)
                } elseif ($golPajak === null && ($d->golongan_kini ?? null) !== null && $gol === null) {
                    $golPajak = $d->golongan_kini;
                }
                if ($golPajak === null) {
                    $flags[] = 'golongan pada ' . $tgl . ' belum diketahui, pajak sementara memakai golongan III (perlu pengecekan)';
                }
                $bp = (int) ($pajak[$golPajak ?? 'III'] ?? $pajak['III'] ?? 0);
                if ($jabNama === null) {
                    $flags[] = 'jabatan fungsional pada ' . $tgl . ' belum diketahui, tarif tidak dapat dipilih (perlu pengecekan)';
                }
                // SKS wajib pada tanggal acuan
                if ($manual) {
                    $wajibH = HitungHonor::perseratus($d->sks_wajib);
                } else {
                    if (! isset($tugasPerTanggal[$tgl])) {
                        $tugasPerTanggal[$tgl] = [];
                        $petaPerTanggal[$tgl] = $petaDasar;
                        foreach ($baca(HitungHonor::TUGAS, ['tgl' => $tgl, 'tgl2' => $tgl]) as $t) {
                            $j = mb_strtolower(trim($t->jenis_tugas));
                            if ($t->kelompok_manual !== null) {
                                $j .= ' [kelompok ' . $t->kelompok_manual . ']';
                                $petaPerTanggal[$tgl][$j] = (int) $t->kelompok_manual;
                            }
                            $tugasPerTanggal[$tgl][$t->id_dosen][] = $j;
                        }
                    }
                    $str = self::pada($riwayat[(string) $d->id_dosen]['struktural'] ?? [], $tgl);
                    $kunciStr = $str === null ? null : self::kunciStruktural($str, $refId, $refNama);
                    if ($kunciStr !== null) {
                        $kunci = $kunciStr;   // Personalia: level struktural DT-1/2/3 pada tanggal itu
                        $sumberWajib = 'tugas_tambahan';
                    } else {
                        // Tanpa jabatan DT dari Personalia: hanya koreksi manual Keuangan (tugas tambahan sumber 'manual') yang berlaku; selain itu Dosen Biasa.
                        [$kunci, $catat] = HitungHonor::kelompokWajib($tugasPerTanggal[$tgl][$d->id_dosen] ?? [], $petaPerTanggal[$tgl]);
                        if ($catat !== null) {
                            $flags[] = $catat;
                        }
                        $sumberWajib = $kunci === 'ds' ? 'default' : 'tugas_tambahan';
                    }
                    $wajibH = $wajibAturan[$kunci];
                }
                $tanpa = [];
                $hitung = function (array $kelasMinggu) use ($semuaKelas, $info, $tarif, $jab, $jabNama, $gol, $golKode, $tgl, $wajibH, $b100, $b50, $bp, &$flags, &$tanpa) {
                    $daftar = [];
                    $hadir = [];
                    foreach ($kelasMinggu as $k) {
                        $hadir[($k['id_kelas'] ?? '') . '|' . ($k['mk'] ?? '') . '|' . ($k['kelas'] ?? '')] = true;
                    }
                    foreach (array_replace($semuaKelas, array_combine(array_map(fn ($k) => ($k['id_kelas'] ?? '') . '|' . ($k['mk'] ?? '') . '|' . ($k['kelas'] ?? ''), $kelasMinggu), $kelasMinggu)) as $k) {
                        $i = $info[$k['id_kelas'] ?? ''] ?? [];
                        $jml = (int) ($k['jml_dosen'] ?? $i['jml_dosen'] ?? 0);
                        $sks = (float) ($k['sks'] ?? $i['sks'] ?? 0);
                        $daftar[] = ['id' => $k['id_kelas'] ?? '', 'sks' => HitungHonor::perseratus($jml > 1 ? $sks / $jml : $sks), 'jenis' => (string) ($k['jenis'] ?? $i['jenis'] ?? ''),
                            'mk' => (string) ($k['mk'] ?? ''), 'kelas' => (string) ($k['kelas'] ?? ''), 'ijk' => (string) (($k['id_jenis_kelas'] ?? '') !== '' ? $k['id_jenis_kelas'] : ($i['id_jenis_kelas'] ?? ''))];
                    }
                    $refs = [];
                    $r = HitungHonor::hitung($daftar, $wajibH, $b100, $b50, $bp, function (string $jenis, array $k) use ($tarif, $jab, $jabNama, $gol, $golKode, $tgl, &$flags, &$tanpa, &$refs, $hadir) {
                        $ada = isset($hadir[$k['id'] . '|' . $k['mk'] . '|' . $k['kelas']]);
                        $t = $jabNama === null ? null : self::pilihTarif($tarif, $jab['nilai_id'] ?? null, $jabNama, $gol['nilai_id'] ?? null, $golKode, $k['ijk'] !== '' ? $k['ijk'] : null, $jenis !== '' ? $jenis : null, $tgl);
                        if ($t === null) {
                            if ($ada) {
                                $flags[] = 'tarif tidak ditemukan untuk kelas ' . $k['mk'] . ' (' . $k['kelas'] . '), jenis kelas "' . ($jenis !== '' ? $jenis : '-') . '", jabatan ' . ($jabNama ?? 'kosong') . ': honor kelas ini Rp0 (ditangguhkan)';
                                $tanpa[$k['mk'] . ' (' . $k['kelas'] . ')'] = true;   // dilengkapi nama dosen di bawah
                            }
                            return ['id' => null, 'honor' => 0];
                        }
                        if ($t['catatan'] !== null && $ada) {
                            $flags[] = $t['catatan'] . ' untuk kelas ' . $k['mk'] . ' (' . $k['kelas'] . ')';
                        }
                        $refs[$k['id'] . '|' . $k['mk'] . '|' . $k['kelas']] = $t['id'];
                        return ['id' => null, 'honor' => $t['honor']];
                    });
                    // hanya kelas yang hadir minggu ini yang dilaporkan dan dibayar; pembagian wajib/lebih sudah ditentukan atas seluruh kelas semester
                    $detail = [];
                    $tot = ['sks' => 0, 'wajib' => 0, 's100' => 0, 's50' => 0, 's0' => 0, 'bruto' => 0, 'pajak' => 0];
                    $ke = [];
                    foreach ($daftar as $dk) {
                        $ke[$dk['id']] = $dk;
                    }
                    foreach ($r['detail'] as $x) {
                        $dk = $ke[$x['id_pengajaran']] ?? null;
                        if ($dk === null || ! isset($hadir[$dk['id'] . '|' . $dk['mk'] . '|' . $dk['kelas']])) {
                            continue;
                        }
                        $x['urutan'] = count($detail) + 1;
                        $detail[] = $x;
                        foreach (['sks', 'wajib', 's100', 's50', 's0', 'bruto', 'pajak'] as $c) {
                            $tot[$c] += $x[$c];
                        }
                    }
                    $tot['lebih'] = $tot['sks'] - $tot['wajib'];
                    $tot['netto'] = $tot['bruto'] - $tot['pajak'];
                    return [['detail' => $detail, 'total' => $tot], $refs, array_values(array_filter($daftar, fn ($dk) => isset($hadir[$dk['id'] . '|' . $dk['mk'] . '|' . $dk['kelas']])))];
                };
                [$rB, $refB, $dafB] = $kelasBasis === [] ? [null, [], []] : $hitung($kelasBasis);
                [$rR] = $kolomBasis === 'rencana' ? [$rB] : $hitung($kelasRencana);
                $rR ??= $rB;
                $tB = $rB['total'] ?? ['sks' => 0, 'wajib' => 0, 'lebih' => 0, 's100' => 0, 's50' => 0, 's0' => 0, 'bruto' => 0, 'pajak' => 0, 'netto' => 0];
                $tR = $rR['total'];
                foreach (array_keys($tanpa) as $x) {
                    $tanpaDosen[$d->nama_sdm . ' (tarif ' . $x . ')'] = true;
                }
                foreach ($flags as $f) {
                    $flagDosen[$f] = true;
                }
                if ((int) $tB['sks'] > 0) {
                    $ring['n']++;
                }
                if ((int) $tB['sks'] > (int) ($ring['puncak']['sks'] ?? -1)) {
                    $ring['puncak'] = $tB;   // minggu dengan beban penuh: SKS ringkasan semester diambil dari sini (bukan rata-rata, supaya bulat kecuali team teaching)
                }
                $ring['wajibH'] = $wajibH;
                foreach (['sks', 'wajib', 'lebih', 's100', 's50', 's0', 'bruto', 'pajak', 'netto'] as $c) {
                    $ring[$c] += (int) $tB[$c];
                }
                $adaMinggu = true;
                $tulis(self::TAMBAH_MINGGU, ['d' => $d->id_dosen, 's' => $idSmt, 'm' => (int) $m['no'], 'dari' => $m['dari'], 'sampai' => $m['sampai'] ?? null, 'acuan' => $tgl,
                    'sks' => HitungHonor::desimal($tB['sks']), 'wajib' => HitungHonor::desimal($tB['wajib']), 'lebih' => HitungHonor::desimal($tB['lebih']),
                    's100' => HitungHonor::desimal($tB['s100']), 's50' => HitungHonor::desimal($tB['s50']), 's0' => HitungHonor::desimal($tB['s0']),
                    'jab' => $jabNama, 'gol' => $golKode ?? ($golPajak), 'pph' => HitungHonor::pphDesimal($bp), 'bruto' => $tB['bruto'], 'pajak' => $tB['pajak'], 'netto' => $tB['netto'],
                    'br' => $tR['bruto'], 'pr' => $tR['pajak'], 'nr' => $tR['netto'], 'basis' => $basis, 'cat' => $flags ? implode('; ', array_unique($flags)) : null]);
                if ($rB !== null) {
                    foreach ($rB['detail'] as $x) {
                        $k = $dafB[$x['urutan'] - 1] ?? null;   // urutan sesudah diurutkan oleh hitung(): cari lewat id_pengajaran (= id kelas)
                        $asal = null;
                        foreach ($dafB as $kk) {
                            if ($kk['id'] === $x['id_pengajaran']) {
                                $asal = $kk;
                                break;
                            }
                        }
                        $asal ??= $k ?? ['id' => '', 'mk' => '', 'kelas' => '', 'jenis' => '', 'ijk' => ''];
                        $tulis(self::TAMBAH_KELAS, ['d' => $d->id_dosen, 's' => $idSmt, 'm' => (int) $m['no'], 'u' => $x['urutan'], 'ik' => $asal['id'] !== '' ? $asal['id'] : null,
                            'mk' => $asal['mk'], 'kl' => $asal['kelas'], 'jk' => $asal['jenis'] !== '' ? $asal['jenis'] : null, 'ijk' => $asal['ijk'] !== '' ? $asal['ijk'] : null,
                            'sks' => HitungHonor::desimal($x['sks']), 'wajib' => HitungHonor::desimal($x['wajib']), 's100' => HitungHonor::desimal($x['s100']),
                            's50' => HitungHonor::desimal($x['s50']), 's0' => HitungHonor::desimal($x['s0']), 'tarif' => $x['tarif'],
                            'ref' => $refB[$asal['id'] . '|' . $asal['mk'] . '|' . $asal['kelas']] ?? null, 'bruto' => $x['bruto'], 'pajak' => $x['pajak'], 'netto' => $x['netto']]);
                    }
                }
                $hasil['minggu']++;
            }
            if ($adaMinggu) {
                $hasil['dosen']++;
                foreach (array_keys($tanpaDosen) as $x) {
                    $hasil['tanpa_tarif'][$x] = true;
                }
                // ringkasan semester (dibaca Data Honor, verifikasi, dashboard, ekspor): rupiah = jumlah semua minggu, SKS = beban minggu penuh (minggu dengan SKS tertinggi)
                $pk = $ring['puncak'] ?? ['sks' => 0, 'lebih' => 0, 's100' => 0, 's50' => 0, 's0' => 0];
                $simpan = $baca(self::SIMPAN, ['id' => $d->id_dosen, 'smt' => $idSmt, 'wajib' => HitungHonor::desimal((int) ($ring['wajibH'] ?? 0)), 'sumber' => $sumberWajib,
                    'terlaksana' => HitungHonor::desimal((int) $pk['sks']), 'lebih' => HitungHonor::desimal((int) $pk['lebih']), 's100' => HitungHonor::desimal((int) $pk['s100']),
                    's50' => HitungHonor::desimal((int) $pk['s50']), 's0' => HitungHonor::desimal((int) $pk['s0']),
                    'bruto' => $ring['bruto'], 'pajak' => $ring['pajak'], 'netto' => $ring['netto'],
                    'catatan' => $flagDosen ? implode('; ', array_keys($flagDosen)) : null]);
                if ($simpan !== []) {
                    $hasil['dihitung']++;
                    $hasil['bruto'] += $ring['bruto'];
                    if ($flagDosen) {
                        $hasil['ditandai']++;
                    }
                }
            }
        }
        $hasil['tanpa_tarif'] = array_keys($hasil['tanpa_tarif']);
        return $hasil;
    }
}
