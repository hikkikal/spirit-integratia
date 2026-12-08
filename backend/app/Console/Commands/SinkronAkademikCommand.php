<?php

namespace App\Console\Commands;

use App\Support\AkademikKlien;
use App\Support\HonorMinggu;
use App\Support\HitungNonPengajaran;
use App\Support\Kueri;
use App\Support\SinkronAkademik;
use App\Support\SinkronLog;
use App\Support\SinkronPersonalia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Menarik data akademik (Academia + AcademiaV2) untuk semua dosen satu periode ke tabel academia_hasil, dan data kepegawaian (Personalia).
 * Dijalankan otomatis oleh tombol Sinkronisasi Data (lewat sinkron:sister) dengan token SSO pengguna yang menekan tombol itu.
 * Karena token berasal dari login SSO, perintah ini tidak bisa dijalankan sendiri dari terminal.
 */
class SinkronAkademikCommand extends Command
{
    protected $signature = 'sinkron:akademik {periode? : (tidak dipakai lagi)} {--maks=0 : (tidak dipakai lagi)}';
    protected $description = 'Tidak lagi bisa dijalankan sendiri: data akademik ditarik lewat tombol Sinkronisasi Data (token SSO)';

    public function handle(): int
    {
        $this->error('Data akademik memakai token SSO pengguna, jadi hanya bisa ditarik lewat tombol Sinkronisasi Data di aplikasi (setelah masuk lewat SSO).');
        return self::FAILURE;
    }

