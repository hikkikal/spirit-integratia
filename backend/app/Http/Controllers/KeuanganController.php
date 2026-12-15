<?php

namespace App\Http\Controllers;

use App\Support\Bentuk;
use App\Support\Kueri;
use App\Support\Perhatian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Halaman Keuangan dan Pimpinan (Pimpinan hanya membaca; verifikasi dibatasi ke peran keuangan di rute). */
class KeuanganController extends Controller
{
    use Konteks;

    public function periode()
    {
        return ['data' => array_column(DB::select(Kueri::PERIODE_SEMUA), 'label')];
    }

    public function dashboard(Request $request)
    {
        $p = $this->periodeDipilih($request);
        $verif = (int) DB::selectOne(Kueri::HONOR_TERVERIFIKASI, ['smt' => $p->id_smt])->n;
        $np = DB::selectOne(Kueri::NP_RINGKAS, ['smt' => $p->id_smt]);
        $perhatian = Perhatian::hitung(fn (string $sql, array $b) => DB::select($sql, $b), $p->id_smt);
        return ['data' => ['periode' => $p->label] + Bentuk::dashboard(DB::select(Kueri::DASHBOARD, ['smt' => $p->id_smt]), $verif, $np, $perhatian)];
    }

    public function laporan(Request $request)
    {
        return $this->dashboard($request);
    }

    public function dataHonor(Request $request)
    {
        $p = $this->periodeDipilih($request);
        $q = addcslashes(trim((string) $request->query('q', '')), "%_\\");
        $jur = trim((string) $request->query('jurusan', ''));
        $rows = DB::select(Kueri::DATA_HONOR, ['smt' => $p->id_smt, 'jur1' => $jur, 'jur2' => $jur, 'q1' => $q, 'q2' => $q, 'semua' => $request->boolean('semua') ? 1 : 0]);
        $tanpa = (int) DB::selectOne(Kueri::DATA_HONOR_TANPA_JABATAN, ['smt' => $p->id_smt])->n;
        return ['data' => ['periode' => $p->label, 'dosen' => Bentuk::dataHonor($rows), 'tanpaJabatan' => $tanpa]];
    }

    /** Rincian satu dosen (profil, kartu ringkasan, daftar kelas). */
    public function rincian(Request $request, string $id)
    {
        $p = $this->periodeDipilih($request);
        $profil = Bentuk::profil(DB::selectOne(Kueri::PROFIL, ['id' => $id]));
        abort_if($profil === null, 404, 'Dosen tidak ditemukan.');
        $ringkas = DB::selectOne(Kueri::PERHITUNGAN, ['id' => $id, 'smt' => $p->id_smt]);
        $kelas = Bentuk::kelasPeriode(DB::select(Kueri::KELAS_PERIODE, ['id' => $id, 'smt' => $p->id_smt]));
        $st = DB::selectOne(Kueri::STRUKTURAL, ['id' => $id]);
        $struktural = $st && $st->struktural ? trim($st->struktural . ($st->level_struktural && ! str_contains($st->struktural, $st->level_struktural) ? ' (' . $st->level_struktural . ')' : '')) : null;
        $profil['struktural'] = $struktural;
        $sumber = $ringkas->sumber_sks_wajib ?? null;
        $wajibKet = match ($sumber) {
            'manual' => 'Diatur manual oleh Keuangan',
            'tugas_tambahan' => 'Jabatan struktural / tugas tambahan' . ($struktural ? ': ' . $struktural : ''),
            'default' => 'Dosen biasa (tanpa jabatan struktural)',
            default => null,
        };
        return ['data' => [
            'periode' => $p->label, 'profil' => $profil, 'kelas' => $kelas,
            'ringkasan' => ['totalKelas' => count($kelas), 'sksTerlaksana' => Bentuk::angka($ringkas->sks_terlaksana ?? null),
                            'sksWajib' => Bentuk::angka($ringkas->sks_wajib ?? null), 'sksLebih' => Bentuk::angka($ringkas->sks_lebih ?? null),
                            'status' => Bentuk::status($ringkas->status_verifikasi ?? null),
                            'catatan' => $ringkas->catatan ?? null, 'wajibKet' => $wajibKet,
                            'cekVerifikasi' => Perhatian::cekVerifikasi($ringkas->catatan ?? null)],
            'mingguan' => [],
        ]];
    }

    public function detail(Request $request, string $id)
    {
        $p = $this->periodeDipilih($request);
        if ($request->filled('minggu')) {
            return ['data' => ['periode' => $p->label] + $this->detailMinggu($id, $p->id_smt, (int) $request->query('minggu'))];
        }
        $d = Bentuk::detailHonor(
            DB::selectOne(Kueri::PERHITUNGAN, ['id' => $id, 'smt' => $p->id_smt]),
            DB::select(Kueri::DETAIL_KELAS, ['id' => $id, 'smt' => $p->id_smt]),
            [],   // tarif per kelas sudah ada di rincian; master_tarif lama tidak dipakai lagi
        );
        abort_if($d === null, 404, 'Belum ada perhitungan untuk periode ini.');
        $mg = DB::select(Kueri::MINGGU_SEMUA, ['id' => $id, 'smt' => $p->id_smt]);
        $d['mingguan'] = array_map(fn ($m) => self::barisMinggu($m), $mg);
        return ['data' => ['periode' => $p->label] + $d];
    }

