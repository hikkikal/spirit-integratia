# Kontrak frontend ↔ backend (arsip)

> **Dokumen ini sudah digantikan.** Versi awalnya menjelaskan login CAS 3 dan rute `/api/keuangan/...` yang tidak lagi ada. Kontrak yang berlaku ada di [`docs/API.md`](../../docs/API.md). Ringkasan alur login saat ini:

## Alur login SSO (OIDC Authorization Code + PKCE)

```
Vue  ──POST /api/auth/sso/mulai──────────────► Laravel   (membuat state + PKCE, mengembalikan URL otorisasi)
Vue  ──redirect browser──► SSO PNJ (CAS OIDC), pengguna login
SSO  ──redirect──► {FRONTEND}/auth/callback?code=...&state=...
Vue  ──POST /api/auth/sso/callback {code, state}──► Laravel
Laravel: menukar code (server ke server), mengikat identitas permanen `sso_sub`, mencari akun di tabel `users`,
         membuat sesi Sanctum dan menyimpan access token SSO di sesi (dipakai untuk Open API PNJ)
Vue  ──GET /api/me──► { data: { nip, name, role, roles } } ──► arahkan ke dashboard sesuai peran aktif
```

Aturan yang dijaga backend:
- Peran berasal dari tabel `users`/`user_roles` milik Integrasia, bukan dari SSO. Akun SSO yang belum terdaftar ditolak.
- Peran aktif divalidasi di server pada setiap rute (`PeranAktif`); pembatasan di frontend hanya kenyamanan.
- `POST /api/role` hanya menerima peran yang benar-benar dimiliki pengguna.
- Cookie sesi Sanctum stateful (`HttpOnly`); permintaan mutasi memerlukan `X-XSRF-TOKEN`. CORS hanya untuk domain frontend dengan `supports_credentials=true`.
- Token SSO dipakai untuk memanggil Open API Personalia/Academia saat sinkronisasi; sinkronisasi ditolak bila sisa umur token kurang dari `ACADEMIA_SISA_TOKEN` detik.
- Honor dihitung di backend; frontend hanya menampilkan.
