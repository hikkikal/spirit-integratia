<script setup>
import { computed } from 'vue'
import { rupiah } from '../lib/format.js'

// Perhitungan honor satu minggu (hasil getDetailHonor dengan parameter minggu), untuk dipasang di halaman Rincian Minggu.
const props = defineProps({ detail: { type: Object, required: true } })
const baris = computed(() => props.detail.kelas ?? [])
const jumlah = (f) => baris.value.reduce((a, k) => a + k[f], 0)
const total = computed(() => ({
  wajib: jumlah('wajib'), lebih100: jumlah('lebih100'), lebih50: jumlah('lebih50'), lebih0: jumlah('lebih0'),
  subtotal: jumlah('subtotal'), pajak: jumlah('pajak'), honor: jumlah('honor'),
}))
const pecah = (n) => Number(Number(n).toFixed(2)).toLocaleString('id-ID')
const sksTerlaksana = computed(() => props.detail.sksTerlaksana ?? (total.value.wajib + total.value.lebih100 + total.value.lebih50 + total.value.lebih0))
const tarifKelas = (k) => k.tarif ?? (/^reguler/i.test(k.jenis) ? props.detail.tarifReguler : props.detail.tarifKerjaSama)
const setengah = (t) => (Number.isInteger(t / 2) ? rupiah(t / 2) : `${rupiah(t)} × 50%`)
const rumus = (k) => {
  const t = tarifKelas(k)
  const bagian = []
  if (k.lebih100 > 0) bagian.push(`${pecah(k.lebih100)} × ${rupiah(t)}`)
  if (k.lebih50 > 0) bagian.push(`${pecah(k.lebih50)} × ${setengah(t)}`)
  return bagian.length ? bagian.join(' + ') : '-'
}
const ketTautan = computed(() => { const c = String(props.detail.catatan ?? ''); const i = c.indexOf('kelas tidak cocok'); return i >= 0 ? c.slice(i) : '' })
const persenPajak = (k) => (k.subtotal ? pecah((k.pajak / k.subtotal) * 100) + '%' : '')
</script>

<template>
  <section class="panel">
    <div class="bar">
      <div>
        <h2>Perhitungan honor minggu ini</h2>
        <p class="ket">Angka diambil langsung dari rekap penghasilan Academia, tanpa dihitung ulang oleh Integrasia. Rekap Academia hanya memuat total per kelompok tarif, jadi tiap kelas ditautkan ke kelompoknya lewat tarif Personalia dan jatah 100% / 50% / 0% / wajib kelompok itu dibagikan ke kelas-kelasnya (100% dulu, lalu 50%, 0%, wajib). Bila SKS kelas tidak cocok dengan rekap, rincian tampil per kelompok tarif.</p>
      </div>
    </div>
    <div class="ringkas">
      <div class="rk"><span>SKS wajib</span><strong>{{ detail.sksWajib }}</strong></div>
      <div class="rk"><span>SKS lebih</span><strong>{{ detail.sksLebih }}</strong></div>
      <div class="rk"><span>SKS terlaksana</span><strong>{{ pecah(sksTerlaksana) }}</strong></div>
      <div class="rk utama"><span>Honor neto</span><strong>{{ rupiah(total.honor) }}</strong></div>
    </div>
    <div class="scroll-x">
      <table class="tbl tbl--line">
        <thead>
          <tr>
            <th class="c">No</th><th>Kelas</th><th>Program studi</th><th>Jenis kelas</th>
            <th class="c">SKS wajib<br />(100%)</th><th class="c">SKS lebih<br />(100%)</th><th class="c">SKS lebih<br />(50%)</th><th class="c">SKS lebih<br />(0%)</th>
            <th class="c">Tarif<br />per SKS</th><th>Perhitungan bruto</th><th class="c">Subtotal<br />honor bruto</th><th class="c">Pajak</th><th class="c">Honor</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(k, i) in baris" :key="k.mk">
            <td class="c">{{ i + 1 }}</td><td>{{ k.mk }}</td><td>{{ k.prodi || '–' }}</td><td>{{ k.jenis }}</td>
            <td class="c">{{ k.wajib }}</td>
            <td class="c"><span class="sks-badge" :class="{ 'sks-badge--nol': !Number(k.lebih100) }">{{ k.lebih100 }}</span></td>
            <td class="c"><span class="sks-badge" :class="{ 'sks-badge--nol': !Number(k.lebih50) }">{{ k.lebih50 }}</span></td>
            <td class="c"><span class="sks-badge" :class="{ 'sks-badge--nol': !Number(k.lebih0) }">{{ k.lebih0 }}</span></td>
            <td class="c">{{ rupiah(tarifKelas(k)) }}</td><td class="rumus-sel">{{ rumus(k) }}</td>
            <td class="c">{{ rupiah(k.subtotal) }}</td>
            <td class="c">{{ rupiah(k.pajak) }}<br /><small v-if="k.subtotal">{{ persenPajak(k) }}</small></td><td class="c">{{ rupiah(k.honor) }}</td>
          </tr>
          <tr v-if="!baris.length"><td colspan="13" class="kosong">Tidak ada kelas pada minggu ini.</td></tr>
        </tbody>
        <tfoot>
          <tr>
            <td></td><td colspan="3">Total minggu ini</td>
            <td class="c">{{ total.wajib }}</td>
            <td class="c"><span class="sks-badge" :class="{ 'sks-badge--nol': !Number(total.lebih100) }">{{ total.lebih100 }}</span></td>
            <td class="c"><span class="sks-badge" :class="{ 'sks-badge--nol': !Number(total.lebih50) }">{{ total.lebih50 }}</span></td>
            <td class="c"><span class="sks-badge" :class="{ 'sks-badge--nol': !Number(total.lebih0) }">{{ total.lebih0 }}</span></td>
            <td></td><td></td>
            <td class="c">{{ rupiah(total.subtotal) }}</td><td class="c">{{ rupiah(total.pajak) }}</td><td class="c">{{ rupiah(total.honor) }}</td>
          </tr>
        </tfoot>
      </table>
    </div>
    <p v-if="ketTautan" class="ket" style="color:#92400e"><b>Kelas belum bisa dirinci:</b> {{ ketTautan }}</p>
    <p class="ket">Sumber: rekap penghasilan Academia. Honor = SKS lebih × tarif per SKS (50% dihitung setengah tarif); pajak dan honor neto sesuai rekap.</p>
  </section>
</template>

<style scoped>
.bar { margin-bottom: 8px; }
.bar h2 { font-size: 19px; margin: 0; }
.ket { color: #555; font-size: 14px; }
.ringkas { display: flex; gap: 12px; flex-wrap: wrap; margin: 0 0 12px; }
.rk { background: #fff; border: 1px solid #a9bcb8; border-radius: 8px; padding: 8px 16px; display: grid; gap: 2px; min-width: 120px; }
.rk span { color: #4a5755; font-size: 14px; }
.rk strong { font-size: 20px; }
.rk.utama { background: #e3efed; }
.c { text-align: center; }
.tbl tfoot td { border-bottom: 0; border-top: 2px solid #000; padding-top: 14px; }
.rumus-sel { white-space: nowrap; }
.tbl small { color: #3f4c4a; font-size: 14px; }
.kosong { color: #4a5755; text-align: center; }
</style>