    /**
     * Dipakai juga oleh SinkronSisterCommand. $idSinkron: baris sinkronisasi tempat endpoint 14-17 dicatat (null = hanya tampil di layar).
     * Tidak pernah melempar.
     */
    public static function tarik(Command $cmd, ?string $idSinkron, string $smt, int $maksDosen = 0, ?string $token = null): bool
    {
        $cfg = ['token' => $token] + config('academia');
        try {
            if (! AkademikKlien::siap($cfg)) {
                $alasan = 'Dilewati: tidak ada token SSO (sinkronisasi tidak dijalankan dari tombol setelah masuk lewat SSO).';
                foreach (array_keys(SinkronAkademik::ENDPOINT) as $nomorEp) {
                    self::tulisLog($cmd, $idSinkron, SinkronLog::dilewati($nomorEp, $alasan));
                }
                if ($idSinkron !== null) {
                    foreach (SinkronAkademik::ENDPOINT as $no => [$nama, $path]) {
                        DB::insert('INSERT INTO sinkronisasi_endpoint (id_sinkron, no, nama, path, status, detik, rekord, keterangan) VALUES (?, ?, ?, ?, ?, NULL, 0, ?)
                                    ON CONFLICT (id_sinkron, no) DO NOTHING', [$idSinkron, $no, $nama, $path, 'dilewati', $alasan]);
                    }
                }
                return false;
            }
            $klien = new AkademikKlien($cfg);
            $log = function (string $m) use ($cmd, $idSinkron) {
                $cmd->line($m);
                @file_put_contents(storage_path('logs/sinkron.log'), date('Y-m-d H:i:s') . ' [' . substr((string) $idSinkron, 0, 8) . '] ' . $m . PHP_EOL, FILE_APPEND | LOCK_EX);
            };
            $r = (new SinkronAkademik(DB::connection()->getPdo(), fn (string $p, array $q) => $klien->get($p, $q), ['log' => $log, 'maks_dosen' => $maksDosen]))->jalankan($smt, $idSinkron);
            $cmd->{$r['ok'] ? 'info' : 'error'}($r['ok'] ? "Data akademik: {$r['tersimpan']} dari {$r['dosen']} dosen tersimpan ({$klien->panggilan} request)." : 'Data akademik gagal: ' . $r['pesan']);
            return $r['ok'];
        } catch (\Throwable $e) {
            $cmd->error('Data akademik gagal: ' . mb_substr($e->getMessage(), 0, 250));
            return false;
        }
    }

    /**
     * Langkah pertama tombol Sinkronisasi Data: dosen, tarif, jurusan dan prodi dari Personalia dan AcademiaV2 (endpoint 13, 19, 20).
     * Tidak pernah melempar. Hasil `ok` = daftar dosen berhasil diperbarui.
     * @return array{ok:bool,dosen:int,pesan:?string}
     */
    public static function tarikPersonalia(Command $cmd, ?string $idSinkron, ?string $token, int $maksDosen = 0): array
    {
        $cfg = ['token' => $token] + config('academia');
        try {
            if (! AkademikKlien::siap($cfg)) {
                $alasan = 'Dilewati: tidak ada token SSO (sinkronisasi tidak dijalankan dari tombol setelah masuk lewat SSO). Data dosen lama dipakai.';
                foreach (array_keys(SinkronPersonalia::ENDPOINT) as $nomorEp) {
                    self::tulisLog($cmd, $idSinkron, SinkronLog::dilewati($nomorEp, $alasan));
                }
                if ($idSinkron !== null) {
                    foreach (SinkronPersonalia::ENDPOINT as $no => [$nama, $path]) {
                        DB::insert('INSERT INTO sinkronisasi_endpoint (id_sinkron, no, nama, path, status, detik, rekord, keterangan) VALUES (?, ?, ?, ?, ?, NULL, 0, ?)
                                    ON CONFLICT (id_sinkron, no) DO NOTHING', [$idSinkron, $no, $nama, $path, 'dilewati', $alasan]);
                    }
                }
                return ['ok' => false, 'dosen' => 0, 'pesan' => $alasan];
            }
            $klien = new AkademikKlien($cfg);
            $log = function (string $m) use ($cmd, $idSinkron) {
                $cmd->line($m);
                @file_put_contents(storage_path('logs/sinkron.log'), date('Y-m-d H:i:s') . ' [' . substr((string) $idSinkron, 0, 8) . '] ' . $m . PHP_EOL, FILE_APPEND | LOCK_EX);
            };
            $r = (new SinkronPersonalia(DB::connection()->getPdo(), fn (string $p, array $q) => $klien->get($p, $q), ['log' => $log, 'maks_dosen' => $maksDosen]))->jalankan($idSinkron);
            $cmd->{$r['ok'] ? 'info' : 'error'}($r['ok'] ? "Personalia: {$r['dosen']} dosen diperbarui ({$klien->panggilan} request)." : 'Personalia gagal: ' . $r['pesan']);
            return $r;
        } catch (\Throwable $e) {
            $cmd->error('Personalia gagal: ' . mb_substr($e->getMessage(), 0, 250));
            return ['ok' => false, 'dosen' => 0, 'pesan' => mb_substr($e->getMessage(), 0, 250)];
        }
    }

    /** Satu pintu catatan sinkronisasi: ke layar (bila manual) dan ke storage/logs/sinkron.log dengan awalan id sinkron (dibaca panel log di dashboard). */
    public static function tulisLog(Command $cmd, ?string $idSinkron, string $m): void
    {
        $cmd->line($m);
        @file_put_contents(storage_path('logs/sinkron.log'), date('Y-m-d H:i:s') . ' [' . substr((string) $idSinkron, 0, 8) . '] ' . $m . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /** Nomor endpoint untuk langkah terakhir sinkronisasi: menghitung honor semua dosen (dicatat di log seperti endpoint lain). */
    public const NO_HITUNG = 18;

    /**
     * Langkah terakhir tombol Sinkronisasi Data: honor semua dosen dihitung dari data terbaru. Perhitungan yang sudah terverifikasi
     * dan periode terkunci tidak disentuh (aturan HitungHonor). Tidak pernah melempar; hasilnya jadi baris endpoint 18.
     */
    public static function hitungHonor(Command $cmd, ?string $idSinkron, string $smt): void
    {
        $mulai = microtime(true);
        self::tulisLog($cmd, $idSinkron, SinkronLog::mulai(self::NO_HITUNG));
        $status = 'berhasil';
        $rekord = 0;
        try {
            $baca = fn (string $sql, array $b) => DB::select($sql, $b);
            $tulis = function (string $sql, array $b) { DB::statement($sql, $b); };
            [$h, $np] = DB::transaction(fn () => [
                HonorMinggu::hitungPeriode($baca, $tulis, $smt),
                HitungNonPengajaran::hitungPeriode($baca, $tulis, $smt),
            ]);
            $rekord = (int) $h['dihitung'];
            $mingguKet = "; honor per minggu (basis {$h['basis']}): {$h['minggu']} minggu terhitung";
            $ket = "{$h['dihitung']} dosen dihitung, " . array_sum($h['dilewati']) . " dilewati (disesuaikan/terverifikasi/terkunci), non-pengajaran {$np['dihitung']} kegiatan";
            if (count($h['tanpa_tarif']) > 0) {
                $ket .= '; tarif belum ada: ' . count($h['tanpa_tarif']);
            }
            $ket .= $mingguKet;
            self::tulisLog($cmd, $idSinkron, SinkronLog::selesai(self::NO_HITUNG, $rekord, microtime(true) - $mulai, $ket));
        } catch (\Throwable $e) {
            $status = 'gagal';
            $ket = 'Honor tidak dihitung: ' . mb_substr($e->getMessage(), 0, 250);
            self::tulisLog($cmd, $idSinkron, SinkronLog::gagal(self::NO_HITUNG, $ket, microtime(true) - $mulai));
        }
        if ($idSinkron === null) {
            return;   // dijalankan manual (honor:hitung): hanya tampil di layar
        }
        try {
            DB::insert('INSERT INTO sinkronisasi_endpoint (id_sinkron, no, nama, path, status, detik, rekord, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ON CONFLICT (id_sinkron, no) DO NOTHING',
                [$idSinkron, self::NO_HITUNG, 'Hitung honor otomatis', '(internal)', $status, round(microtime(true) - $mulai, 1), $rekord, $ket]);
        } catch (\Throwable $e) {
            $cmd->error('Catatan hitung honor gagal disimpan: ' . mb_substr($e->getMessage(), 0, 200));
        }
    }
}
