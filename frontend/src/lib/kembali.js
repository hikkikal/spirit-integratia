// Tombol Kembali: bila halaman ini dibuka dari halaman lain di aplikasi, kembali ke alamat persis sebelumnya
// (termasuk filter di alamat, mis. ?cek=p_tarif dari dashboard). Dibuka langsung lewat alamat: pakai alamat cadangan.
export function kembaliKe(router, cadangan) {
  if (typeof window !== 'undefined' && window.history.state && window.history.state.back) router.back()
  else router.push(cadangan)
}
