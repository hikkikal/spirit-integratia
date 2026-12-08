<script setup>
import { computed, onMounted, ref } from 'vue'
import { getTarif } from '../../services/admin.js'
import { rupiah, tanggalPanjang, hariIni } from '../../lib/format.js'
import TarifNonPengajaranPanel from '../../components/TarifNonPengajaranPanel.vue'

// Master Tarif: HANYA LIHAT. Tarif honor SKS datang dari Personalia (/personalia/public/ref/tarif-honor) lewat tombol Sinkronisasi Data;
// perubahan tarif dilakukan di Personalia, bukan di sini.
const daftar = ref([])
const muat = ref(true)
const galat = ref('')
const cari = ref('')
const filterJenis = ref('')
const filterJabatan = ref('')
const tampil = ref(50)

async function ambil() {
  muat.value = true
  try {
    daftar.value = await getTarif()
  } catch (e) {
    galat.value = e.message
  }
  muat.value = false
}
onMounted(ambil)

const aktif = (t) => !t.sampai || t.sampai >= hariIni()
const jenisOpsi = computed(() => [...new Set(daftar.value.map((t) => t.jenis))].sort())
const jabatanOpsi = computed(() => [...new Set(daftar.value.map((t) => t.jabatan))].sort())
const hasil = computed(() => {
  const q = cari.value.trim().toLowerCase()
  return daftar.value.filter(
    (t) =>
      (!q || `${t.jenis} ${t.kelas} ${t.jabatan}`.toLowerCase().includes(q)) &&
      (!filterJenis.value || t.jenis === filterJenis.value) &&
      (!filterJabatan.value || t.jabatan === filterJabatan.value),
  )
})
const jumlahMitra = computed(() => new Set(daftar.value.map((t) => t.kelas).filter((k) => k !== '-')).size)
const jumlahAktif = computed(() => daftar.value.filter(aktif).length)
</script>

<template>
  <div class="head">
    <div>
      <h1 class="page-title">Master Tarif SKS</h1>
      <p class="page-sub">Tarif honor per SKS menurut jenis kelas dan jabatan/golongan. Sumber: Personalia (hanya dilihat; diubah di Personalia lalu disinkronkan).</p>
    </div>
    <div class="filter">
      <label class="fld"><span>Cari Master Tarif</span><input v-model="cari" type="search" placeholder="Jenis/jabatan" /></label>
      <label class="fld"><span>Jenis Tarif</span>
        <select v-model="filterJenis"><option value="">Semua Jenis</option><option v-for="j in jenisOpsi" :key="j">{{ j }}</option></select>
      </label>
      <label class="fld"><span>Jabatan/Golongan</span>
        <select v-model="filterJabatan"><option value="">Semua jabatan</option><option v-for="j in jabatanOpsi" :key="j">{{ j }}</option></select>
      </label>
    </div>
  </div>

  <section class="kartu3">
    <div class="stat"><div class="stat__lbl">Total Tarif</div><div class="stat__val">{{ daftar.length }}</div><div class="stat__sub">{{ jumlahAktif }} masih berlaku</div></div>
    <div class="stat"><div class="stat__lbl">Jenis Kelas</div><div class="stat__val">{{ jenisOpsi.length }}</div><div class="stat__sub">Menurut Personalia</div></div>
    <div class="stat"><div class="stat__lbl">PT / Mitra</div><div class="stat__val">{{ jumlahMitra }}</div><div class="stat__sub">Pada tarif kerja sama</div></div>
  </section>

  <p v-if="galat" class="galat" role="alert">{{ galat }}</p>
  <section class="panel">
    <div class="scroll-x scroll-box">
      <table class="tbl tbl--line">
        <thead><tr><th>Jenis Kelas</th><th>PT / Mitra</th><th>Jabatan / Golongan</th><th class="r">Honor</th><th>Berlaku s.d.</th><th>Status</th></tr></thead>
        <tbody>
          <tr v-if="muat"><td colspan="6" class="kosong">Memuat…</td></tr>
          <tr v-else-if="!hasil.length"><td colspan="6" class="kosong">Tidak ada tarif yang cocok.</td></tr>
          <tr v-for="t in hasil.slice(0, tampil)" :key="t.id">
            <td>{{ t.jenis }}</td><td>{{ t.kelas }}</td><td>{{ t.jabatan }}</td>
            <td class="r">{{ rupiah(t.honor) }}</td>
            <td class="tgl"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3" fill="none" stroke="currentColor" stroke-width="1.8" /><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /></svg>{{ t.sampai ? tanggalPanjang(t.sampai) : 'Tanpa batas' }}</td>
            <td><span class="st" :class="aktif(t) ? 'st--on' : 'st--off'">{{ aktif(t) ? 'AKTIF' : 'KEDALUWARSA' }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-if="hasil.length > tampil" class="lagi">Menampilkan {{ tampil }} dari {{ hasil.length }} tarif. <button class="btn btn--ghost" type="button" @click="tampil += 100">Tampilkan lebih banyak</button></p>
  </section>

  <TarifNonPengajaranPanel />

</template>

<style scoped>
.head { display: flex; justify-content: space-between; gap: 16px 24px; flex-wrap: wrap; align-items: flex-end; margin-bottom: 8px; }
.head .page-sub { margin-bottom: 8px; }
.filter { display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end; }
.filter .fld input, .filter .fld select { border: 0; background: #e4ecea; border-radius: 4px; min-width: 190px; }
.tambah { background: #0d8177; padding: 11px 22px; }
.kartu3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin: 18px 0; }
.stat__val { font-size: 28px; }
.galat { color: var(--color-error); }
.r { text-align: right; }
.c { text-align: center; }
.kosong { text-align: center; color: #4a5755; }
.tgl { white-space: nowrap; }
.tgl svg { width: 22px; height: 22px; vertical-align: -6px; margin-right: 8px; }
.st { font-size: 15px; letter-spacing: .02em; }
.st--on { color: #0d8177; }
.st--off { color: #b42318; }
.ikon { width: 34px; height: 34px; border: 1px solid #0d8177; border-radius: 6px; background: #fff; color: #000; cursor: pointer; display: inline-grid; place-items: center; }
.ikon:hover { background: #e6f2f0; }
.ikon svg { width: 20px; height: 20px; }
.form { display: grid; gap: 18px; }
.dua { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
.seg { display: grid; grid-template-columns: 1fr 1fr; border: 1px solid #0d8177; border-radius: 6px; overflow: hidden; }
.seg button { font: inherit; border: 0; background: #fff; color: #0d8177; padding: 10px; cursor: pointer; }
.seg button.on { background: #0d8177; color: #fff; }
.aksi { display: flex; justify-content: flex-end; gap: 14px; margin-top: 8px; }
.aksi .btn { padding: 9px 28px; border-radius: 6px; }
@media (max-width: 900px) { .kartu3 { grid-template-columns: 1fr; } }
@media (max-width: 560px) { .dua { grid-template-columns: 1fr; } }
</style>
