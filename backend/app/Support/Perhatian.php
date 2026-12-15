<?php

namespace App\Support;

/**
 * Data yang ditandai (catatan) untuk dicek Keuangan. Satu daftar dipakai bersama oleh dashboard (jumlah), daftar dosen (filter
 * lewat tautan ?cek=kunci), dan penanda per baris, supaya angkanya selalu sama.
 *  - sumber 'p': kolom perhitungan.catatan (pengajaran), dicocokkan lewat potongan teks.
 *  - sumber 'n': kegiatan_nonpengajaran (non-pengajaran).
 */
class Perhatian
{
    /** kunci => [sumber, label, potongan teks catatan (p) / syarat SQL pada kegiatan (n), info saja?] */
    public const ITEM = [
        // peringatan = data/angka bisa dibawa lanjut dengan alasan tertulis; blok = verifikasi ditolak sampai catatan hilang; info = hanya penjelasan
        'p_tarif' => ['p', 'Pengajaran: tarif tidak ditemukan, honor kelas Rp0 (ditangguhkan)', 'ditangguhkan', false, 'blok'],
        'p_sementara' => ['p', 'Pengajaran: memakai tarif sementara', 'tarif sementara', false, 'blok'],
        'p_golongan' => ['p', 'Pengajaran: golongan belum diketahui (pajak golongan III sementara)', 'golongan belum diketahui', false, 'blok'],
        'p_jabatan' => ['p', 'Pengajaran: jabatan fungsional belum diketahui', 'jabatan fungsional belum diketahui', false, 'blok'],
        'p_kelas' => ['p', 'Pengajaran: kelas tidak bisa dirinci dari rekap Academia (tampil per kelompok tarif)', 'kelas tidak cocok dengan rekap', false, 'peringatan'],
        'p_rekap_kurang' => ['p', 'Pengajaran: rekap Academia lebih sedikit dari distribusi SKS pada beberapa minggu', 'lebih sedikit dari distribusi', false, 'peringatan'],
        'p_rekap_hilang' => ['p', 'Pengajaran: ada minggu berkelas yang tidak ada di rekap Academia', 'tidak ada di rekap', false, 'peringatan'],
        'np_tarif' => ['n', 'Non-pengajaran: kegiatan belum punya tarif SBM (kategori tidak dikenal)', "k.honor_bruto IS NULL AND k.jenis <> 'Lainnya'", false, 'blok'],
        'np_golongan' => ['n', 'Non-pengajaran: golongan belum diketahui (tarif golongan III sementara)', "k.catatan ILIKE '%golongan belum diketahui%'", false, 'blok'],
        'np_mhs' => ['n', 'Non-pengajaran: jumlah mahasiswa tidak lazim', "k.catatan ILIKE '%tidak lazim%'", false, 'blok'],
        'np_lainnya' => ['n', 'Non-pengajaran: kegiatan jenis "Lainnya" (memang tidak punya tarif SBM, hanya info)', "k.jenis = 'Lainnya'", true, 'info'],
    ];


    /** Kunci yang berlaku untuk satu teks catatan pengajaran. */
    public static function flagPengajaran(?string $catatan): array
    {
        if ($catatan === null || $catatan === '') {
            return [];
        }
        $out = [];
        foreach (self::ITEM as $kunci => [$sumber, , $cari]) {
            if ($sumber === 'p' && stripos($catatan, $cari) !== false) {
                $out[] = $kunci;
            }
        }
        return $out;
    }

    /**
     * Kunci catatan satu dosen -> yang memblokir dan yang hanya memperingatkan (info tidak dihitung).
     * @param list<string> $kunci
     * @return array{blok: list<string>, peringatan: list<string>} label catatan
     */
    public static function tingkat(array $kunci): array
    {
        $out = ['blok' => [], 'peringatan' => []];
        foreach ($kunci as $k) {
            $x = self::ITEM[$k] ?? null;
            if ($x !== null && isset($out[$x[4]])) {
                $out[$x[4]][] = $x[1];
            }
        }
        return $out;
    }

    /** Aturan verifikasi satu dosen: catatan yang memblokir dan yang hanya memperingatkan (label). */
    public static function cekVerifikasi(?string $catatanPengajaran, ?string $flagNp = null): array
    {
        $kunci = array_merge(self::flagPengajaran($catatanPengajaran), array_filter(explode(',', (string) $flagNp)));
        return self::tingkat($kunci);
    }

    /** Potongan SQL untuk kolom flag pada daftar non-pengajaran (alias k = kegiatan_nonpengajaran). */
    public static function sqlFlagNp(): string
    {
        $bagian = [];
        foreach (self::ITEM as $kunci => [$sumber, , $syarat]) {
            if ($sumber === 'n') {
                $bagian[] = "CASE WHEN bool_or($syarat) THEN '$kunci' END";
            }
        }
        return 'array_to_string(array_remove(ARRAY[' . implode(', ', $bagian) . "], NULL), ',')";
    }

    /** @param callable $baca fn(string $sql, array $bind): array  @return list<array{kunci:string,label:string,jumlah:int,info:bool,tujuan:string}> */
    public static function hitung(callable $baca, string $smt): array
    {
        $out = [];
        foreach (self::ITEM as $kunci => [$sumber, $label, $cari, $info]) {
            $n = $sumber === 'p'
                ? $baca('SELECT count(*) AS n FROM perhitungan WHERE id_smt = :smt AND catatan ILIKE :cari', ['smt' => $smt, 'cari' => '%' . $cari . '%'])
                : $baca("SELECT count(DISTINCT k.id_dosen) AS n FROM kegiatan_nonpengajaran k WHERE k.id_smt = :smt AND ($cari)", ['smt' => $smt]);
            $jumlah = (int) ($n[0]->n ?? 0);
            if ($jumlah > 0) {
                $out[] = ['kunci' => $kunci, 'label' => $label, 'jumlah' => $jumlah, 'info' => $info, 'tujuan' => $sumber === 'p' ? 'data-honor' : 'non-pengajaran'];
            }
        }
        return $out;
    }
}
