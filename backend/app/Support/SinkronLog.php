<?php

namespace App\Support;

/**
 * Format catatan sinkronisasi yang seragam untuk SEMUA tarikan (Personalia, Academia, SISTER, hitung honor).
 * Satu penomoran "Endpoint x/22" menurut urutan jalan sebenarnya; nomor database (sinkronisasi_endpoint.no) tidak berubah.
 * Murni PHP: tidak memakai Laravel, jadi dapat diuji sendiri.
 */
final class SinkronLog
{
    /** Urutan jalan: Personalia, Academia, SISTER, hitung honor. */
    public const URUTAN = [20, 19, 21, 13, 14, 15, 16, 17, 22, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 18];

    /** Waktu mulai seluruh sinkronisasi (diisi pemanggil di awal) untuk "total berjalan". */
    public static ?float $t0 = null;

    public static function total(): int
    {
        return count(self::URUTAN);
    }

    public static function nomor(int $no): int
    {
        $i = array_search($no, self::URUTAN, true);
        return $i === false ? 0 : $i + 1;
    }

    public static function sumber(int $no): string
    {
        return match (true) {
            in_array($no, [13, 19, 21], true) => 'Personalia',
            $no === 17 => 'AcademiaV2',
            in_array($no, [14, 15, 16, 20, 22], true) => 'Academia',
            $no === 2 => 'Database',
            $no === 18 => 'Integrasia',
            default => 'SISTER',
        };
    }

    /** @return array{0:string,1:string} [nama, path] */
    public static function info(int $no): array
    {
        // class_exists: tes tanpa autoload Laravel tetap jalan bila sebagian kelas belum dimuat
        $semua = [18 => ['Hitung Honor', '(internal)']];
        foreach ([SinkronPersonalia::class, SinkronAkademik::class, SinkronSister::class] as $k) {
            if (class_exists($k)) {
                $semua += $k::ENDPOINT;
            }
        }
        [$nama, $path] = $semua[$no] ?? ["Endpoint $no", ''];
        $nama = preg_replace('/\s*\((Personalia|Academia|AcademiaV2|dari Personalia)\)$/u', '', $nama);
        return [$nama, $path];
    }

    public static function waktu(float $detik): string
    {
        $d = (int) round($detik);
        if ($d < 60) {
            return $d . ' detik';
        }
        if ($d < 3600) {
            return intdiv($d, 60) . ' menit' . ($d % 60 ? ' ' . ($d % 60) . ' detik' : '');
        }
        return intdiv($d, 3600) . ' jam ' . intdiv($d % 3600, 60) . ' menit';
    }

    private static function awalan(int $no): string
    {
        [$nama, $path] = self::info($no);
        return sprintf('Endpoint %d/%d [%s] %s%s', self::nomor($no), self::total(), self::sumber($no), $nama, $path !== '' && $path[0] === '/' ? " ($path)" : '');
    }

    public static function mulai(int $no): string
    {
        $total = self::$t0 !== null ? ', total berjalan ' . self::waktu(microtime(true) - self::$t0) : '';
        return self::awalan($no) . ': mulai' . $total;
    }

    public static function selesai(int $no, int $rekord, float $detik, ?string $ket = null): string
    {
        return self::awalan($no) . sprintf(': selesai, %d rekord, %s', $rekord, self::waktu($detik)) . ($ket ? " ($ket)" : '');
    }

    public static function dilewati(int $no, ?string $alasan = null): string
    {
        return self::awalan($no) . ': dilewati' . ($alasan ? " ($alasan)" : '');
    }

    public static function gagal(int $no, ?string $pesan = null, ?float $detik = null): string
    {
        return self::awalan($no) . ': GAGAL' . ($detik !== null ? ' setelah ' . self::waktu($detik) : '') . ($pesan ? ": $pesan" : '');
    }

    /** Baris kemajuan di dalam satu endpoint: jumlah selesai, persen, waktu terpakai dan perkiraan sisa. */
    public static function kemajuan(string $path, string $satuan, int $i, int $total, float $mulai): string
    {
        $dt = max(0.0, microtime(true) - $mulai);
        $sisa = $i > 0 ? $dt / $i * max(0, $total - $i) : 0;
        return sprintf('  %s: %s %d/%d (%d%%), %s berjalan, sisa sekitar %s', $path, $satuan, $i, $total, $total > 0 ? (int) round($i / $total * 100) : 0, self::waktu($dt), self::waktu($sisa));
    }
}
