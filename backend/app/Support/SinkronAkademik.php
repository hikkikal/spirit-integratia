<?php

namespace App\Support;

/**
 * Menarik data akademik (Academia + AcademiaV2) untuk SEMUA dosen yang punya pengajaran pada satu periode,
 * lalu menyimpan hasil per dosen ke tabel academia_hasil (dilihat halaman Rincian Dosen tanpa memanggil API lagi).
 * Dijalankan sesudah sinkronisasi SISTER berhasil. Tidak pernah melempar, dan tidak pernah mengubah hasil sinkronisasi SISTER.
 * Penyimpanan atomik: bila gagal di tengah jalan, hasil lama tetap utuh.
 *
 * Alur: id dosen SISTER (= id_sdm Academia) -> kelas dosen (distribusi-sks-dosen) -> id kelas (kelas-kuliah, per prodi) -> jadwal per kelas
 *       (rencana-jadwal, sekali per kelas) -> kalender akademik (AcademiaV2) -> rincian per minggu (Academia::susunMinggu).
 */
final class SinkronAkademik
{
    /** no => [nama, path]; melanjutkan penomoran endpoint SISTER (1-12); 13, 19, 20 dipakai SinkronPersonalia. */
    public const ENDPOINT = [
        14 => ['Distribusi SKS Dosen (Academia)', '/academia/public/distribusi-sks-dosen'],
        15 => ['Kelas Kuliah (Academia)', '/academia/public/kelas-kuliah'],
        16 => ['Rencana Jadwal (Academia)', '/academia/public/rencana-jadwal'],
        17 => ['Kalender Akademik (AcademiaV2)', '/academiav2/public/kalender-akademik'],
        22 => ['Rekap Penghasilan Dosen (Academia)', '/academia/public/rekap-penghasilan-dosen-bydosen'],
    ];

    private array $catatEp = [];
    private array $stmt = [];

    /** @param callable(string,array):array{status:int,json:mixed} $get */
    public function __construct(private \PDO $db, private $get, private array $opsi = [])
    {
        $this->db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    }

    private ?string $idDenyut = null;
    private float $denyutTerakhir = 0;

