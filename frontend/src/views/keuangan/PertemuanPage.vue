<script setup>
import { computed, ref, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { honorState, siapkanPeriode } from '../../stores/honor.js'
import { getAcademia } from '../../services/academia.js'
import { getDetailHonor } from '../../services/data.js'
import { tanggalPanjang } from '../../lib/format.js'
import PerhitunganMinggu from '../../components/PerhitunganMinggu.vue'
import { useBase } from '../../lib/useBase.js'
import { kembaliKe as balik } from '../../lib/kembali.js'

// Pertemuan dan pencocokan kelas dengan SISTER, untuk satu minggu (atau semua kelas bila minggu tidak dipilih).
// id kosong = milik dosen yang sedang login. Alamat: .../pertemuan?periode=...&minggu=N
const props = defineProps({ id: String, periode: String, minggu: String })
const router = useRouter()
const base = useBase()
const data = ref(null)
const hitungMinggu = ref(null)
const selesai = ref(false)
const galat = ref('')
const periodeAktif = computed(() => props.periode || honorState.periode)

async function muat() {
  galat.value = ''
  try {
    if (!props.periode) await siapkanPeriode()
    data.value = await getAcademia(props.id || null, periodeAktif.value)
    // Kelebihan SKS minggu ini: hasil hitung Integrasia (Academia tidak mengenal beban lebih)
    hitungMinggu.value = null
    if (props.minggu) {
      try { hitungMinggu.value = await getDetailHonor(props.id || null, periodeAktif.value, props.minggu) } catch { hitungMinggu.value = null }
    }
  } catch (e) {
    data.value = null
    galat.value = e.message
  }
  selesai.value = true
}
onMounted(muat)
watch(() => [props.id, periodeAktif.value, props.minggu], muat)

const mg = computed(() => (props.minggu ? (data.value?.minggu ?? []).find((m) => String(m.no) === String(props.minggu)) : null))
const norm = (x) => String(x ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '')
const kunci = (mk, kelas) => `${norm(mk)}|${norm(kelas)}`
const baris = computed(() => {
  const semua = data.value?.banding ?? []
  if (!mg.value) return semua
  const set = new Set(mg.value.kelas.map((k) => kunci(k.mk, k.kelas)))
  return semua.filter((b) => set.has(kunci(b.mk, b.kelas)))
})
const rentang = (m) => (m?.dari ? (m.dari === m.sampai ? tanggalPanjang(m.dari) : `${tanggalPanjang(m.dari)} – ${tanggalPanjang(m.sampai)}`) : '')
const LABEL = { cocok: 'Cocok', selisih: 'Berbeda', hanya_academia: 'Hanya di Academia', hanya_sister: 'Hanya di SISTER' }
const nilai = (v) => (v === null || v === undefined ? '–' : v)
// Beban lebih dihitung Integrasia dari SKS Academia (Academia sendiri tidak punya beban lebih), jadi tidak ada pembanding: hanya ditampilkan.
const lebihHitung = (b, i) => {
  if (hitungMinggu.value) {
    const k = hitungMinggu.value.kelas.find((x) => norm(x.mk) === norm(`${b.mk} (${b.kelas})`))
    return k ? [k.lebih100, k.lebih50, k.lebih0][i] : null
  }
  return b.lebih?.kita?.[i] ?? null
}
const kembaliKe = () => balik(router, { path: props.id ? `${base}/data-honor/${props.id}` : `${base}/rincian`, query: { periode: periodeAktif.value } })
const jumlahCocok = computed(() => baris.value.filter((b) => b.status === 'cocok').length)
const jumlahBeda = computed(() => baris.value.filter((b) => b.status === 'selisih').length)
const jumlahSepihak = computed(() => baris.value.filter((b) => b.status === 'hanya_academia' || b.status === 'hanya_sister').length)
const hanyaBeda = ref(false)
const urutStatus = { selisih: 0, hanya_academia: 1, hanya_sister: 1, cocok: 2 }
const tampil = computed(() => {
  const x = hanyaBeda.value ? baris.value.filter((b) => b.status !== 'cocok') : [...baris.value]
  return x.sort((p, q) => (urutStatus[p.status] ?? 3) - (urutStatus[q.status] ?? 3))
})
// SKS Academia dibandingkan sebagai bagian dosen ini (SKS kelas dibagi jumlah dosen), sama seperti SISTER mencatatnya.
const sksAkd = (b) => { const s = b.academia?.sks; const n = Number(b.info?.jml_dosen) || 1; return s === null || s === undefined ? null : Number((s / n).toFixed(2)) }
const beda = (a, b) => a !== null && a !== undefined && b !== null && b !== undefined && Math.abs(Number(a) - Number(b)) > 0.01
// Pertemuan yang jatuh pada minggu terpilih (atau semua minggu bila tidak memilih), satu baris per pertemuan.
const daftarPertemuan = computed(() => {
  const minggu = mg.value ? [mg.value] : (data.value?.minggu ?? [])
  const x = []
  for (const m of minggu) for (const k of m.kelas) for (const p of k.daftar ?? []) x.push({ ...p, mk: k.mk, kelas: k.kelas })
  return x.sort((p, q) => String(p.tanggal).localeCompare(String(q.tanggal)) || String(p.jam).localeCompare(String(q.jam)))
})
const APPROVAL = { 0: ['Belum disetujui', 'beda'], 1: ['Menunggu', 'info'], 2: ['Disetujui', 'ok'] }
const approval = (v) => APPROVAL[v] ?? [v ? `Approval ${v}` : '–', 'info']
</script>

<template>
  <p v-if="!selesai" class="panel">Memuat…</p>
  <p v-else-if="!data" class="panel" role="alert">{{ galat || 'Data per minggu belum diambil untuk periode ini. Kembali ke Rincian lalu pilih Ambil data.' }}</p>
  <template v-else>
    <div class="bar-atas"><button class="kembali" type="button" @click="kembaliKe">◂ Kembali</button></div>

    <h1 class="judul">{{ mg ? 'Rincian minggu' : 'Pertemuan' }}</h1>
    <p v-if="mg" class="sub">{{ rentang(mg) }}<template v-if="mg.kategori"> · {{ mg.kategori }}</template> · {{ periodeAktif }}</p>
    <p v-else class="sub">Semua minggu · {{ periodeAktif }}</p>

    <div class="kartu-ringkas">
      <div class="kr"><span>Kelas</span><strong>{{ baris.length }}</strong></div>
      <div class="kr ok"><span>Cocok</span><strong>{{ jumlahCocok }}</strong></div>
      <div class="kr" :class="{ beda: jumlahBeda }"><span>Angka berbeda</span><strong>{{ jumlahBeda }}</strong></div>
      <div class="kr" :class="{ beda: jumlahSepihak }"><span>Hanya di satu sumber</span><strong>{{ jumlahSepihak }}</strong></div>
      <div class="kr"><span>Pertemuan</span><strong>{{ daftarPertemuan.length }}</strong></div>
    </div>

    <PerhitunganMinggu v-if="hitungMinggu" :detail="hitungMinggu" />

    <section class="panel">
      <div class="bar">
        <div>
          <h2>Perbandingan Academia dan SISTER</h2>
          <p class="ket">Academia adalah dasar perhitungan honor. SISTER hanya pembanding: angka yang berbeda ditandai kuning.</p>
        </div>
        <label class="cek"><input v-model="hanyaBeda" type="checkbox" /> Hanya yang berbeda</label>
      </div>
      <div class="scroll-x">
        <table class="tbl">
          <thead>
            <tr>
              <th class="c">No</th><th>Kelas</th>
              <th class="c">SKS<div class="sub-lbl"><span>Academia</span><span>SISTER</span></div></th>
              <th class="c">Pertemuan rencana<div class="sub-lbl"><span>Academia</span><span>SISTER</span></div></th>
              <th class="c">Pertemuan terealisasi<div class="sub-lbl"><span>Academia</span><span>SISTER</span></div></th>
              <th class="c">Beban lebih (rekap Academia)<div class="sub-lbl"><span>100%</span><span>50%</span><span>0%</span></div></th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(b, i) in tampil" :key="i" :class="{ 'baris-beda': b.status !== 'cocok' }">
              <td class="c">{{ i + 1 }}</td>
              <td>
                <strong>{{ b.mk }}</strong> <span class="kls">{{ b.kelas }}</span>
                <div class="ket">{{ [b.info?.prodi, b.info?.jenis, b.info?.jml_dosen > 1 ? `${b.info.jml_dosen} dosen` : ''].filter(Boolean).join(' · ') }}</div>
              </td>
              <td class="c"><div class="pasang"><span :class="{ k: beda(sksAkd(b), b.sister?.sks) }">{{ nilai(sksAkd(b)) }}<small v-if="b.info?.jml_dosen > 1" class="bagi">{{ b.academia.sks }} ÷ {{ b.info.jml_dosen }}</small></span><span :class="{ k: beda(sksAkd(b), b.sister?.sks) }">{{ nilai(b.sister?.sks) }}</span></div></td>
              <td class="c"><div class="pasang"><span :class="{ k: beda(b.academia?.rencana, b.sister?.rencana) }">{{ nilai(b.academia?.rencana) }}</span><span :class="{ k: beda(b.academia?.rencana, b.sister?.rencana) }">{{ nilai(b.sister?.rencana) }}</span></div></td>
              <td class="c"><div class="pasang"><span :class="{ k: beda(b.academia?.realisasi, b.sister?.realisasi) }">{{ nilai(b.academia?.realisasi) }}</span><span :class="{ k: beda(b.academia?.realisasi, b.sister?.realisasi) }">{{ nilai(b.sister?.realisasi) }}</span></div></td>
              <td class="c">
                <div class="pasang">
                  <span v-for="n in [0, 1, 2]" :key="n" class="lb" :class="{ nol: !Number(lebihHitung(b, n)) }">{{ Number(lebihHitung(b, n)) ? lebihHitung(b, n) : '–' }}</span>
                </div>
              </td>
              <td>
                <span class="lencana" :class="b.status === 'cocok' ? 'ok' : 'beda'">{{ LABEL[b.status] }}</span>
                <div v-for="s in b.selisih" :key="s" class="ket">{{ s }}</div>
              </td>
            </tr>
            <tr v-if="!tampil.length"><td colspan="7" class="kosong">{{ hanyaBeda ? 'Tidak ada perbedaan: semua kelas cocok.' : 'Tidak ada kelas pada minggu ini.' }}</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="panel">
      <div class="bar"><div><h2>Daftar pertemuan</h2><p class="ket">Dari jadwal Academia. Status approval: 2 = disetujui, 0 = belum (arti pastinya menunggu konfirmasi TIK).</p></div></div>
      <div class="scroll-x">
        <table class="tbl">
          <thead><tr><th class="c">No</th><th>Tanggal</th><th>Jam</th><th>Ruang</th><th>Kelas</th><th>Metode</th><th>Status jadwal</th><th>Approval</th></tr></thead>
          <tbody>
            <tr v-for="(p, i) in daftarPertemuan" :key="i">
              <td class="c">{{ i + 1 }}</td><td>{{ tanggalPanjang(p.tanggal) }}</td><td>{{ p.jam || '–' }}</td><td>{{ p.ruang || '–' }}</td>
              <td>{{ p.mk }} <span class="kls">{{ p.kelas }}</span></td><td>{{ p.metode || '–' }}</td><td>{{ p.status || '–' }}</td>
              <td><span class="lencana" :class="approval(p.approval)[1]">{{ approval(p.approval)[0] }}</span></td>
            </tr>
            <tr v-if="!daftarPertemuan.length"><td colspan="8" class="kosong">Tidak ada pertemuan.</td></tr>
          </tbody>
        </table>
      </div>
    </section>
  </template>
</template>

<style scoped>
.bar-atas { margin-bottom: 12px; }
.kembali { background: #fff; color: var(--color-primary); border: 1px solid var(--color-primary); border-radius: 8px; padding: 8px 16px; font: inherit; text-decoration: none; cursor: pointer; }
.kembali:hover { background: #e3efed; }
.judul { font-size: 30px; font-weight: 700; margin: 8px 0 4px; }
.sub { color: #444; margin: 0 0 12px; font-size: 17px; }
.kartu-ringkas { display: flex; gap: 12px; flex-wrap: wrap; margin: 0 0 16px; }
.kr { background: #fff; border: 1px solid #a9bcb8; border-radius: 8px; padding: 8px 16px; display: grid; gap: 2px; min-width: 120px; }
.kr span { color: #4a5755; font-size: 14px; }
.kr strong { font-size: 22px; }
.kr.ok strong { color: #0a5928; }
.kr.beda { background: #fff6e0; border-color: #e0b34a; }
.kr.beda strong { color: #8a4b00; }
.panel + .panel { margin-top: 20px; }
.bar { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 8px; }
.bar h2 { font-size: 19px; margin: 0; }
.cek { display: flex; align-items: center; gap: 6px; font-size: 15px; }
.c { text-align: center; }
.ket { color: #555; font-size: 14px; }
.kls { display: inline-block; padding: 0 8px; border-radius: 6px; background: #e3efed; font-weight: 700; font-size: 14px; }
.sub-lbl { display: flex; justify-content: space-around; gap: 8px; font-size: 12px; font-weight: 500; color: #4a5755; margin-top: 2px; }
.pasang { display: flex; justify-content: space-around; gap: 8px; }
.pasang > span { min-width: 34px; padding: 1px 8px; border-radius: 6px; }
.pasang > span.k, .lb.k { background: #fdecc8; color: #8a4b00; font-weight: 700; }
.lb { display: inline-flex; flex-direction: column; align-items: center; }
.lb.nol { color: #888; }
.lb small { font-size: 11px; font-weight: 500; }
.bagi { display: block; font-size: 11px; font-weight: 500; color: #4a5755; }
.baris-beda { background: #fffaf0; }
.lencana { display: inline-block; padding: 3px 12px; border-radius: 999px; font-size: 14px; font-weight: 600; white-space: nowrap; }
.lencana.ok { background: #c8efd7; color: #0a5928; }
.lencana.beda { background: #fdecc8; color: #8a4b00; }
.lencana.info { background: #e3efed; color: #1d4d47; }
</style>
