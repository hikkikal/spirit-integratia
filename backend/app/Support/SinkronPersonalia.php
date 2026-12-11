<?php

namespace App\Support;

/**
 * Menarik data kepegawaian dari Open API PNJ dengan token SSO pengguna yang sedang login (hanya baca):
 *   20) Jurusan dan program studi (AcademiaV2)   -> jurusan.id_academia, prodi_academia
 *   19) Tarif honor (Personalia)                 -> tarif_honor_personalia (disimpan; dipakai perhitungan pada tahap 2)
 *   13) Dosen (Personalia: daftar + detail)      -> dosen (identitas, jabatan fungsional, golongan, homebase, jurusan) dan riwayat_kepegawaian
 * Dijalankan SEBELUM SISTER: daftar dosen yang ditarik dari SISTER diambil dari tabel dosen hasil langkah ini.
 * Tidak pernah melempar. Tiap endpoint disimpan atomik; kegagalan satu endpoint tidak menggagalkan yang lain, kecuali 401/403 (token).
 * Murni PDO + closure $get(path, query): array{status:int,json:mixed}, jadi bisa diuji tanpa Laravel.
 */
final class SinkronPersonalia
{
    public const ENDPOINT = [
        13 => ['Dosen (Personalia)', '/personalia/public/pegawai'],
        19 => ['Tarif Honor (Personalia)', '/personalia/public/ref/tarif-honor'],
        20 => ['Jurusan dan Program Studi (Academia)', '/academia/public/jurusan'],
        21 => ['Referensi Jabatan Struktural DT/DS (Personalia)', '/personalia/public/ref/jabstruk'],
    ];

    private array $stmt = [];

    /** @param callable(string,array):array{status:int,json:mixed} $get */
    public function __construct(private \PDO $db, private $get, private array $opsi = [])
    {
        $this->db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    }

    private function log(string $m): void
    {
        if (is_callable($this->opsi['log'] ?? null)) {
            ($this->opsi['log'])($m);
        }
    }

    private function q(string $sql, array $b = []): \PDOStatement
    {
        $s = $this->stmt[$sql] ??= $this->db->prepare($sql);
        $s->execute($b);
        return $s;
    }

    private function catat(?string $id, int $no, string $status, ?float $detik, int $rekord, ?string $ket): void
    {
        $this->log(match ($status) {
            'berhasil' => SinkronLog::selesai($no, $rekord, (float) $detik, $ket),
            'gagal' => SinkronLog::gagal($no, $ket, $detik),
            default => SinkronLog::dilewati($no, $ket),
        });
        if ($id === null) {
            return;
        }
        [$nama, $path] = self::ENDPOINT[$no];
        $this->q('INSERT INTO sinkronisasi_endpoint (id_sinkron, no, nama, path, status, detik, rekord, keterangan) VALUES (CAST(:id AS uuid), :no, :nama, :path, :st, :dt, :rk, :ket)
                  ON CONFLICT (id_sinkron, no) DO UPDATE SET status = EXCLUDED.status, detik = EXCLUDED.detik, rekord = EXCLUDED.rekord, keterangan = EXCLUDED.keterangan',
            ['id' => $id, 'no' => $no, 'nama' => $nama, 'path' => $path, 'st' => $status, 'dt' => $detik === null ? null : round($detik, 1), 'rk' => $rekord, 'ket' => $ket]);
    }

    /** Perbarui stempel denyut agar proses panjang (ratusan dosen) tidak dianggap macet oleh pemantau status. */
    private function denyut(?string $id): void
    {
        if ($id === null) {
            return;
        }
        try {
            $this->q('UPDATE sinkronisasi SET terakhir_aktif = now() WHERE id_sinkron = CAST(:id AS uuid)', ['id' => $id]);
        } catch (\Throwable $e) {
            // abaikan bila kolom/baris tidak ada pada database uji minimal
        }
    }

    /** Galat 401/403 = token (hentikan semua); lainnya = endpoint itu gagal. */
    private function periksa(?array $galat): void
    {
        if ($galat !== null && in_array($galat['status'], [401, 403], true)) {
            throw new AkademikGalat('Layanan PNJ menolak token SSO (HTTP ' . $galat['status'] . ' pada ' . $galat['path'] . '). Token sudah habis, atau akun ini belum diizinkan membaca API tersebut. Keluar lalu masuk lagi lewat SSO, kemudian ulangi sinkronisasi.');
        }
    }

    private static function pesanGalat(array $g): string
    {
        return 'HTTP ' . $g['status'] . ' pada ' . $g['path'] . ($g['status'] >= 500 ? ' (layanan PNJ sedang bermasalah; coba lagi nanti atau laporkan ke TIK)' : '');
    }