    private static function barisMinggu(object $m): array
    {
        return ['minggu' => (int) $m->minggu, 'dari' => $m->dari, 'sampai' => $m->sampai, 'sks' => Bentuk::angka($m->sks), 'wajib' => Bentuk::angka($m->sks_wajib),
            'lebih' => Bentuk::angka($m->sks_lebih), 'lebih100' => Bentuk::angka($m->sks_100), 'lebih50' => Bentuk::angka($m->sks_50), 'lebih0' => Bentuk::angka($m->sks_0),
            'jabfung' => $m->jabfung, 'golongan' => $m->golongan, 'bruto' => (int) $m->bruto, 'pajak' => (int) $m->pajak, 'netto' => (int) $m->netto];
    }

    /** Perhitungan satu minggu: kelas dan pertemuan minggu itu saja (angka bulat per pertemuan, bukan rata-rata semester). */
    private function detailMinggu(string $id, string $smt, int $minggu): array
    {
        $m = DB::selectOne(Kueri::MINGGU_SATU, ['id' => $id, 'smt' => $smt, 'minggu' => $minggu]);
        abort_if($m === null, 404, 'Perhitungan minggu ini belum tersedia.');
        $per = DB::selectOne(Kueri::PERHITUNGAN, ['id' => $id, 'smt' => $smt]);
        $kelas = DB::select(Kueri::MINGGU_KELAS, ['id' => $id, 'smt' => $smt, 'minggu' => $minggu]);
        $p = (object) ['nama' => $per->nama ?? '', 'golongan' => $m->golongan, 'catatan' => $m->catatan, 'status_verifikasi' => $per->status_verifikasi ?? null,
            'sks_wajib' => $m->sks_wajib, 'sks_terlaksana' => $m->sks, 'sks_lebih' => $m->sks_lebih, 'sks_100' => $m->sks_100, 'sks_50' => $m->sks_50, 'sks_0' => $m->sks_0,
            'bruto' => $m->bruto, 'pajak' => $m->pajak, 'netto' => $m->netto];
        $d = Bentuk::detailHonor($p, $kelas, []);
        $d['minggu'] = self::barisMinggu($m) + ['pph' => (float) $m->pph];
        return $d;
    }

    public function verifikasi(Request $request, string $id)
    {
        $p = $this->periodeDipilih($request);
        // Catatan yang memblokir menolak verifikasi; catatan peringatan butuh alasan tertulis (dicatat di log aktivitas).
        $cek = Perhatian::cekVerifikasi(DB::selectOne(Kueri::CATATAN_PERHITUNGAN, ['id' => $id, 'smt' => $p->id_smt])->catatan ?? null);
        abort_if($cek['blok'] !== [], 422, 'Tidak dapat diverifikasi, selesaikan dulu catatan: ' . implode('; ', $cek['blok']) . '.');
        $alasan = trim((string) $request->input('alasan', ''));
        abort_if($cek['peringatan'] !== [] && mb_strlen($alasan) < 5, 422, 'Ada catatan yang perlu alasan tertulis (minimal 5 karakter): ' . implode('; ', $cek['peringatan']) . '.');
        $baris = DB::transaction(function () use ($request, $id, $p, $cek, $alasan) {
            $n = DB::update(Kueri::VERIFIKASI, ['pengguna' => $request->user()->id_user, 'id' => $id, 'smt' => $p->id_smt]);
            if ($n === 1) {
                DB::insert(Kueri::LOG, ['pelaku' => $request->user()->id_user, 'aksi' => 'Verifikasi honor', 'objek' => "dosen $id, periode {$p->label}"
                    . ($cek['peringatan'] !== [] ? '; dengan catatan: ' . implode(' | ', $cek['peringatan']) . "; alasan: $alasan" : ''),
                    'peran' => $request->session()->get('peran_aktif'), 'status' => 'berhasil']);
            }
            return $n;
        });
        abort_if($baris === 0, 409, 'Honor ini tidak dapat diverifikasi (sudah terverifikasi, terkunci, atau belum dihitung).');
        return ['data' => ['status' => 'terverifikasi']];
    }

    public function tarif()
    {
        return ['data' => Bentuk::tarif(DB::select(Kueri::TARIF_AKTIF), DB::select(Kueri::PAJAK), DB::select(Kueri::ATURAN))];
    }

    public function tarifNonPengajaran()
    {
        return ['data' => array_map([Bentuk::class, 'tarifNp'], DB::select(Kueri::TARIF_NP))];
    }

    public function tarifDaftar()
    {
        // Sama dengan halaman Master Tarif Admin Input: tarif dari Personalia, hanya-baca.
        return ['data' => array_map([Bentuk::class, 'tarifPersonalia'], DB::select(Kueri::TARIF_PERSONALIA))];
    }
}
