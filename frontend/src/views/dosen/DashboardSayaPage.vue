<script setup>
import { computed, ref, watch, onMounted } from 'vue'
import { getProfilSaya, getRiwayat, getKelasSaya, honorDariRiwayat, TARIF_REGULER } from '../../services/data.js'
import { rupiah } from '../../lib/format.js'
import StatusBadge from '../../components/StatusBadge.vue'

const profil = ref(null)
const riwayat = ref([])
const periode = ref('')
const kelas = ref([])
const galat = ref('')
const selesai = ref(false)
const data = computed(() => riwayat.value.find((r) => r.periode === periode.value))
const hon = computed(() => honorDariRiwayat(data.value))
async function muatKelas() {
  if (!periode.value) return
  try { kelas.value = (await getKelasSaya(periode.value)).kelas } catch (e) { galat.value = e.message }
}
onMounted(async () => {
  try {
    ;[profil.value, riwayat.value] = await Promise.all([getProfilSaya(), getRiwayat()])
    periode.value = riwayat.value[0]?.periode ?? ''
    await muatKelas()
  } catch (e) {
    galat.value = e.message
  }
  selesai.value = true
})
watch(periode, muatKelas)
const sksKelas = computed(() => kelas.value.reduce((a, k) => a + k.sks, 0))
</script>

<template>
  <p v-if="!selesai" class="kosong">Memuat…</p>
  <p v-else-if="!data" class="kosong" role="alert">{{ galat || 'Belum ada data honor untuk akun ini.' }}</p>
  <template v-else>
  <h1 class="page-title">Halo, {{ profil.nama }}</h1>
  <p class="page-sub">{{ profil.jabatan }} · {{ periode }} · Sumber: LKD versi 1</p>

  <div class="bar">
    <label class="field-sel">
      <span>Periode</span>
      <select v-model="periode">
        <option v-for="r in riwayat" :key="r.periode">{{ r.periode }}</option>
      </select>
    </label>
    <span class="status-honor">
      <span class="status-honor__lbl">Status honor pengajaran</span>
      <StatusBadge :status="data.status" />
    </span>
  </div>

  <section class="grid cards">
    <div class="stat"><div class="stat__lbl">SKS wajib</div><div class="stat__val">{{ data.sksWajib }}</div></div>
    <div class="stat"><div class="stat__lbl">SKS terlaksana</div><div class="stat__val">{{ data.terlaksana }}</div></div>
    <div class="stat">
      <div class="stat__lbl">SKS lebih</div><div class="stat__val">{{ data.lebih }}</div>
      <div class="stat__sub">{{ data.terlaksana }} − {{ data.sksWajib }}</div>
    </div>
    <div class="stat">
      <div class="stat__lbl">Honor bruto</div><div class="stat__val">{{ rupiah(hon.bruto) }}</div>
      <div class="stat__sub">Tarif reguler {{ rupiah(TARIF_REGULER) }}/SKS</div>
    </div>
  </section>

  <section class="panel block">
    <h2>Perhitungan honor</h2>
    <div class="scroll-x">
      <table class="tbl tbl--line">
        <thead><tr><th>Komponen</th><th>SKS</th><th>Tarif</th><th>Honor</th></tr></thead>
        <tbody>
          <tr><td>{{ hon.sks100 }} SKS pertama (100%)</td><td>{{ hon.sks100 }}</td><td>{{ rupiah(TARIF_REGULER) }}</td><td>{{ rupiah(hon.sks100 * TARIF_REGULER) }}</td></tr>
          <tr><td>{{ hon.sks50 }} SKS berikutnya (50%)</td><td>{{ hon.sks50 }}</td><td>{{ rupiah(TARIF_REGULER / 2) }}</td><td>{{ rupiah(hon.sks50 * TARIF_REGULER / 2) }}</td></tr>
          <tr><td>{{ hon.sks0 }} SKS sisa (tidak dibayar)</td><td>{{ hon.sks0 }}</td><td>–</td><td>Rp0</td></tr>
          <tr class="tot"><td>Total</td><td>{{ data.lebih }}</td><td></td><td>{{ rupiah(hon.bruto) }}</td></tr>
        </tbody>
      </table>
    </div>
  </section>

  <section class="panel block">
    <h2>Rincian kelas ({{ sksKelas || data.terlaksana }} SKS)</h2>
    <p v-if="!kelas.length" class="kosong">Rincian kelas periode ini belum tersedia.</p>
    <div v-else class="scroll-x">
      <table class="tbl tbl--line">
        <thead><tr><th>Mata kuliah</th><th>Kelas</th><th>Prodi</th><th>SKS</th><th>Sumber (LKD)</th></tr></thead>
        <tbody>
          <tr v-for="k in kelas" :key="k.mk">
            <td>{{ k.mk }}</td><td>{{ k.kelas }}</td><td>{{ k.prodi }}</td><td>{{ k.sks }}</td><td>{{ k.sumber }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
  </template>
</template>

<style scoped>
.status-honor { display: inline-flex; align-items: center; gap: 10px; font-size: 16px; }
.status-honor__lbl { color: #3a4a47; }
.bar { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 16px; flex-wrap: wrap; gap: 12px; }
.cards { grid-template-columns: repeat(4, 1fr); margin-bottom: 16px; }
.block { margin-bottom: 16px; }
.tot td { font-weight: 700; }
.kosong { color: #4a5755; }
@media (max-width: 900px) { .cards { grid-template-columns: repeat(2, 1fr); } }
</style>