    /** @return array{ok:bool,dosen:int,pesan:?string} ok = daftar dosen berhasil diperbarui */
    public function jalankan(?string $idSinkron = null): array
    {
        $hasil = ['ok' => false, 'dosen' => 0, 'pesan' => null];
        try {
            $this->jurusan($idSinkron);
            $this->tarif($idSinkron);
            $this->jabstruk($idSinkron);
            $hasil = $this->dosen($idSinkron);
        } catch (AkademikGalat $e) {
            $this->log('Personalia: GAGAL: ' . $e->getMessage());
            foreach (array_keys(self::ENDPOINT) as $no) {
                $this->catatKalauBelum($idSinkron, $no, $e->getMessage());
            }
            return ['ok' => false, 'dosen' => 0, 'pesan' => $e->getMessage()];
        } catch (\Throwable $e) {
            $p = 'Gagal memproses data Personalia: ' . mb_substr($e->getMessage(), 0, 250);
            $this->log('Personalia: GAGAL: ' . $p);
            foreach (array_keys(self::ENDPOINT) as $no) {
                $this->catatKalauBelum($idSinkron, $no, $p);
            }
            return ['ok' => false, 'dosen' => 0, 'pesan' => $p];
        }
        return $hasil;
    }

    private array $sudah = [];

    private function catatKalauBelum(?string $id, int $no, string $pesan): void
    {
        if (! isset($this->sudah[$no])) {
            $this->sudah[$no] = true;
            $this->catat($id, $no, 'gagal', null, 0, $pesan);
        }
    }

    // ---------------------------------------------------------------- pencocokan nama

    /** Huruf kecil, "&" menjadi "dan", tanda baca dibuang, spasi dirapikan. */
    public static function norm(?string $s): string
    {
        $s = mb_strtolower((string) $s);
        $s = str_replace('&', ' dan ', $s);
        $s = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $s);
        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /** Nama prodi tanpa awalan jenjang: "Sarjana Terapan Teknik Informatika" menjadi "teknik informatika". */
    public static function tanpaJenjang(?string $s): string
    {
        $n = self::norm(preg_replace('/\(.*?\)/u', ' ', (string) $s));   // "(Kampus Kab. Demak)" bukan bagian nama prodi
        $n = preg_replace('/^(program studi|prodi)\s+/', '', $n);
        $n = preg_replace('/^(sarjana terapan|diploma iii|diploma iv|diploma 3|diploma 4|diploma tiga|diploma empat|magister terapan|magister|doktor terapan|doktor|sarjana|d ?3|d ?4|s ?2|s ?3)\s+/', '', $n);
        return $n;
    }

    /** "IV/a - Pembina" menjadi "IV"; selain golongan III dan IV (II, PPPK, kosong) menjadi null: tidak ditebak. */
    public static function golongan(?string $nama): ?string
    {
        if (preg_match('/^\s*(IV|III)\s*\//i', (string) $nama, $m)) {
            return strtoupper($m[1]);
        }
        return null;
    }

    // ---------------------------------------------------------------- 20) jurusan + prodi

