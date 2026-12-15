<?php

namespace App\Http\Controllers;

use App\Support\Bentuk;
use App\Support\Kueri;
use App\Support\Perhatian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Honor kegiatan non-pengajaran (bimbingan, penguji, magang).
 * Keuangan dan Pimpinan melihat semua dosen; verifikasi hanya Keuangan (dibatasi di rute).
 * Dosen hanya melihat miliknya sendiri (id dari sesi, bukan dari permintaan).
 */
class NonPengajaranController extends Controller
{
    use Catat;
    use Konteks;

    private const JENIS = ['Skripsi', 'Tesis', 'Tugas Akhir', 'Seminar Proposal', 'PKL/Magang', 'Pembimbing Akademik'];

    public function daftar(Request $request)
    {
        $p = $this->periodeDipilih($request);
        $jur = trim((string) $request->query('jurusan', ''));
        $jenis = trim((string) $request->query('jenis', ''));
        abort_if($jenis !== '' && ! in_array($jenis, self::JENIS, true), 422, 'Jenis kegiatan tidak dikenal.');
        $q = addcslashes(trim((string) $request->query('q', '')), "%_\\");
        $rows = DB::select(Kueri::npDaftar(), ['smt' => $p->id_smt, 'jur1' => $jur, 'jur2' => $jur,
            'jn1' => $jenis, 'jn2' => $jenis, 'jn3' => $jenis, 'q1' => $q, 'q2' => $q, 'q3' => $q]);
        return ['data' => ['periode' => $p->label, 'dosen' => Bentuk::npDaftar($rows)]];
    }

    public function detail(Request $request, string $id)
    {
        return ['data' => $this->muatDetail($id, $this->periodeDipilih($request))];
    }

    /** Detail milik dosen yang sedang login. */
    public function saya(Request $request)
    {
        $id = DB::selectOne("SELECT id_dosen FROM users WHERE id_user = :id", ['id' => $request->user()->id_user])->id_dosen;
        abort_if($id === null, 403, 'Akun ini tidak terhubung ke data dosen.');
        return ['data' => $this->muatDetail($id, $this->periodeDipilih($request))];
    }

    public function verifikasi(Request $request, string $id)
    {
        $p = $this->periodeDipilih($request);
        $cek = $this->cekVerifikasi($id, $p->id_smt);
        abort_if($cek['blok'] !== [], 422, 'Tidak dapat diverifikasi, selesaikan dulu catatan: ' . implode('; ', $cek['blok']) . '.');
        $n = DB::transaction(function () use ($request, $id, $p) {
            $n = DB::affectingStatement(Kueri::NP_VERIFIKASI, ['id1' => $id, 'id2' => $id, 'smt1' => $p->id_smt, 'smt2' => $p->id_smt,
                'pengguna' => $request->user()->id_user]);
            if ($n === 1) {
                $this->catat($request, 'Verifikasi non-pengajaran', "dosen $id, periode {$p->label}");
            }
            return $n;
        });
        abort_if($n === 0, 409, 'Kegiatan ini tidak dapat diverifikasi (sudah terverifikasi atau belum ada kegiatan).');
        return ['data' => ['status' => 'terverifikasi']];
    }

    /** Catatan kegiatan satu dosen (kunci Perhatian) -> yang memblokir verifikasi; non-pengajaran tidak punya peringatan berlanjut. */
    private function cekVerifikasi(string $id, string $smt): array
    {
        $flag = DB::selectOne('SELECT ' . Perhatian::sqlFlagNp() . ' AS flag FROM kegiatan_nonpengajaran k WHERE k.id_dosen = CAST(:id AS uuid) AND k.id_smt = :smt',
            ['id' => $id, 'smt' => $smt])->flag ?? null;
        return Perhatian::cekVerifikasi(null, $flag);
    }

    private function muatDetail(string $id, object $p): array
    {
        $profil = Bentuk::profil(DB::selectOne(Kueri::PROFIL, ['id' => $id]));
        abort_if($profil === null, 404, 'Dosen tidak ditemukan.');
        $status = DB::selectOne(Kueri::NP_STATUS, ['id' => $id, 'smt' => $p->id_smt])->status_verifikasi ?? null;
        $kegiatan = DB::select(Kueri::NP_KEGIATAN, ['id' => $id, 'smt' => $p->id_smt]);
        $honor = DB::selectOne('SELECT bruto, pajak, netto FROM v_np_honor WHERE id_dosen = :id AND id_smt = :smt', ['id' => $id, 'smt' => $p->id_smt]);
        $detail = Bentuk::npDetail($profil, $status, $kegiatan);
        // Alokasikan PPh agregat secara proporsional dengan pembulatan kumulatif.
        // Total netto rincian harus sama dengan netto pada v_np_honor.
        $bruto = isset($honor->bruto) ? (int) $honor->bruto : null;
        $pajak = isset($honor->pajak) ? (int) $honor->pajak : null;
        $jumlah = array_sum(array_map(static fn ($k) => (int) $k->honor_bruto, $kegiatan));
        $valid = $bruto !== null && $pajak !== null && $bruto === $jumlah
            && $bruto >= 0 && $pajak >= 0 && $pajak <= $bruto
            && count($detail['kegiatan']) === count($kegiatan);
        $akumulasi = 0;
        $pajakSebelumnya = 0;
        foreach ($detail['kegiatan'] as $i => &$item) {
            $item['netto'] = null;
            $raw = $kegiatan[$i]->honor_bruto ?? null;
            if (! $valid || $raw === null) {
                continue;
            }
            $nilai = (int) $raw;
            $akumulasi += $nilai;
            $pajakKumulatif = $bruto > 0 ? (int) round($akumulasi * ($pajak / $bruto)) : 0;
            $item['netto'] = $nilai - ($pajakKumulatif - $pajakSebelumnya);
            $pajakSebelumnya = $pajakKumulatif;
        }
        unset($item);
        return ['pajak' => isset($honor->pajak) ? (int) $honor->pajak : null,
            'netto' => isset($honor->netto) ? (int) $honor->netto : null,
            'periode' => $p->label, 'cekVerifikasi' => $this->cekVerifikasi($id, $p->id_smt)] + $detail;
    }
}
