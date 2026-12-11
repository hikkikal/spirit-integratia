<?php

namespace App\Support;

/**
 * Honor mingguan DARI rekap penghasilan Academia (endpoint /academia/public/rekap-penghasilan-dosen-bydosen), tanpa menghitung sendiri.
 * Integrasia hanya menyalin angka Academia ke tabel honor_minggu / honor_minggu_kelas / perhitungan supaya seluruh halaman yang ada
 * (Data Honor, rincian minggu, dashboard, laporan) membaca angka Academia, lalu membandingkannya dengan SISTER.
 *
 * Bentuk satu baris rekap (satu dosen, satu minggu kalender):
 *   NIP, Nama, tgl_mulai, tgl_selesai, nm_kat_kalender ("Minggu 6 Perkuliahan"), wajib_mengajar, sks_keseluruhan,
 *   bruto_sorted_list [{sks, tier "100%"|"50%", jenis "K-1"|"R"..., tarif, subtotal}], tarifall_sorted_list [{sks, jenis, tarif}],
 *   bruto_total, pajak_bruto_total, netto_total.
 * Rekap tidak memuat rincian per kelas, jadi baris rincian minggu berupa kelompok tarif (jenis + tarif). Pembagian SKS wajib / 0% per kelompok
 * diturunkan dari aturan Academia sendiri (wajib mengisi tarif terendah lebih dulu), bukan dari data mentah.
 */
final class RekapAcademia
{
    public const DOSEN = "SELECT r.id_dosen, r.data, ah.data AS data_kelas, d.nama_sdm, p.status_verifikasi, jf.nama_jabfung AS jabfung, g.golongan AS golongan
        FROM rekap_penghasilan_academia r JOIN dosen d ON d.id_dosen = r.id_dosen
        LEFT JOIN academia_hasil ah ON ah.id_dosen = r.id_dosen AND ah.id_smt = r.id_smt
        LEFT JOIN perhitungan p ON p.id_dosen = r.id_dosen AND p.id_smt = r.id_smt
        LEFT JOIN jabatan_fungsional jf ON jf.id_jabfung = d.id_jabfung LEFT JOIN v_dosen_golongan g ON g.id_dosen = d.id_dosen
        WHERE r.id_smt = :smt ORDER BY d.nama_sdm, d.id_dosen";

