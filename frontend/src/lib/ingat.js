import { watch } from 'vue'

// Keadaan halaman daftar (kata kunci, filter, urutan, nomor halaman) diingat selama aplikasi terbuka, supaya tombol Kembali
// dari halaman detail membawa pengguna ke daftar yang sama, bukan ke halaman 1 tanpa filter. Hilang saat browser di-refresh atau logout.
const MEMORI = {}

export const lupakanKeadaan = () => { for (const k of Object.keys(MEMORI)) delete MEMORI[k] }
export const bacaKeadaan = (kunci) => MEMORI[kunci] ?? null
export const tulisKeadaan = (kunci, nilai) => { MEMORI[kunci] = nilai }

// peta: { nama: ref }. Mengisi ref dari ingatan lalu menyimpan setiap perubahan.
export function ingat(kunci, peta) {
  const s = MEMORI[kunci]
  if (s) for (const n of Object.keys(peta)) if (n in s) peta[n].value = JSON.parse(JSON.stringify(s[n]))
  watch(
    () => Object.keys(peta).map((n) => peta[n].value),
    () => { MEMORI[kunci] = Object.fromEntries(Object.keys(peta).map((n) => [n, JSON.parse(JSON.stringify(peta[n].value))])) },
    { deep: true },
  )
}
