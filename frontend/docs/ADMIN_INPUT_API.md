# Kontrak API Admin Input

> Daftar rute lengkap dan terbaru ada di [`docs/API.md`](../../docs/API.md) (bagian 6). Frontend: `src/services/admin.js`. Backend: `AdminInputController`. Semua rute di bawah `/api`, memakai sesi Sanctum yang sama, dibatasi `peran:admin` (peran Admin Input di frontend). Respons dibungkus `{ "data": ... }`; galat `{ "message": "..." }`.

## Sinkronisasi

| Metode & rute | Fungsi |
|---|---|
| `GET /admin/sinkron/koneksi` | Status koneksi SISTER, id sinkron yang sedang berjalan, dan status sesi SSO (`via`, `sisaDetik`, `cukup`, `minimalDetik`) |
| `GET /admin/sinkron` | Riwayat sinkronisasi (terbaru dulu) |
| `POST /admin/sinkron` | Mulai sinkronisasi penuh `{ periode? }` memakai token SSO pengguna; berjalan di proses terpisah, jawabannya `{id}`. 409 bila sudah ada yang berjalan; 403 bila login bukan lewat SSO |
| `GET /admin/sinkron/{id}/status` | Kemajuan (dipolling): `status` (`berjalan`/`berhasil`/`gagal`), `persen`, dan `langkah` berisi **7 elemen** (Personalia, Academia, empat langkah SISTER, hitung honor) berstatus `selesai`/`berjalan`/`menunggu`/`gagal` |
| `GET /admin/sinkron/{id}/baris` | Baris log proses untuk panel log (maks. 400 baris terakhir, `[{waktu, pesan, tingkat}]`) |
| `GET /admin/sinkron/{id}` | Log rinci 22 endpoint: nomor, nama, path, status (`berhasil`/`gagal`/`dilewati`), detik, rekord, keterangan |

Urutan 22 endpoint (nomor tampil di log): Personalia 1–4 (jurusan & prodi, tarif, jabstruk, pegawai), Academia 5–9 (distribusi SKS, kelas, rencana jadwal, kalender, rekap penghasilan), SISTER 10–21, hitung honor 22. Nomor di tabel `sinkronisasi_endpoint` memakai penomoran internal lama (lihat `SinkronLog::URUTAN`). Tabel: `sinkronisasi`, `sinkronisasi_endpoint`, `sinkronisasi_atribut`. Endpoint yang gagal setelah beberapa percobaan dicatat `gagal`; endpoint yang tidak diperlukan dicatat `dilewati`.

## Master tarif

Tarif pengajaran kini bersumber dari Personalia (`tarif_honor_personalia`) dan **hanya-baca** di UI: `GET /admin/tarif`. Rute `POST /admin/tarif` dan `PUT /admin/tarif/{id}` masih terdaftar di backend tetapi tidak dipakai. Tarif non-pengajaran SBM 23/2026: `GET /admin/tarif-np` dan `PUT /admin/tarif-np/{kode}` (`tarif_iii <= tarif_iv`, perubahan dicatat di `log_aktivitas`).

## Dokumen Perdir
`GET /admin/perdir` -> `[{id, nomor, judul, tanggal:'YYYY-MM-DD', berkas:'nama.pdf', berlaku:bool}]`
`POST /admin/perdir` (multipart: `nomor`, `judul`, `tanggal`, `berkas` PDF maks 20 MB; nomor unik) -> baris tersimpan.
`PATCH /admin/perdir/{id}` `{berlaku: bool}`; `DELETE /admin/perdir/{id}` (204).
Server memeriksa tipe MIME PDF sebenarnya (bukan hanya ekstensi) dan menyimpan berkas di luar `public/` (`storage/app/perdir`, nama acak). Dokumen yang dipakai tarif tidak bisa dihapus (409). PHP perlu `upload_max_filesize=20M` dan `post_max_size=25M`.

## Catatan
- `tanggal` pada Perdir = "Berlaku Mulai" di form dan "Tanggal Penetapan" di tabel (Figma memakai dua istilah; perlu konfirmasi).
- Mode tiruan (`VITE_USE_MOCK=true`): Shift + klik "Sinkronisasi Data" mensimulasikan kegagalan.
