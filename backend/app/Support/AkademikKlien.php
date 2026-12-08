<?php

namespace App\Support;

/** Kegagalan yang menghentikan penarikan data akademik. Pesannya boleh tampil ke Admin Input, jadi tidak boleh memuat kredensial. */
final class AkademikGalat extends \RuntimeException
{
}

/**
 * Klien HTTP untuk Open API PNJ (Personalia, Academia, AcademiaV2), hanya baca. Murni PHP + curl, tanpa Laravel.
 * Memakai access token SSO milik pengguna yang menekan tombol sinkronisasi (dikirim ke proses latar lewat TokenSso), jadi tidak ada
 * token tetap atau rahasia klien di sini. Token habis (401) tidak diulang: pemanggil menampilkan pesan agar pengguna masuk lagi.
 * 0/429/5xx: diulang beberapa kali. 4xx lain dikembalikan ke pemanggil.
 */
final class AkademikKlien
{
    public int $panggilan = 0;
    private ?string $token = null;
    /** @var callable */
    private $transport;

    /**
     * @param array{url:string,token?:?string,verify_tls?:bool,timeout?:int,ulang?:int,jeda_ulang?:float,jeda_ms?:int} $cfg
     * @param callable|null $transport fn(string $metode, string $url, array $header, ?string $badan, int $timeout, bool $verifikasi): array{0:int,1:string}; kode 0 = tidak ada balasan
     */
    public function __construct(private array $cfg, ?callable $transport = null)
    {
        $this->transport = $transport ?? [self::class, 'curl'];
    }

    /** Ada token yang bisa dipakai? */
    public static function siap(array $cfg): bool
    {
        return trim((string) ($cfg['token'] ?? '')) !== '';
    }

    public static function curl(string $metode, string $url, array $header, ?string $badan, int $timeout, bool $verifikasi = true): array
    {
        $h = [];
        foreach ($header as $k => $v) {
            $h[] = "$k: $v";
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $metode, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => $h, CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => $verifikasi, CURLOPT_SSL_VERIFYHOST => $verifikasi ? 2 : 0]);
        if ($badan !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $badan);
        }
        $isi = curl_exec($ch);
        if ($isi === false) {
            $e = curl_error($ch);
            curl_close($ch);
            return [0, $e];
        }
        $kode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$kode, (string) $isi];
    }

    private function nilai(string $k, $awal = null)
    {
        return $this->cfg[$k] ?? $awal;
    }

    private function ambilToken(): string
    {
        $t = trim((string) $this->nilai('token', ''));
        if ($t === '') {
            throw new AkademikGalat('Token SSO tidak tersedia. Jalankan sinkronisasi dari tombol Sinkronisasi Data setelah masuk lewat SSO.');
        }
        return $t;
    }

    /** @return array{status:int,json:mixed} */
    public function get(string $path, array $query = []): array
    {
        $url = rtrim((string) $this->nilai('url', ''), '/') . $path . ($query ? '?' . http_build_query($query) : '');
        $ulang = (int) $this->nilai('ulang', 3);
        $coba = 0;
        while (true) {
            $coba++;
            $this->token ??= $this->ambilToken();
            [$st, $isi] = ($this->transport)('GET', $url, ['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json'],
                null, (int) $this->nilai('timeout', 30), (bool) $this->nilai('verify_tls', true));
            $this->panggilan++;
            if ($st === 0 || $st === 429 || $st >= 500) {
                if ($coba > $ulang) {
                    if ($st === 0) {
                        throw new AkademikGalat("Request ke $path tidak dibalas (" . mb_substr($isi, 0, 80) . "). Pastikan server berada di jaringan PNJ atau VPN.");
                    }
                    return ['status' => $st, 'json' => null];
                }
                usleep((int) ((float) $this->nilai('jeda_ulang', 2) * $coba * 1000000));
                continue;
            }
            $jeda = (int) $this->nilai('jeda_ms', 0);
            if ($jeda > 0) {
                usleep($jeda * 1000);
            }
            return ['status' => $st, 'json' => json_decode($isi, true)];
        }
    }
}