    private function jurusan(?string $id): void
    {
        $this->denyut($id);
        $t = microtime(true);
        $this->log(SinkronLog::mulai(20));
        $jur = Academia::ambilSemua($this->get, '/academia/public/jurusan', [], 50, 20);
        if ($jur['galat'] !== null && $jur['galat']['status'] === 404) {
            $jur = Academia::ambilSemua($this->get, '/academiav2/public/jurusan', [], 50, 20);
        }
        // Hanya 401 (token habis) yang menghentikan semua; 403 pada jurusan tidak memblokir tarif & dosen Personalia.
        if ($jur['galat'] !== null && $jur['galat']['status'] === 401) {
            $this->periksa($jur['galat']);
        }
        if ($jur['galat'] !== null || $jur['baris'] === []) {
            $m = $jur['galat'] !== null ? self::pesanGalat($jur['galat']) : 'Academia tidak mengembalikan data jurusan';
            $this->sudah[20] = true;
            $this->catat($id, 20, 'gagal', microtime(true) - $t, 0, $m . '. Jurusan dosen memakai data lama.');
            return;
        }
        $prodi = [];
        $muncul = [];   // id prodi => [id jurusan yang mengembalikannya]
        $gagalProdi = 0;
        foreach ($jur['baris'] as $j) {
            if (empty($j['id'])) {
                continue;
            }
            // AcademiaV2 mendukung filter id_jurusan; v1 mengabaikannya (mengembalikan semua prodi), jadi v2 didahulukan.
            $p = Academia::ambilSemua($this->get, '/academiav2/public/program-studi', ['id_jurusan' => $j['id']], 50, 20);
            if ($p['galat'] !== null && $p['galat']['status'] !== 401) {
                $p = Academia::ambilSemua($this->get, '/academia/public/program-studi', ['id_jurusan' => $j['id']], 50, 20);
            }
            if ($p['galat'] !== null && $p['galat']['status'] === 401) {
                $this->periksa($p['galat']);
            }
            if ($p['galat'] !== null) {
                $gagalProdi++;
                continue;
            }
            foreach ($p['baris'] as $x) {
                if (empty($x['id'])) {
                    continue;
                }
                $muncul[$x['id']][(string) $j['id']] = true;
                $prodi[$x['id']] = [
                    'kode' => (string) ($x['kode_program_studi'] ?? $x['kode_prodi'] ?? $x['kode'] ?? ''),
                    'nama' => (string) ($x['nama_program_studi'] ?? $x['nama_prodi'] ?? $x['nama'] ?? ''),
                    // jurusan milik rekord itu sendiri bila API menyertakannya
                    'sendiri' => (string) ($x['id_jurusan'] ?? $x['jurusan_id'] ?? ($x['jurusan']['id'] ?? '')),
                ];
            }
        }
        // Jurusan prodi: milik rekord sendiri; bila tidak ada, hanya bila prodi itu muncul di tepat satu jurusan.
        // Kalau filter API tidak bekerja, setiap prodi muncul di semua jurusan -> dibiarkan kosong, bukan ditebak.
        $ambigu = 0;
        foreach ($prodi as $pid => $p) {
            if ($p['sendiri'] !== '') {
                $prodi[$pid]['jurusan'] = $p['sendiri'];
            } elseif (count($muncul[$pid]) === 1) {
                $prodi[$pid]['jurusan'] = (string) array_key_first($muncul[$pid]);
            } else {
                $prodi[$pid]['jurusan'] = null;
                $ambigu++;
            }
        }
        $baru = [];
        $this->db->beginTransaction();
        try {
            $lokal = [];
            foreach ($this->q('SELECT id_jurusan, nama_jurusan, id_academia FROM jurusan')->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $lokal[self::norm($r['nama_jurusan'])] = $r;
            }
            $idLokal = [];   // id jurusan API => id jurusan lokal
            foreach ($jur['baris'] as $j) {
                if (empty($j['id'])) {
                    continue;
                }
                $nama = (string) ($j['nama_jurusan'] ?? $j['nama'] ?? '');
                $k = self::norm($nama);
                if (isset($lokal[$k])) {
                    $this->q('UPDATE jurusan SET id_academia = CAST(:a AS uuid) WHERE id_jurusan = CAST(:i AS uuid) AND (id_academia IS NULL OR id_academia = CAST(:a2 AS uuid))',
                        ['a' => $j['id'], 'a2' => $j['id'], 'i' => $lokal[$k]['id_jurusan']]);
                    $idLokal[$j['id']] = $lokal[$k]['id_jurusan'];
                    continue;
                }
                $ada = $this->q('SELECT id_jurusan FROM jurusan WHERE id_academia = CAST(:a AS uuid)', ['a' => $j['id']])->fetchColumn();
                if ($ada) {
                    $idLokal[$j['id']] = $ada;
                    continue;
                }
                if ($nama === '') {
                    continue;
                }
                $this->q('INSERT INTO jurusan (id_jurusan, nama_jurusan, id_academia) VALUES (CAST(:i AS uuid), :n, CAST(:i2 AS uuid)) ON CONFLICT DO NOTHING', ['i' => $j['id'], 'n' => $nama, 'i2' => $j['id']]);
                $idLokal[$j['id']] = $j['id'];
                $baru[] = $nama;
            }
            foreach ($prodi as $pid => $p) {
                $this->q('INSERT INTO prodi_academia (id_prodi_academia, kode, nama, id_jurusan) VALUES (CAST(:i AS uuid), :k, :n, CAST(:j AS uuid))
                          ON CONFLICT (id_prodi_academia) DO UPDATE SET kode = EXCLUDED.kode, nama = EXCLUDED.nama, id_jurusan = EXCLUDED.id_jurusan',
                    ['i' => $pid, 'k' => $p['kode'], 'n' => $p['nama'], 'j' => $p['jurusan'] === null ? null : ($idLokal[$p['jurusan']] ?? null)]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        $ket = count($jur['baris']) . ' jurusan, ' . count($prodi) . ' program studi'
            . ($baru ? '; jurusan baru dari API: ' . implode(', ', $baru) : '') . ($gagalProdi ? "; prodi $gagalProdi jurusan gagal diambil" : '')
            . ($ambigu ? "; $ambigu prodi tidak jelas jurusannya (API tidak memisahkan per jurusan), dikosongkan" : '');
        $this->sudah[20] = true;
        $this->catat($id, 20, 'berhasil', microtime(true) - $t, count($prodi), $ket);
    }

    // ---------------------------------------------------------------- 19) tarif honor

    private function tarif(?string $id): void
    {
        $this->denyut($id);
        $t = microtime(true);
        $this->log(SinkronLog::mulai(19));
        $r = Academia::ambilSemua($this->get, '/personalia/public/ref/tarif-honor', [], 100, 100);
        $this->periksa($r['galat']);
        if ($r['galat'] !== null || $r['baris'] === []) {
            $m = $r['galat'] !== null ? self::pesanGalat($r['galat']) : 'Personalia tidak mengembalikan data tarif';
            $this->sudah[19] = true;
            $this->catat($id, 19, 'gagal', microtime(true) - $t, 0, $m . '. Tarif lama dipertahankan.');
            return;
        }
        $uuid = fn ($v) => (is_string($v) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v)) ? $v : null;
        $teks = fn ($v) => ($v === null || trim((string) $v) === '') ? null : trim((string) $v);
        $dilewati = 0;
        $this->db->beginTransaction();
        try {
            $this->db->exec('DELETE FROM tarif_honor_personalia');
            foreach ($r['baris'] as $x) {
                $idRef = $uuid($x['id_ref_honor'] ?? null);
                if ($idRef === null || ! is_numeric($x['honor'] ?? null)) {
                    $dilewati++;
                    continue;
                }
                $exp = $teks($x['expired_date'] ?? null);
                $this->q('INSERT INTO tarif_honor_personalia (id_ref_honor, honor, expired_date, id_jabatan, nama_jabatan, id_golongan, kode_golongan, nama_pangkat, id_jenis_kelas, nama_pt, nama_jenis_kelas)
                          VALUES (CAST(:r AS uuid), :h, CAST(:e AS date), CAST(:j AS uuid), :nj, CAST(:g AS uuid), :kg, :np, CAST(:k AS uuid), :pt, :nk)
                          ON CONFLICT (id_ref_honor) DO NOTHING',
                    ['r' => $idRef, 'h' => $x['honor'], 'e' => $exp !== null && preg_match('/^\d{4}-\d{2}-\d{2}/', $exp) ? substr($exp, 0, 10) : null,
                        'j' => $uuid($x['id_jabatan'] ?? null), 'nj' => $teks($x['nama_jabatan'] ?? null), 'g' => $uuid($x['id_golongan'] ?? null),
                        'kg' => $teks($x['kode_golongan'] ?? null), 'np' => $teks($x['nama_pangkat'] ?? null), 'k' => $uuid($x['id_jenis_kelas'] ?? null),
                        'pt' => $teks($x['nama_pt'] ?? null), 'nk' => $teks($x['nama_jenis_kelas'] ?? null)]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        $n = (int) $this->db->query('SELECT count(*) FROM tarif_honor_personalia')->fetchColumn();
        $ket = "$n tarif" . ($dilewati ? "; $dilewati baris dilewati (id atau honor tidak valid)" : '');
        $this->sudah[19] = true;
        $this->catat($id, 19, 'berhasil', microtime(true) - $t, $n, $ket);
    }


    // ---------------------------------------------------------------- 21) referensi jabatan struktural (DT/DS)

    private function jabstruk(?string $id): void
    {
        $this->denyut($id);
        $t = microtime(true);
        $this->log(SinkronLog::mulai(21));
        $r = Academia::ambilSemua($this->get, '/personalia/public/ref/jabstruk', [], 100, 20);
        if ($r['galat'] !== null && $r['galat']['status'] === 401) {
            $this->periksa($r['galat']);
        }
        if ($r['galat'] !== null || $r['baris'] === []) {
            $m = $r['galat'] !== null ? self::pesanGalat($r['galat']) : 'Personalia tidak mengembalikan referensi jabatan struktural';
            $this->sudah[21] = true;
            $this->catat($id, 21, 'gagal', microtime(true) - $t, 0, $m . '. Data lama dipertahankan.');
            return;
        }
        $this->db->beginTransaction();
        try {
            $this->db->exec('DELETE FROM ref_jabstruk_personalia');
            foreach ($r['baris'] as $x) {
                $idJ = $this->uuid($x['id_jabstruk'] ?? ($x['id'] ?? null));
                $nama = $this->teks($x['nama_jabstruk'] ?? ($x['nama'] ?? null));
                if ($idJ === null || $nama === null) {
                    continue;
                }
                $this->q('INSERT INTO ref_jabstruk_personalia (id_jabstruk, nama_jabstruk, nama_level_struktural, wajib_mengajar, batasan_100, batasan_50, diambil)
                          VALUES (CAST(:i AS uuid), :n, :lvl, :w, :b100, :b50, now())
                          ON CONFLICT (id_jabstruk) DO UPDATE SET nama_jabstruk = EXCLUDED.nama_jabstruk,
                            nama_level_struktural = EXCLUDED.nama_level_struktural, wajib_mengajar = EXCLUDED.wajib_mengajar,
                            batasan_100 = EXCLUDED.batasan_100, batasan_50 = EXCLUDED.batasan_50, diambil = now()',
                    [
                        'i' => $idJ,
                        'n' => $nama,
                        'lvl' => $this->teks($x['nama_level_struktural'] ?? null),
                        'w' => is_numeric($x['wajib_mengajar'] ?? null) ? (int) $x['wajib_mengajar'] : null,
                        'b100' => is_numeric($x['batasan_100'] ?? null) ? (int) $x['batasan_100'] : null,
                        'b50' => is_numeric($x['batasan_50'] ?? null) ? (int) $x['batasan_50'] : null,
                    ]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        $n = (int) $this->db->query('SELECT count(*) FROM ref_jabstruk_personalia')->fetchColumn();
        $this->sudah[21] = true;
        $this->catat($id, 21, 'berhasil', microtime(true) - $t, $n, "$n referensi jabatan struktural (wajib mengajar & batasan SKS)");
    }

    // ---------------------------------------------------------------- 13) dosen

    /** @return array{ok:bool,dosen:int,pesan:?string} */
    private function dosen(?string $id): array
    {
        $this->denyut($id);
        $t = microtime(true);
        $this->log(SinkronLog::mulai(13));
        // Coba filter kategori_pegawai=pendidik; bila kosong atau ditolak parameter (400/422), coba 'Dosen' lalu tanpa filter.
        $kandidatFilter = [
            ['kategori_pegawai=pendidik', ['kategori_pegawai' => 'pendidik']],
            ['kategori_pegawai=Dosen', ['kategori_pegawai' => 'Dosen']],
            ['tanpa filter', []],
        ];
        $daftar = ['baris' => [], 'galat' => null];
        $filterTerpakai = '';
        foreach ($kandidatFilter as [$labelFilter, $qFilter]) {
            $coba = Academia::ambilSemua($this->get, '/personalia/public/pegawai', $qFilter, 100, 100);
            $this->periksa($coba['galat']);
            if ($coba['galat'] === null && $coba['baris'] !== []) {
                $daftar = $coba;
                $filterTerpakai = $labelFilter;
                break;
            }
            $daftar = $coba;
            // Hentikan fallback bila server error (5xx) agar tidak membanjiri API yang sedang bermasalah.
            if ($coba['galat'] !== null && $coba['galat']['status'] >= 500) {
                break;
            }
        }
        if ($daftar['galat'] !== null || $daftar['baris'] === []) {
            $m = $daftar['galat'] !== null ? self::pesanGalat($daftar['galat']) : 'Personalia tidak mengembalikan data pegawai (sudah dicoba filter pendidik, Dosen, dan tanpa filter)';
            $this->sudah[13] = true;
            $this->catat($id, 13, 'gagal', microtime(true) - $t, 0, $m . '. Data dosen lama dipakai.');
            return ['ok' => false, 'dosen' => 0, 'pesan' => $m];
        }
        $ids = [];
        $idTidakValid = 0;
        foreach ($daftar['baris'] as $b) {
            $validId = $this->uuid($b['id_sdm'] ?? null);
            if ($validId !== null) {
                $ids[$validId] = $b;
            } else {
                $idTidakValid++;
            }
        }
        if ($ids === []) {
            $m = 'Personalia mengembalikan ' . count($daftar['baris']) . ' baris pegawai tetapi tidak ada id_sdm UUID yang valid';
            $this->sudah[13] = true;
            $this->catat($id, 13, 'gagal', microtime(true) - $t, 0, $m . '. Data dosen lama dipakai.');
            return ['ok' => false, 'dosen' => 0, 'pesan' => $m];
        }
        $maks = (int) ($this->opsi['maks_dosen'] ?? 0);
        if ($maks > 0) {
            $ids = array_slice($ids, 0, $maks, true);
        }
        $this->log('  /personalia/public/pegawai: ' . count($ids) . " pegawai ditemukan (filter $filterTerpakai" . ($idTidakValid ? ", $idTidakValid id dilewati" : '') . '); mengambil rincian satu per satu…');
        $rinci = [];
        $gagal = 0;
        $i = 0;
        $mulai = microtime(true);
        foreach ($ids as $idSdm => $b) {
            if ($i > 0 && $i % 10 === 0) {
                $this->denyut($id);
            }
            if ($i > 0 && $i % 25 === 0) {
                $this->log(SinkronLog::kemajuan('/personalia/public/pegawai/{id}', 'rincian', $i, count($ids), $mulai));
            }
            $i++;
            $r = ($this->get)('/personalia/public/pegawai/' . rawurlencode($idSdm), []);
            $this->periksa(['status' => $r['status'], 'path' => '/personalia/public/pegawai/{id}']);
            $d = is_array($r['json']['data'] ?? null) ? $r['json']['data'] : null;
            if ($r['status'] < 200 || $r['status'] >= 300 || $d === null) {
                $gagal++;
                $rinci[$idSdm] = ['id_sdm' => $idSdm, 'nama' => $b['nama'] ?? '', 'nip' => $b['nip'] ?? null, 'tanpa_rincian' => true];
                continue;
            }
            // Bila memakai fallback tanpa filter, saring pegawai yang jelas bukan dosen/pendidik.
            if ($filterTerpakai === 'tanpa filter') {
                $kat = mb_strtolower(trim((string) ($d['kategori_pegawai'] ?? '')));
                if ($kat !== '' && ! str_contains($kat, 'dosen') && ! str_contains($kat, 'pendidik')) {
                    continue;
                }
            }
            $rinci[$idSdm] = $d + ['id_sdm' => $idSdm];
        }
        $this->denyut($id);
        $hasil = $this->simpanDosen($rinci);
        $ket = count($rinci) . ' dosen' . ($gagal ? "; rincian $gagal dosen gagal diambil (hanya identitas yang diperbarui)" : '')
            . ($hasil['tanpaJabfung'] ? '; jabatan fungsional belum cocok dengan master: ' . implode(', ', array_slice($hasil['tanpaJabfung'], 0, 5)) : '')
            . ($hasil['tanpaJurusan'] ? '; ' . count($hasil['tanpaJurusan']) . ' dosen belum ketemu jurusannya (homebase: ' . implode(', ', array_slice(array_unique($hasil['tanpaJurusan']), 0, 5)) . ')' : '')
            . ($hasil['riwayatBaru'] ? '; ' . $hasil['riwayatBaru'] . ' perubahan jabatan/golongan tercatat' : '');
        $this->sudah[13] = true;
        $this->catat($id, 13, 'berhasil', microtime(true) - $t, count($rinci), $ket);
        return ['ok' => true, 'dosen' => count($rinci), 'pesan' => null];
    }

    /** @return array{tanpaJabfung:string[],tanpaJurusan:string[],riwayatBaru:int} */
    private function simpanDosen(array $rinci): array
    {
        $jabfung = [];
        foreach ($this->q('SELECT id_jabfung, nama_jabfung FROM jabatan_fungsional')->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $jabfung[(string) HitungHonor::jabfungDasar($r['nama_jabfung'])] = $r['id_jabfung'];
        }
        $prodi = $this->q('SELECT id_prodi_academia, nama, id_jurusan FROM prodi_academia')->fetchAll(\PDO::FETCH_ASSOC);
        $prodiById = array_column($prodi, null, 'id_prodi_academia');
        $jurAcademia = [];
        $jurNama = [];
        foreach ($this->q('SELECT id_jurusan, nama_jurusan, id_academia FROM jurusan')->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            if ($r['id_academia']) {
                $jurAcademia[$r['id_academia']] = $r['id_jurusan'];
            }
            $jurNama[self::norm($r['nama_jurusan'])] = $r['id_jurusan'];
        }
        $tanpaJabfung = [];
        $tanpaJurusan = [];
        $riwayatBaru = 0;
        $hari = date('Y-m-d');
        $this->db->beginTransaction();
        try {
            foreach ($rinci as $idSdm => $d) {
                $nama = trim((string) ($d['nama'] ?? ''));
                $this->q('INSERT INTO dosen (id_dosen, nama_sdm, nip, jenis_sdm, status_aktif, status_pegawai, kategori_pegawai, pangkat_golongan, homebase_id, homebase_nama, jabatan_struktural, level_struktural, personalia_diambil)
                          VALUES (CAST(:id AS uuid), :nama, :nip, \'Dosen\', \'Aktif\', :pegawai, :kat, :pg, CAST(:hid AS uuid), :hn, :js, :ls, now())
                          ON CONFLICT (id_dosen) DO UPDATE SET nip = coalesce(nullif(EXCLUDED.nip, \'\'), dosen.nip),
                            status_pegawai = coalesce(EXCLUDED.status_pegawai, dosen.status_pegawai), kategori_pegawai = coalesce(EXCLUDED.kategori_pegawai, dosen.kategori_pegawai),
                            pangkat_golongan = CASE WHEN :ada THEN EXCLUDED.pangkat_golongan ELSE dosen.pangkat_golongan END,
                            homebase_id = CASE WHEN :ada2 THEN EXCLUDED.homebase_id ELSE dosen.homebase_id END,
                            homebase_nama = CASE WHEN :ada3 THEN EXCLUDED.homebase_nama ELSE dosen.homebase_nama END,
                            jabatan_struktural = CASE WHEN :ada4 THEN EXCLUDED.jabatan_struktural ELSE dosen.jabatan_struktural END,
                            level_struktural = CASE WHEN :ada5 THEN EXCLUDED.level_struktural ELSE dosen.level_struktural END,
                            personalia_diambil = now()',
                    ['id' => $idSdm, 'nama' => $nama !== '' ? $nama : $idSdm, 'nip' => $this->teks($d['nip'] ?? null), 'pegawai' => $this->teks($d['jenis_pegawai'] ?? null),
                        'kat' => $this->teks($d['kategori_pegawai'] ?? null), 'pg' => $this->teks($d['pangkat_golongan']['nama'] ?? null),
                        'hid' => $this->uuid($d['homebase']['id'] ?? null), 'hn' => $this->teks($d['homebase']['nama'] ?? null),
                        'js' => $this->teks($d['jabatan_struktural']['nama'] ?? null), 'ls' => $this->teks($d['jabatan_struktural']['level_struktural'] ?? null),
                        'ada' => empty($d['tanpa_rincian']) ? 'true' : 'false', 'ada2' => empty($d['tanpa_rincian']) ? 'true' : 'false', 'ada3' => empty($d['tanpa_rincian']) ? 'true' : 'false',
                        'ada4' => empty($d['tanpa_rincian']) ? 'true' : 'false', 'ada5' => empty($d['tanpa_rincian']) ? 'true' : 'false']);
                if (! empty($d['tanpa_rincian'])) {
                    continue;   // rincian gagal diambil: jabatan, golongan, dan jurusan dibiarkan seperti sebelumnya
                }

                // jabatan fungsional: dicocokkan lewat nama dasar ke master (id SISTER); yang ditandai manual oleh Keuangan tidak ditimpa
                $nj = $this->teks($d['jabatan_fungsional']['nama'] ?? null);
                if ($nj !== null) {
                    $idJab = $jabfung[(string) HitungHonor::jabfungDasar($nj)] ?? null;
                    if ($idJab !== null) {
                        $this->q('UPDATE dosen SET id_jabfung = :j WHERE id_dosen = CAST(:id AS uuid) AND NOT jabfung_manual', ['j' => $idJab, 'id' => $idSdm]);
                    } else {
                        $tanpaJabfung[$nj] = $nj;
                    }
                    $riwayatBaru += $this->riwayat($idSdm, 'jabfung', $nj, $this->teks($d['jabatan_fungsional']['id'] ?? null), $hari);
                }
                // golongan: hanya III atau IV (dasar pajak); lainnya tidak ditebak
                $png = $this->teks($d['pangkat_golongan']['nama'] ?? null);
                if ($png !== null) {
                    // dosen.golongan khusus koreksi manual Keuangan: tidak ditulis di sini. Golongan Personalia dibaca dari riwayat_kepegawaian (v_dosen_golongan).
                    $riwayatBaru += $this->riwayat($idSdm, 'golongan', $png, $this->teks($d['pangkat_golongan']['id'] ?? null), $hari);
                }
                $str = $this->teks($d['jabatan_struktural']['nama'] ?? null);
                if ($str !== null) {
                    $riwayatBaru += $this->riwayat($idSdm, 'struktural', trim($str . ' ' . ($d['jabatan_struktural']['level_struktural'] ?? '')), $this->teks($d['jabatan_struktural']['id'] ?? null), $hari);
                } else {
                    // tidak lagi menjabat: riwayat struktural yang masih terbuka ditutup supaya SKS wajib kembali ke DS pada minggu berikutnya
                    $this->q("UPDATE riwayat_kepegawaian SET berlaku_sampai = greatest(coalesce(berlaku_mulai, DATE '1900-01-01'), CAST(:h AS date) - 1)
                              WHERE id_dosen = CAST(:d AS uuid) AND jenis = 'struktural' AND berlaku_sampai IS NULL", ['h' => $hari, 'd' => $idSdm]);
                    $riwayatBaru++;
                }

                // jurusan tidak diisi dari Personalia: homebase adalah prodi, dan jurusan dosen dipakai dari pengaturan awal (SISTER, dosen.id_jurusan manual tidak ditimpa)
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['tanpaJabfung' => array_values($tanpaJabfung), 'tanpaJurusan' => $tanpaJurusan, 'riwayatBaru' => $riwayatBaru];
    }

    private function teks($v): ?string
    {
        return ($v === null || trim((string) $v) === '') ? null : trim((string) $v);
    }

    private function uuid($v): ?string
    {
        return (is_string($v) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v) && $v !== '00000000-0000-0000-0000-000000000000') ? $v : null;
    }

    /** id jurusan lokal, atau null bila tidak ada padanan yang pasti (tidak ditebak). */
    private function cariJurusan(array $d, array $prodi, array $prodiById, array $jurAcademia, array $jurNama): ?string
    {
        $hid = $this->uuid($d['homebase']['id'] ?? null);
        if ($hid !== null && isset($prodiById[$hid]) && $prodiById[$hid]['id_jurusan']) {
            return $prodiById[$hid]['id_jurusan'];
        }
        $hn = self::tanpaJenjang($d['homebase']['nama'] ?? null);
        if ($hn !== '') {
            foreach ($prodi as $p) {
                if ($p['id_jurusan'] && self::tanpaJenjang($p['nama']) === $hn) {
                    return $p['id_jurusan'];
                }
            }
            // sebagian nama: dipakai hanya bila semua kandidat berada di jurusan yang sama
            $kand = [];
            foreach ($prodi as $p) {
                $pn = self::tanpaJenjang($p['nama']);
                if ($p['id_jurusan'] && $pn !== '' && (str_contains($hn, $pn) || str_contains($pn, $hn))) {
                    $kand[$p['id_jurusan']] = true;
                }
            }
            if (count($kand) === 1) {
                return (string) array_key_first($kand);
            }
        }
        $jid = $this->uuid($d['jabatan_struktural']['jurusan']['id'] ?? null);
        if ($jid !== null && isset($jurAcademia[$jid])) {
            return $jurAcademia[$jid];
        }
        $jn = self::norm($d['jabatan_struktural']['jurusan']['nama'] ?? null);
        return $jn !== '' ? ($jurNama[$jn] ?? null) : null;
    }

    /** Mencatat perubahan nilai. Mengembalikan 1 bila ada perubahan (bukan pencatatan awal). */
    private function riwayat(string $idDosen, string $jenis, string $nilai, ?string $nilaiId, string $hari): int
    {
        $buka = $this->q('SELECT id, nilai FROM riwayat_kepegawaian WHERE id_dosen = CAST(:d AS uuid) AND jenis = :j AND berlaku_sampai IS NULL', ['d' => $idDosen, 'j' => $jenis])->fetch(\PDO::FETCH_ASSOC);
        if ($buka === false) {
            $this->q('INSERT INTO riwayat_kepegawaian (id_dosen, jenis, nilai, nilai_id, berlaku_mulai) VALUES (CAST(:d AS uuid), :j, :n, :ni, NULL)', ['d' => $idDosen, 'j' => $jenis, 'n' => $nilai, 'ni' => $nilaiId]);
            return 0;
        }
        if ($buka['nilai'] === $nilai) {
            return 0;
        }
        // berubah: yang lama berakhir sehari sebelum terdeteksi; TMT sebenarnya tidak diketahui
        $this->q("UPDATE riwayat_kepegawaian SET berlaku_sampai = greatest(coalesce(berlaku_mulai, DATE '1900-01-01'), CAST(:h AS date) - 1) WHERE id = :id", ['h' => $hari, 'id' => $buka['id']]);
        $this->q("INSERT INTO riwayat_kepegawaian (id_dosen, jenis, nilai, nilai_id, berlaku_mulai, sumber) VALUES (CAST(:d AS uuid), :j, :n, :ni, CAST(:h AS date), 'terdeteksi')",
            ['d' => $idDosen, 'j' => $jenis, 'n' => $nilai, 'ni' => $nilaiId, 'h' => $hari]);
        return 1;
    }
}