    private static function s($v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    /** Baris rekap -> daftar minggu terurut (satu per nomor minggu) + catatan. */
    public static function susunMinggu(array $baris): array
    {
        if (isset($baris['data']) && is_array($baris['data'])) {
            $baris = $baris['data'];
        }
        $minggu = [];
        $cat = [];
        foreach ($baris as $b) {
            if (! is_array($b) || ! preg_match('/Minggu\s+(\d+)/i', (string) ($b['nm_kat_kalender'] ?? ''), $m)) {
                $cat[] = 'baris rekap tanpa nomor minggu dilewati';
                continue;
            }
            $no = (int) $m[1];
            if (isset($minggu[$no])) {
                $sama = ($minggu[$no]['bruto_total'] ?? null) == ($b['bruto_total'] ?? null) && ($minggu[$no]['tgl_mulai'] ?? null) === ($b['tgl_mulai'] ?? null);
                $cat[] = $sama ? "minggu $no tercatat ganda di kalender Academia (isi sama), dihitung sekali"
                    : "minggu $no tercatat ganda di kalender Academia dengan isi berbeda, dipakai yang pertama";
                continue;
            }
            $minggu[$no] = $b;
        }
        ksort($minggu);
        return [$minggu, array_values(array_unique($cat))];
    }


    /**
     * Nomor "Minggu N" pada rekap Academia tidak selalu sama dengan nomor minggu kalender kita (mis. rekap melewati minggu libur).
     * Karena itu tiap minggu rekap dipasangkan ke minggu kalender lewat TANGGAL (rentang yang paling banyak beririsan); bila tidak ada
     * kalender atau tidak ada yang beririsan, dipakai nomor rekap apa adanya.
     * @param array<int,array> $minggu    hasil susunMinggu (kunci = nomor rekap)
     * @param list<array>      $kalender  [no, dari, sampai] (Y-m-d)
     * @return array{0: array<int,array>, 1: list<string>} [minggu berkunci nomor kalender, catatan]
     */
    public static function petakanMinggu(array $minggu, array $kalender): array
    {
        $hari = fn (?string $t) => $t ? strtotime($t . ' 12:00:00 UTC') : null;
        $hasil = [];
        $cat = [];
        $geser = 0;
        foreach ($minggu as $noRekap => $b) {
            $m1 = $hari($b['tgl_mulai'] ?? null);
            $m2 = $hari($b['tgl_selesai'] ?? null) ?? $m1;
            $no = $noRekap;
            if ($m1 !== null && $kalender !== []) {
                $terbaik = null;
                $maks = 0;
                foreach ($kalender as $w) {
                    $a = $hari($w['dari'] ?? null);
                    $z = $hari($w['sampai'] ?? null) ?? ($a === null ? null : $a + 6 * 86400);
                    if ($a === null) {
                        continue;
                    }
                    $irisan = (int) round((min($m2, $z) - max($m1, $a)) / 86400) + 1;
                    if ($irisan > $maks) {
                        $maks = $irisan;
                        $terbaik = (int) $w['no'];
                    }
                }
                if ($terbaik !== null) {
                    $no = $terbaik;
                }
            }
            if ($no !== $noRekap) {
                $geser++;
            }
            if (isset($hasil[$no])) {
                $cat[] = "rekap minggu $noRekap jatuh pada minggu kalender $no yang sudah terisi, dilewati";
                continue;
            }
            $hasil[$no] = $b;
        }
        if ($geser > 0) {
            $cat[] = "nomor minggu rekap Academia berbeda dengan kalender pada $geser minggu, dipasangkan lewat tanggal";
        }
        ksort($hasil);
        return [$hasil, $cat];
    }

    /** Satu minggu rekap -> [ringkasan minggu, daftar kelompok tarif]. */
    public static function uraiMinggu(array $b): array
    {
        $sks = (float) ($b['sks_keseluruhan'] ?? 0);
        $wajib = (float) ($b['wajib_mengajar'] ?? 0);
        $lebih = max(0.0, $sks - $wajib);
        $bruto = (int) round((float) ($b['bruto_total'] ?? 0));
        $pajak = (int) round((float) ($b['pajak_bruto_total'] ?? 0));
        $netto = isset($b['netto_total']) ? (int) round((float) $b['netto_total']) : $bruto - $pajak;

        $kel = [];   // "jenis|tarif" => [jenis, tarif, sks, s100, s50, bruto]
        $kunci = fn ($x) => ($x['jenis'] ?? '-') . '|' . (int) ($x['tarif'] ?? 0);
        foreach ($b['tarifall_sorted_list'] ?? [] as $x) {
            $kel[$kunci($x)] = ['jenis' => (string) ($x['jenis'] ?? '-'), 'tarif' => (int) ($x['tarif'] ?? 0), 'sks' => (float) ($x['sks'] ?? 0), 's100' => 0.0, 's50' => 0.0, 'bruto' => 0];
        }
        $s100 = 0.0;
        $s50 = 0.0;
        foreach ($b['bruto_sorted_list'] ?? [] as $x) {
            $k = $kunci($x);
            $kel[$k] ??= ['jenis' => (string) ($x['jenis'] ?? '-'), 'tarif' => (int) ($x['tarif'] ?? 0), 'sks' => (float) ($x['sks'] ?? 0), 's100' => 0.0, 's50' => 0.0, 'bruto' => 0];
            $n = (float) ($x['sks'] ?? 0);
            if (str_starts_with(trim((string) ($x['tier'] ?? '')), '50')) {
                $kel[$k]['s50'] += $n;
                $s50 += $n;
            } else {
                $kel[$k]['s100'] += $n;
                $s100 += $n;
            }
            $kel[$k]['bruto'] += (int) round((float) ($x['subtotal'] ?? 0));
        }
        $s0 = max(0.0, $lebih - $s100 - $s50);

        // wajib mengisi tarif terendah lebih dulu; sisanya yang tidak dibayar (0%)
        uasort($kel, fn ($a, $c) => $a['tarif'] <=> $c['tarif']);
        $sisaWajib = $wajib;
        foreach ($kel as $k => $x) {
            $tidakDibayar = max(0.0, $x['sks'] - $x['s100'] - $x['s50']);
            $w = min($tidakDibayar, $sisaWajib);
            $sisaWajib -= $w;
            $kel[$k]['wajib'] = $w;
            $kel[$k]['s0'] = $tidakDibayar - $w;
        }
        uasort($kel, fn ($a, $c) => $c['tarif'] <=> $a['tarif']);   // tampil dari tarif tertinggi

        // pajak per kelompok proporsional, selisih pembulatan di baris terakhir
        $rows = array_values($kel);
        $sisaPajak = $pajak;
        foreach ($rows as $i => $x) {
            $p = $i === count($rows) - 1 ? $sisaPajak : (int) round($bruto > 0 ? $x['bruto'] * $pajak / $bruto : 0);
            $rows[$i]['pajak'] = $p;
            $sisaPajak -= $p;
        }
        $ring = ['sks' => $sks, 'wajib' => $wajib, 'lebih' => $lebih, 's100' => $s100, 's50' => $s50, 's0' => $s0, 'bruto' => $bruto, 'pajak' => $pajak, 'netto' => $netto];
        return [$ring, $rows];
    }


    /**
     * Mengurai satu kelompok rekap ke kelas-kelas dosen: tiap kelas ditaut ke kelompok tarif yang tarifnya sama, lalu jatah 100% / 50% / 0% / wajib
     * milik kelompok itu (angka Academia, tidak dihitung ulang) dibagikan ke kelas-kelasnya berurutan: 100%, 50%, 0%, lalu wajib.
     * @param list<array> $kelompok hasil uraiMinggu (jenis, tarif, sks, s100, s50, s0, wajib, bruto, pajak)
     * @param list<array> $kelas    [id, mk, kelas, jenis, ijk, sks, tarif(?int)] dengan sks = bagian dosen ini
     * @return list<array>|null baris kelas, atau null bila kelas tidak cocok dengan rekap (SKS atau tarif per kelompok tidak sama)
     */
    public static function petakanKelas(array $kelompok, array $kelas): ?array
    {
        if ($kelas === []) {
            return null;
        }
        // Rekap bisa memisahkan kelompok berbeda (mis. K-1 dan K-2) yang tarifnya sama; kelas hanya dikenali lewat tarif, jadi digabung per tarif.
        $gabung = [];
        foreach ($kelompok as $g) {
            $t = (int) $g['tarif'];
            if (! isset($gabung[$t])) {
                $gabung[$t] = $g;
                continue;
            }
            foreach (['sks', 's100', 's50', 's0', 'wajib', 'bruto', 'pajak'] as $c) {
                $gabung[$t][$c] += $g[$c];
            }
            $gabung[$t]['jenis'] .= '/' . $g['jenis'];
        }
        $kelompok = array_values($gabung);
        $per = [];
        foreach ($kelas as $k) {
            if (($k['tarif'] ?? null) === null) {
                return null;   // tarif kelas tidak diketahui: tidak bisa ditautkan ke kelompok
            }
            $per[(int) $k['tarif']][] = $k;
        }
        foreach ($kelompok as $g) {
            $jml = array_sum(array_map(fn ($k) => (float) $k['sks'], $per[(int) $g['tarif']] ?? []));
            if (abs($jml - (float) $g['sks']) > 0.01) {
                return null;
            }
        }
        // setiap tarif kelas harus ada di rekap (kelas bertarif lain tidak bisa ditautkan)
        $tarifRekap = array_map(fn ($g) => (int) $g['tarif'], $kelompok);
        foreach (array_keys($per) as $t) {
            if (! in_array($t, $tarifRekap, true)) {
                return null;
            }
        }
        $baris = [];
        foreach ($kelompok as $g) {
            $ks = $per[(int) $g['tarif']] ?? [];
            if ($ks === []) {
                continue;   // kelompok rekap tanpa SKS (0) tidak punya kelas
            }
            usort($ks, fn ($a, $b) => [(string) $a['mk'], (string) $a['kelas']] <=> [(string) $b['mk'], (string) $b['kelas']]);
            $sisa = ['s100' => $g['s100'], 's50' => $g['s50'], 's0' => $g['s0'], 'wajib' => $g['wajib']];
            $sub = [];
            foreach ($ks as $k) {
                $perlu = (float) $k['sks'];
                $x = ['k' => $k, 's100' => 0.0, 's50' => 0.0, 's0' => 0.0, 'wajib' => 0.0];
                foreach (['s100', 's50', 's0', 'wajib'] as $j) {
                    $ambil = min($perlu, $sisa[$j]);
                    $x[$j] = round($ambil, 2);
                    $sisa[$j] -= $ambil;
                    $perlu -= $ambil;
                }
                $x['bruto'] = (int) round($x['s100'] * $g['tarif'] + $x['s50'] * $g['tarif'] / 2);
                $sub[] = $x;
            }
            // bruto kelompok = jumlah kelas (selisih pembulatan ke baris berbruto terbesar); pajak kelompok dibagi proporsional bruto
            $selisih = $g['bruto'] - array_sum(array_column($sub, 'bruto'));
            if ($selisih !== 0 && $sub !== []) {
                $i = array_search(max(array_column($sub, 'bruto')), array_column($sub, 'bruto'), true);
                $sub[$i]['bruto'] += $selisih;
            }
            $sisaPajak = $g['pajak'];
            $terakhir = null;
            foreach ($sub as $i => $x) {
                if ($x['bruto'] > 0) {
                    $terakhir = $i;
                }
            }
            foreach ($sub as $i => $x) {
                $p = $i === $terakhir ? $sisaPajak : (int) round($g['bruto'] > 0 ? $x['bruto'] * $g['pajak'] / $g['bruto'] : 0);
                $sub[$i]['pajak'] = $x['bruto'] > 0 ? $p : 0;
                $sisaPajak -= $sub[$i]['pajak'];
            }
            foreach ($sub as $x) {
                $baris[] = $x + ['tarif' => $g['tarif']];
            }
        }
        usort($baris, fn ($a, $b) => [-$a['tarif'], (string) $a['k']['mk'], (string) $a['k']['kelas']] <=> [-$b['tarif'], (string) $b['k']['mk'], (string) $b['k']['kelas']]);
        return $baris;
    }

    /** Kelas dosen pada satu minggu (bila ada) dan seluruh kelas semester, dari data Academia; tiap kelas diberi tarif Personalia pada tanggal itu. */
    private static function kelasKandidat(?array $data, int $no, string $tgl, ?array $jab, ?string $jabNama, ?array $gol, ?string $golKode, array $tarif): array
    {
        $info = [];
        foreach ($data['kelas'] ?? [] as $k) {
            $info[$k['id_kelas'] ?? ''] = $k;
        }
        $susun = function (array $kelasList, bool $saring = true) use ($info, $tgl, $jab, $jabNama, $gol, $golKode, $tarif) {
            $hasil = [];
            foreach ($kelasList as $k) {
                if ($saring && (int) ($k['rencana'] ?? 0) <= 0) {
                    continue;
                }
                $i = $info[$k['id_kelas'] ?? ''] ?? [];
                $k = $k + ['mk' => $i['mk'] ?? '', 'kelas' => $i['kelas'] ?? ''];
                $jml = (int) ($k['jml_dosen'] ?? $i['jml_dosen'] ?? 0);
                $sks = (float) ($k['sks'] ?? $i['sks'] ?? 0);
                $jenis = (string) ($k['jenis'] ?? $i['jenis'] ?? '');
                $ijk = (string) (($k['id_jenis_kelas'] ?? '') !== '' ? $k['id_jenis_kelas'] : ($i['id_jenis_kelas'] ?? ''));
                $t = $jabNama === null ? null : HonorMinggu::pilihTarif($tarif, $jab['nilai_id'] ?? null, $jabNama, $gol['nilai_id'] ?? null, $golKode, $ijk !== '' ? $ijk : null, $jenis !== '' ? $jenis : null, $tgl);
                $hasil[($k['id_kelas'] ?? '') . '|' . ($k['mk'] ?? '') . '|' . ($k['kelas'] ?? '')] = ['id' => (string) ($k['id_kelas'] ?? ''), 'mk' => (string) ($k['mk'] ?? ''),
                    'kelas' => (string) ($k['kelas'] ?? ''), 'jenis' => $jenis, 'ijk' => $ijk, 'sks' => $jml > 1 ? $sks / $jml : $sks, 'tarif' => $t === null ? null : $t['honor'], 'ref' => $t['id'] ?? null];
            }
            return array_values($hasil);
        };
        $minggu = null;
        $semua = [];
        foreach ($data['minggu'] ?? [] as $m) {
            foreach ($m['kelas'] ?? [] as $k) {
                $semua[($k['id_kelas'] ?? '') . '|' . ($k['mk'] ?? '') . '|' . ($k['kelas'] ?? '')] ??= $k;
            }
            if ((int) ($m['no'] ?? 0) === $no) {
                $minggu = $m['kelas'] ?? [];
            }
        }
        // kandidat 3: seluruh kelas distribusi SKS (rekap Academia menghitung semua kelas dosen, juga yang belum punya jadwal)
        return [$minggu === null ? [] : $susun($minggu), $susun(array_values($semua)), $susun(array_values(array_filter($data['kelas'] ?? [], fn ($k) => (float) ($k['sks'] ?? 0) > 0)), false)];
    }

    /**
     * @param callable $baca  fn(string $sql, array $params): array
     * @param callable $tulis fn(string $sql, array $params): void
     */
    public static function terapkan(callable $baca, callable $tulis, string $idSmt, string $idDosen, object $per): array
    {
        $hasil = ['periode' => $per->label, 'basis' => 'approval', 'dosen' => 0, 'dihitung' => 0, 'minggu' => 0, 'bruto' => 0, 'ditandai' => 0,
            'dilewati' => ['disesuaikan' => 0, 'terverifikasi' => 0, 'terkunci' => 0], 'tanpa_tarif' => [], 'perlu_ditentukan' => [], 'sumber' => 'rekap penghasilan Academia'];
        $tarif = $baca(HonorMinggu::TARIF, []);
        $riwayat = [];
        foreach ($baca(HonorMinggu::RIWAYAT, []) as $r) {
            $riwayat[$r->id_dosen][$r->jenis][] = (array) $r;
        }
        foreach ($baca(self::DOSEN, ['smt' => $idSmt]) as $d) {
            if ($idDosen !== '' && (string) $d->id_dosen !== $idDosen) {
                continue;
            }
            if ($d->status_verifikasi !== null && $d->status_verifikasi !== 'draf') {
                $hasil['dilewati'][$d->status_verifikasi]++;
                continue;
            }
            [$minggu, $catatan] = self::susunMinggu((array) json_decode((string) $d->data, true));
            if ($minggu === []) {
                continue;
            }
            $dataKelas = json_decode((string) ($d->data_kelas ?? ''), true) ?: null;
            [$minggu, $catPeta] = self::petakanMinggu($minggu, array_values(array_filter(array_map(
                fn ($w) => isset($w['no'], $w['dari']) ? ['no' => (int) $w['no'], 'dari' => $w['dari'], 'sampai' => $w['sampai'] ?? null] : null,
                $dataKelas['minggu'] ?? []))));
            $catatan = array_values(array_unique(array_merge($catatan, $catPeta)));
            $tulis(HonorMinggu::HAPUS, ['d' => $d->id_dosen, 's' => $idSmt]);
            $tot = ['bruto' => 0, 'pajak' => 0, 'netto' => 0];
            $puncak = null;
            $wajibMaks = 0.0;
            foreach ($minggu as $no => $b) {
                [$r, $rows] = self::uraiMinggu($b);
                // Tautkan ke kelas (distribusi SKS Academia + tarif Personalia). Gagal -> tetap tampil per kelompok tarif.
                $tgl = (string) ($b['tgl_mulai'] ?? date('Y-m-d'));
                $jab = HonorMinggu::pada($riwayat[(string) $d->id_dosen]['jabfung'] ?? [], $tgl);
                $jabNama = $jab['nilai'] ?? $d->jabfung;
                $gol = HonorMinggu::pada($riwayat[(string) $d->id_dosen]['golongan'] ?? [], $tgl);
                $golKode = $gol !== null ? HonorMinggu::uraiGolongan($gol['nilai'])[1] : null;
                $petaKelas = null;
                $kandidatSemua = null;
                foreach (self::kelasKandidat($dataKelas, $no, $tgl, $jab, $jabNama, $gol, $golKode, $tarif) as $kandidat) {
                    $kandidatSemua = $kandidat;
                    $petaKelas = self::petakanKelas($rows, $kandidat);
                    if ($petaKelas !== null) {
                        break;
                    }
                }
                $selisihKet = '';
                if ($petaKelas === null) {
                    $hasil['tanpa_kelas'] = ($hasil['tanpa_kelas'] ?? 0) + 1;
                    $sksDistribusi = array_sum(array_map(fn ($k) => (float) $k['sks'], $kandidatSemua ?? []));
                    $tanpaTarif = count(array_filter($kandidatSemua ?? [], fn ($k) => $k['tarif'] === null));
                    $fmt = fn ($v) => rtrim(rtrim(self::s($v), '0'), '.');
                    $selisihKet = ' (rekap ' . $fmt($r['sks']) . ' SKS, distribusi SKS Academia ' . $fmt($sksDistribusi) . ' SKS'
                        . ($tanpaTarif > 0 ? ', ' . $tanpaTarif . ' kelas tanpa tarif Personalia' : '') . ')';
                    if ($tanpaTarif === 0 && $sksDistribusi - (float) $r['sks'] > 0.01) {
                        $selisihKet .= '; rekap Academia minggu ini ' . $fmt($sksDistribusi - (float) $r['sks']) . ' SKS lebih sedikit dari distribusi SKS, jadi selisihnya tidak ikut direkap Academia';
                    }
                }
                $pph = $r['bruto'] > 0 ? number_format($r['pajak'] / $r['bruto'], 4, '.', '') : '0.0000';
                $tulis(HonorMinggu::TAMBAH_MINGGU, ['d' => $d->id_dosen, 's' => $idSmt, 'm' => $no, 'dari' => $b['tgl_mulai'] ?? null, 'sampai' => $b['tgl_selesai'] ?? null,
                    'acuan' => $b['tgl_mulai'] ?? date('Y-m-d'), 'sks' => self::s($r['sks']), 'wajib' => self::s($r['wajib']), 'lebih' => self::s($r['lebih']),
                    's100' => self::s($r['s100']), 's50' => self::s($r['s50']), 's0' => self::s($r['s0']), 'jab' => $d->jabfung, 'gol' => $d->golongan, 'pph' => $pph,
                    'bruto' => $r['bruto'], 'pajak' => $r['pajak'], 'netto' => $r['netto'], 'br' => $r['bruto'], 'pr' => $r['pajak'], 'nr' => $r['netto'],
                    'basis' => 'approval', 'cat' => $petaKelas === null ? 'Sumber: rekap penghasilan Academia; kelas tidak cocok dengan rekap, ditampilkan per kelompok tarif' . $selisihKet : 'Sumber: rekap penghasilan Academia (dirinci ke kelas dari distribusi SKS)']);
                if ($petaKelas !== null) {
                    foreach ($petaKelas as $i => $x) {
                        $k = $x['k'];
                        $tulis(HonorMinggu::TAMBAH_KELAS, ['d' => $d->id_dosen, 's' => $idSmt, 'm' => $no, 'u' => $i + 1, 'ik' => $k['id'] !== '' ? $k['id'] : null, 'mk' => $k['mk'],
                            'kl' => $k['kelas'], 'jk' => $k['jenis'] !== '' ? $k['jenis'] : null, 'ijk' => $k['ijk'] !== '' ? $k['ijk'] : null, 'sks' => self::s($k['sks']),
                            'wajib' => self::s($x['wajib']), 's100' => self::s($x['s100']), 's50' => self::s($x['s50']), 's0' => self::s($x['s0']), 'tarif' => $x['tarif'],
                            'ref' => $k['ref'], 'bruto' => $x['bruto'], 'pajak' => $x['pajak'], 'netto' => $x['bruto'] - $x['pajak']]);
                    }
                } else {
                    foreach ($rows as $i => $x) {
                        $tulis(HonorMinggu::TAMBAH_KELAS, ['d' => $d->id_dosen, 's' => $idSmt, 'm' => $no, 'u' => $i + 1, 'ik' => null, 'mk' => 'Kelompok tarif ' . $x['jenis'],
                            'kl' => '-', 'jk' => $x['jenis'], 'ijk' => null, 'sks' => self::s($x['sks']), 'wajib' => self::s($x['wajib']), 's100' => self::s($x['s100']),
                            's50' => self::s($x['s50']), 's0' => self::s($x['s0']), 'tarif' => $x['tarif'], 'ref' => null, 'bruto' => $x['bruto'], 'pajak' => $x['pajak'],
                            'netto' => $x['bruto'] - $x['pajak']]);
                    }
                }
                foreach (['bruto', 'pajak', 'netto'] as $c) {
                    $tot[$c] += $r[$c];
                }
                if ($puncak === null || $r['sks'] > $puncak['sks']) {
                    $puncak = $r;   // ringkasan semester: SKS dari minggu beban penuh, rupiah = jumlah semua minggu
                }
                $wajibMaks = max($wajibMaks, $r['wajib']);
                $hasil['minggu']++;
            }
            $hasil['dosen']++;
            $simpan = $baca(HitungHonor::SIMPAN, ['id' => $d->id_dosen, 'smt' => $idSmt, 'wajib' => self::s($wajibMaks), 'sumber' => 'academia',
                'terlaksana' => self::s($puncak['sks']), 'lebih' => self::s($puncak['lebih']), 's100' => self::s($puncak['s100']), 's50' => self::s($puncak['s50']),
                's0' => self::s($puncak['s0']), 'bruto' => $tot['bruto'], 'pajak' => $tot['pajak'], 'netto' => $tot['netto'],
                'catatan' => $catatan ? implode('; ', $catatan) : null]);
            if ($simpan !== []) {
                $hasil['dihitung']++;
                $hasil['bruto'] += $tot['bruto'];
                if ($catatan) {
                    $hasil['ditandai']++;
                }
            }
        }
        return $hasil;
    }
}
