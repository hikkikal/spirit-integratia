import { reactive } from 'vue'

// Pengganti window.confirm: dialog di dalam halaman, hasilnya Promise<boolean>.
// const ya = await tanya({ judul: 'Hitung ulang?', isi: '...', ya: 'Hitung ulang' })
// Untuk tindakan yang tidak bisa dibatalkan, beri `centang` (daftar pernyataan) dan `peringatan`: tombol Ya baru bisa diklik setelah SEMUA dicentang.
// const ya = await tanya({ judul: 'Verifikasi?', peringatan: 'Tidak dapat dibatalkan.', centang: ['Data sudah saya periksa'] })
export const dialog = reactive({ buka: false, judul: '', isi: '', ya: 'Ya', tidak: 'Batal', peringatan: '', centang: [], tercentang: [], _selesai: null })

export function tanya({ judul, isi = '', ya = 'Ya', tidak = 'Batal', peringatan = '', centang = [] }) {
  return new Promise((selesai) => {
    Object.assign(dialog, { buka: true, judul, isi, ya, tidak, peringatan, centang, tercentang: centang.map(() => false), _selesai: selesai })
  })
}
export function jawab(hasil) {
  // tanpa semua centang, "Ya" tidak boleh lolos walau dipicu dengan cara lain (mis. Enter)
  if (hasil && dialog.tercentang.some((x) => !x)) return
  dialog.buka = false
  const s = dialog._selesai
  dialog._selesai = null
  s?.(hasil)
}
