<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Menitipkan access token SSO pengguna ke proses sinkronisasi latar belakang (proses PHP terpisah, tanpa sesi).
 * Token dienkripsi, hanya berlaku untuk satu sinkronisasi (kunci = id sinkron), dibaca sekali, lalu dihapus. Tidak pernah masuk log atau argumen proses.
 */
final class TokenSso
{
    private const TTL = 6 * 3600;

    private static function kunci(string $idSinkron): string
    {
        return 'sso_token.' . $idSinkron;
    }

    public static function titip(string $idSinkron, string $token, int $kedaluwarsa): void
    {
        Cache::put(self::kunci($idSinkron), Crypt::encryptString(json_encode(['t' => $token, 'e' => $kedaluwarsa])), self::TTL);
    }

    /** @return array{token:string,exp:int}|null */
    public static function ambil(string $idSinkron): ?array
    {
        $x = Cache::pull(self::kunci($idSinkron));
        if (! is_string($x)) {
            return null;
        }
        try {
            $d = json_decode(Crypt::decryptString($x), true);
        } catch (\Throwable $e) {
            return null;
        }
        return is_array($d) && is_string($d['t'] ?? null) && $d['t'] !== '' ? ['token' => $d['t'], 'exp' => (int) ($d['e'] ?? 0)] : null;
    }
}