    /** Stempel denyut (maks. tiap 10 detik) supaya langkah panjang (ribuan kelas) tidak dianggap macet oleh pemantau status. */
    private function denyut(): void
    {
        $n = microtime(true);
        if ($this->idDenyut === null || $n - $this->denyutTerakhir < 10) {
            return;
        }
        $this->denyutTerakhir = $n;
        try {
            $ada = $this->q(Kueri::SINKRON_DENYUT, ['id' => $this->idDenyut])->rowCount();
        } catch (\Throwable $e) {
            return;   // denyut gagal tidak boleh menghentikan sinkronisasi
        }
        if ($ada === 0) {
            // Barisnya sudah ditutup (mis. dihentikan manual): proses ini berhenti sendiri, tidak berjalan liar di belakang.
            throw new AkademikGalat('Sinkronisasi dihentikan karena barisnya sudah ditutup.');
        }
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

    /** Menandai endpoint dari $dari sampai akhir sebagai dilewati. */
    private function lewati(?string $id, int $dari, string $alasan): void
    {
        foreach (array_keys(self::ENDPOINT) as $no) {
            if ($no >= $dari && ! isset($this->catatEp[$no])) {
                $this->catat($id, $no, 'dilewati', null, 0, $alasan);
            }
        }
    }

    /** @return array{ok:bool,dosen:int,tersimpan:int,pesan:?string} */
    public function jalankan(string $smt, ?string $idSinkron = null): array
    {
        $t0 = microtime(true);
        $this->idDenyut = $idSinkron;
        try {
            return $this->kerja($smt, $idSinkron, $t0);
        } catch (AkademikGalat $e) {
            $this->log('Academia: GAGAL: ' . $e->getMessage());
            $this->tandaiGagal($idSinkron, $e->getMessage());
            return ['ok' => false, 'dosen' => 0, 'tersimpan' => 0, 'pesan' => $e->getMessage()];
        } catch (\Throwable $e) {
            $p = 'Gagal memproses data akademik: ' . mb_substr($e->getMessage(), 0, 250);
            $this->log('Academia: GAGAL: ' . $p);
            $this->tandaiGagal($idSinkron, $p);
            return ['ok' => false, 'dosen' => 0, 'tersimpan' => 0, 'pesan' => $p];
        }
    }

    private function tandaiGagal(?string $id, string $pesan): void
    {
        $ada = $this->catatEp;
        $sekarang = null;
        foreach (array_keys(self::ENDPOINT) as $no) {
            if (! isset($ada[$no])) {
                $sekarang ??= $no;
                $this->catat($id, $no, $no === $sekarang ? 'gagal' : 'dilewati', null, 0, $no === $sekarang ? $pesan : 'Dilewati karena tahap sebelumnya gagal');
            }
        }
    }

    private function selesaiEp(?string $id, int $no, float $mulai, int $rekord, ?string $ket = null): void
    {
        $this->catatEp[$no] = true;
        $this->catat($id, $no, 'berhasil', microtime(true) - $mulai, $rekord, $ket);
    }

    /** Galat 401/403 = kredensial; lainnya = item dilewati. */
    private function periksa(?array $galat): void
    {
        if ($galat === null) {
            return;
        }
        if (in_array($galat['status'], [401, 403], true)) {
            throw new AkademikGalat('Layanan akademik menolak token SSO (HTTP ' . $galat['status'] . ' pada ' . $galat['path'] . '). Token sudah habis, atau akun ini belum diizinkan membaca API tersebut. Keluar lalu masuk lagi lewat SSO, kemudian ulangi sinkronisasi.');
        }
    }

    private function kerja(string $smt, ?string $id, float $t0): array
    {
        $p = $this->q('SELECT label FROM periode WHERE id_smt = :s', ['s' => $smt])->fetch(\PDO::FETCH_ASSOC);
        $label = $p['label'] ?? $smt;
        $dosen = $this->q("SELECT id_dosen, nip FROM dosen WHERE jenis_sdm = 'Dosen' AND status_aktif = 'Aktif' ORDER BY id_dosen")->fetchAll(\PDO::FETCH_ASSOC);
        $maks = (int) ($this->opsi['maks_dosen'] ?? 0);
        if ($maks > 0 && count($dosen) > $maks) {
            $dosen = array_slice($dosen, 0, $maks);
            $this->log("Academia: uji coba, dibatasi $maks dosen pertama.");
        }
        $this->log('Academia: ' . count($dosen) . " dosen aktif akan diproses untuk periode $label.");
        if ($dosen === []) {
            $this->lewati($id, 14, 'Tidak ada dosen dengan pengajaran pada periode ini');
            return ['ok' => true, 'dosen' => 0, 'tersimpan' => 0, 'pesan' => null];
        }
        $get = $this->get;
        $contoh = [];

        // Catatan: id_sdm Academia/Personalia sama dengan id dosen (tabel dosen kini diisi dari Personalia), jadi id dosen dipakai langsung.

        // 14) distribusi SKS per dosen
        $this->log(SinkronLog::mulai(14));
        $m = microtime(true);
        $nDosen = 0;
        $totalDosen = count($dosen);
        $perDosen = [];
        $tanpaSdm = [];
        $dilewati = 0;
        foreach ($dosen as $d) {
            $this->denyut();
            if ($nDosen > 0 && $nDosen % 25 === 0) {
                $this->log(SinkronLog::kemajuan('/academia/public/distribusi-sks-dosen', 'dosen', $nDosen, $totalDosen, $m));
            }
            $nDosen++;
            $idSdm = (string) $d['id_dosen'];
            $r = Academia::ambilSemua($get, '/academia/public/distribusi-sks-dosen', ['dosen' => $idSdm, 'id_tahun_akademik' => $smt], 100, 20);
            $this->periksa($r['galat']);
            if ($r['galat'] !== null) {
                $dilewati++;
                $tanpaSdm[$d['id_dosen']] = 'Distribusi SKS gagal diambil (HTTP ' . $r['galat']['status'] . ').';
                continue;
            }
            $contoh['distribusi'] ??= $r['contoh'];
            $perDosen[$d['id_dosen']] = ['sdm' => $idSdm, 'kelas' => Academia::kelasDosen($r['baris'])];
        }
        $totalKelas = array_sum(array_map(fn ($x) => count($x['kelas']), $perDosen));
        $this->selesaiEp($id, 14, $m, $totalKelas, implode('; ', array_filter([count($tanpaSdm) ? count($tanpaSdm) . ' dosen tidak dapat diproses (tanpa NIP atau tidak ada di data pegawai)' : null])) ?: null);

        // 15) id kelas dari kelas-kuliah per program studi
        $this->log(SinkronLog::mulai(15));
        $m = microtime(true);
        $prodi = [];
        foreach ($perDosen as $x) {
            foreach ($x['kelas'] as $k) {
                if ($k['id_prodi'] !== '') {
                    $prodi[$k['id_prodi']] = true;
                }
            }
        }
        $kk = [];
        foreach (array_keys($prodi) as $pr) {
            $r = Academia::ambilSemua($get, '/academia/public/kelas-kuliah', ['id_tahun_akademik' => $smt, 'id_program_studi' => $pr], 100, 60);
            $this->periksa($r['galat']);
            array_push($kk, ...$r['baris']);
            $contoh['kelas_kuliah'] ??= array_slice($r['baris'], 0, 2);
        }
        foreach ($perDosen as $dId => $x) {
            $perDosen[$dId]['kelas'] = Academia::lengkapiIdKelas($x['kelas'], $kk);
        }
        $this->selesaiEp($id, 15, $m, count($kk), count($prodi) . ' program studi');

        // 16) jadwal per kelas (sekali per kelas)
        $this->log(SinkronLog::mulai(16));
        $m = microtime(true);
        $jadwal = [];
        $gagalJadwal = 0;
        $unik = [];
        foreach ($perDosen as $x) {
            foreach ($x['kelas'] as $k) {
                if ($k['id_kelas'] !== '') {
                    $unik[$k['id_kelas']] = true;
                }
            }
        }
        $totalJadwal = count($unik);
        $this->log("  /academia/public/rencana-jadwal: $totalJadwal kelas unik akan diambil jadwalnya");
        $mulaiJ = microtime(true);
        $nJ = 0;
        foreach ($perDosen as $x) {
            foreach ($x['kelas'] as $k) {
                $this->denyut();
                if ($k['id_kelas'] === '' || isset($jadwal[$k['id_kelas']])) {
                    continue;
                }
                if ($nJ > 0 && $nJ % 25 === 0) {
                    $this->log(SinkronLog::kemajuan('/academia/public/rencana-jadwal', 'kelas', $nJ, $totalJadwal, $mulaiJ));
                }
                $nJ++;
                $r = Academia::ambilSemua($get, '/academia/public/rencana-jadwal', ['id_kelas_kuliah' => $k['id_kelas']], 100, 20);
                $this->periksa($r['galat']);
                if ($r['galat'] !== null) {
                    $gagalJadwal++;
                    continue;
                }
                $jadwal[$k['id_kelas']] = $r['baris'];
                $contoh['jadwal'] ??= $r['contoh'];
            }
        }
        $this->selesaiEp($id, 16, $m, array_sum(array_map('count', $jadwal)), $gagalJadwal > 0 ? "$gagalJadwal kelas dilewati karena jadwalnya tidak dapat diambil" : count($jadwal) . ' kelas');

        // 17) kalender akademik (AcademiaV2 — kebal 403: bila ditolak scope, dilewati dan minggu dihitung dari tanggal pertemuan)
        $this->log(SinkronLog::mulai(17));
        $m = microtime(true);
        $kalender = [];
        $catatanKal = null;
        $ta = Academia::ambilSemua($get, '/academiav2/public/tahun-ajaran', ['tahun' => (int) substr($smt, 0, 4)], 50, 3);
        if ($ta['galat'] !== null && $ta['galat']['status'] === 401) {
            $this->periksa($ta['galat']);
        }
        if ($ta['galat'] !== null) {
            $catatanKal = 'Kalender AcademiaV2 tidak tersedia (HTTP ' . $ta['galat']['status'] . '); nomor minggu dihitung otomatis dari tanggal pertemuan';
            $this->catatEp[17] = true;
            $this->catat($id, 17, 'dilewati', microtime(true) - $m, 0, $catatanKal);
        } else {
            $idTa = Academia::cariTahunAjaran($ta['baris'], $smt);
            $contoh['tahun_ajaran'] = ['jumlah' => count($ta['baris']), 'contoh' => array_slice($ta['baris'], 0, 3)];
            if ($idTa) {
                $kl = Academia::ambilSemua($get, '/academiav2/public/kalender-akademik', ['id_tahun_ajaran' => $idTa], 50, 10);
                if ($kl['galat'] !== null && $kl['galat']['status'] === 401) {
                    $this->periksa($kl['galat']);
                }
                if ($kl['galat'] !== null) {
                    $catatanKal = 'Kalender AcademiaV2 ditolak (HTTP ' . $kl['galat']['status'] . '); nomor minggu dihitung dari tanggal pertemuan';
                } else {
                    $kalender = Academia::kalender($kl['baris']);
                    $contoh['kalender'] = $kl['contoh'];
                }
            } else {
                $catatanKal = 'Tahun ajaran ' . $smt . ' tidak ditemukan di data kalender akademik; nomor minggu dihitung dari tanggal pertemuan';
            }
            $this->selesaiEp($id, 17, $m, count($kalender), $catatanKal);
        }

        // 22) rekap penghasilan dosen (data pembayaran Academia).
        // Endpoint ini bernama "bydosen": tanpa parameter dosen server menghitung semua dosen sekaligus dan sering 504 (gateway timeout).
        // Jadi: coba massal dengan halaman kecil dulu; kalau gagal, ambil per dosen (parameter dosen=id_sdm) untuk dosen yang punya kelas.
        $this->log(SinkronLog::mulai(22));
        $m22 = microtime(true);
        $rekapBayar = [];
        $galat22 = null;
        // Baris rekap Academia hanya memuat NIP dan Nama (tanpa id_sdm), jadi dicocokkan lewat NIP; id_sdm dipakai bila ada.
        $nipKe = [];
        foreach ($dosen as $d22) {
            $nip22 = preg_replace('/\D+/', '', (string) ($d22['nip'] ?? ''));
            if ($nip22 !== '') {
                $nipKe[$nip22] = $d22['id_dosen'];
            }
        }
        $simpan22 = function (array $rows) use (&$rekapBayar, $nipKe): void {
            foreach ($rows as $row22) {
                $idDos22 = (string) ($nipKe[preg_replace('/\D+/', '', (string) ($row22['NIP'] ?? $row22['nip'] ?? ''))] ?? $row22['id_sdm'] ?? $row22['id_dosen'] ?? $row22['dosen'] ?? '');
                if ($idDos22 !== '') {
                    $rekapBayar[$idDos22][] = $row22;
                }
            }
        };
        $ukuran22 = 25;
        for ($h22 = 1; $h22 <= 80; $h22++) {
            $this->denyut();
            $r22 = $get('/academia/public/rekap-penghasilan-dosen-bydosen', ['id_tahun_akademik' => $smt, 'page' => $h22, 'size' => $ukuran22]);
            if ($r22['status'] === 401) {
                $this->periksa(['status' => 401, 'path' => '/academia/public/rekap-penghasilan-dosen-bydosen']);
            }
            if ($r22['status'] < 200 || $r22['status'] >= 300) {
                $galat22 = $r22['status'];
                break;
            }
            $rows22 = Academia::daftar($r22['json']);
            if ($rows22 === []) {
                break;
            }
            $simpan22($rows22);
            $tot22 = Academia::totalHalaman($r22['json']);
            if (count($rows22) < $ukuran22 || ($tot22 !== null && $h22 >= $tot22)) {
                break;
            }
        }
        if ($galat22 !== null) {
            $this->log("Endpoint rekap penghasilan: pengambilan massal gagal (HTTP $galat22), beralih ke per dosen");
            $daftar22 = array_keys($perDosen);
            $total22 = count($daftar22);
            $n22 = 0;
            $gagal22 = 0;
            foreach ($daftar22 as $dId22) {
                $this->denyut();
                if ($n22 > 0 && $n22 % 25 === 0) {
                    $this->log(SinkronLog::kemajuan('/academia/public/rekap-penghasilan-dosen-bydosen', 'dosen', $n22, $total22, $m22));
                }
                $n22++;
                if (isset($rekapBayar[$dId22])) {
                    continue;
                }
                $rr = $get('/academia/public/rekap-penghasilan-dosen-bydosen', ['dosen' => $perDosen[$dId22]['sdm'], 'id_tahun_akademik' => $smt, 'page' => 1, 'size' => 100]);
                if ($rr['status'] === 401) {
                    $this->periksa(['status' => 401, 'path' => '/academia/public/rekap-penghasilan-dosen-bydosen']);
                }
                if ($rr['status'] < 200 || $rr['status'] >= 300) {
                    $gagal22++;
                    continue;
                }
                $rows = Academia::daftar($rr['json']);
                foreach ($rows as $row) {
                    $rekapBayar[$dId22][] = $row;
                }
            }
            $galat22 = ($rekapBayar === [] && $gagal22 > 0) ? $galat22 : null;
            if ($gagal22 > 0 && $rekapBayar !== []) {
                $this->log("Rekap penghasilan: $gagal22 dosen gagal diambil, sisanya berhasil");
            }
        }
        if ($galat22 !== null && $rekapBayar === []) {
            $this->catatEp[22] = true;
            $this->catat($id, 22, 'dilewati', microtime(true) - $m22, 0, "Rekap penghasilan Academia dilewati (HTTP $galat22)");
        } else {
            $this->selesaiEp($id, 22, $m22, count($rekapBayar), count($rekapBayar) . ' dosen dengan data rekap penghasilan');
        }

        // Simpan semua sekaligus (atomik)
        $diambil = date('c');
        $simpan = 0;
        $this->db->beginTransaction();
        try {
            $first = true;
            foreach ($dosen as $d) {
                $dId = $d['id_dosen'];
                if (isset($perDosen[$dId])) {
                    $x = $perDosen[$dId];
                    $susun = Academia::susunMinggu($x['kelas'], $jadwal, $x['sdm'], $kalender, (string) ($d['nip'] ?? ''));
                    $cat = $susun['catatan'];
                    if ($x['kelas'] === []) {
                        $cat[] = 'Data akademik tidak memuat distribusi SKS untuk dosen ini pada periode ' . $label . '.';
                    } elseif (array_filter($x['kelas'], fn ($k) => $k['id_kelas'] === '')) {
                        $cat[] = 'Sebagian kelas tidak ditemukan padanannya di data kelas akademik (prodi, mata kuliah, nama kelas), sehingga jadwal pertemuannya tidak dapat diambil.';
                    }
                    if ($catatanKal) {
                        $cat[] = $catatanKal . '.';
                    }
                    $hasil = ['diambil' => $diambil, 'periode' => $label, 'minggu' => $susun['minggu'], 'kelas' => $susun['kelas'], 'catatan' => $cat, 'contoh' => $first ? $contoh : null];
                } else {
                    $hasil = ['diambil' => $diambil, 'periode' => $label, 'minggu' => [], 'kelas' => [], 'catatan' => [$tanpaSdm[$dId] ?? 'Data akademik tidak tersedia untuk dosen ini.'], 'contoh' => $first ? $contoh : null];
                }
                $first = false;
                $this->q('INSERT INTO academia_hasil (id_dosen, id_smt, data, diambil) VALUES (CAST(:d AS uuid), :s, CAST(:j AS jsonb), now())
                          ON CONFLICT (id_dosen, id_smt) DO UPDATE SET data = EXCLUDED.data, diambil = now()', ['d' => $dId, 's' => $smt, 'j' => json_encode($hasil)]);
                $simpan++;
            }
            if ($rekapBayar !== []) {
                $dosenValid = array_flip(array_column($dosen, 'id_dosen'));
                foreach ($rekapBayar as $dId22 => $list22) {
                    if (! isset($dosenValid[$dId22])) {
                        continue;
                    }
                    try {
                        $this->q('INSERT INTO rekap_penghasilan_academia (id_dosen, id_smt, data, diambil) VALUES (CAST(:d AS uuid), :s, CAST(:j AS jsonb), now())
                                  ON CONFLICT (id_dosen, id_smt) DO UPDATE SET data = EXCLUDED.data, diambil = now()',
                            ['d' => $dId22, 's' => $smt, 'j' => json_encode($list22, JSON_UNESCAPED_UNICODE)]);
                    } catch (\Throwable $e) {
                        // abaikan bila migrasi_13 belum dijalankan
                    }
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        $this->log(sprintf('Academia selesai: data %d dosen tersimpan dalam %s.', $simpan, SinkronLog::waktu(microtime(true) - $t0)));
        return ['ok' => true, 'dosen' => count($dosen), 'tersimpan' => $simpan, 'pesan' => null];
    }
}
