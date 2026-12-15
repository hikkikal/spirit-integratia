import { reactive } from 'vue'

// Pengganti window.confirm: dialog di dalam halaman, hasilnya Promise<boolean>.
// const ya = await tanya({ judul: 'Hitung ulang?', isi: '...', ya: 'Hitung ulang' })
// Untuk tindakan yang tidak bisa dibatalkan, beri `centang` (daftar pernyataan) dan `peringatan`: tombol Ya baru bisa diklik setelah SEMUA dicentang.
// const ya = await tanya({ judul: 'Verifikasi?', peringatan: 'Tidak dapat dibatalkan.', centang: ['Data sudah saya periksa'] })
// Dengan `alasan` (label kolom), pengguna wajib menulis alasan (min. 5 karakter) dan hasilnya berupa teks alasan itu, bukan true.
export const dialog = reactive({ buka: false, judul: '', isi: '', ya: 'Ya', tidak: 'Batal', peringatan: '', centang: [], tercentang: [], alasan: '', teksAlasan: '', _selesai: null })

export function tanya({ judul, isi = '', ya = 'Ya', tidak = 'Batal', peringatan = '', centang = [], alasan = '' }) {
  return new Promise((selesai) => {
    Object.assign(dialog, { buka: true, judul, isi, ya, tidak, peringatan, centang, tercentang: centang.map(() => false), alasan, teksAlasan: '', _selesai: selesai })
  })
}
export function jawab(hasil) {
  // tanpa semua centang, "Ya" tidak boleh lolos walau dipicu dengan cara lain (mis. Enter)
  if (hasil && dialog.tercentang.some((x) => !x)) return
  if (hasil && dialog.alasan && dialog.teksAlasan.trim().length < 5) return
  dialog.buka = false
  const s = dialog._selesai
  dialog._selesai = null
  s?.(hasil && dialog.alasan ? dialog.teksAlasan.trim() : hasil)
}
