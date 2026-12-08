<?php

// Open API PNJ (Personalia, Academia, AcademiaV2). Dipanggil dengan access token SSO milik pengguna yang menekan tombol sinkronisasi
// (scope publicacademia.read dan publicpersonalia.read, diminta saat login; lihat OIDC_SCOPES). Tidak ada token tetap atau rahasia klien di sini.
// Hanya bisa dijangkau dari jaringan PNJ.
return [
    'url' => rtrim((string) env('PNJ_API_URL', 'https://dev-api.pnj.ac.id'), '/'),

    'timeout' => (int) env('ACADEMIA_TIMEOUT', 30),         // detik per request
    'ulang' => (int) env('ACADEMIA_ULANG', 3),              // percobaan ulang untuk 429, 5xx, atau tidak ada balasan
    'jeda_ulang' => (float) env('ACADEMIA_JEDA_ULANG', 2),
    'jeda_ms' => (int) env('ACADEMIA_JEDA_MS', 100),        // jeda antar request supaya Open API tidak terbebani

    // Token SSO tidak boleh dipakai setelah sisa umurnya kurang dari ini (detik) saat sinkronisasi dimulai.
    'sisa_token_minimal' => (int) env('ACADEMIA_SISA_TOKEN', 600),

    // Jangan dimatikan di produksi.
    'verify_tls' => filter_var(env('ACADEMIA_VERIFY_TLS', true), FILTER_VALIDATE_BOOLEAN),
];
