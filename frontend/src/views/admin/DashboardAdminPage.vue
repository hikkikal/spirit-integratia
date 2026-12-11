<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { getKoneksi, getRiwayatSinkron, mulaiSinkron, cekSinkron, getBarisSinkron } from '../../services/admin.js'
import { logout } from '../../services/auth.js'
import { tanya } from '../../lib/konfirmasi.js'
import { setUser } from '../../stores/auth.js'
import { useBase } from '../../lib/useBase.js'
import { honorState, siapkanPeriode } from '../../stores/honor.js'

// Pilihan periode untuk sinkronisasi. Kosong = otomatis (periode terbaru yang belum terkunci).
const periodeSinkron = ref('')
onMounted(() => { siapkanPeriode().catch(() => {}) })

const base = useBase()

// Tujuh langkah, sesuai urutan kerja di server: Personalia (pegawai, tarif, jurusan), Academia (distribusi SKS, jadwal, pembayaran),
// empat langkah SISTER (validasi beban lebih), lalu hitung honor.
const LANGKAH = [
  { judul: 'Mengambil data pegawai, tarif & DT/DS dari Personalia', ket: 'Dosen, jafung, golongan, referensi jabatan struktural, tarif honor, serta jurusan/prodi Academia', tag: 'Personalia', warna: 'oranye' },
  { judul: 'Mengambil distribusi SKS, jadwal & pembayaran dari Academia', ket: 'Distribusi SKS dosen, kelas kuliah, rencana pertemuan, dan rekap penghasilan', tag: 'Academia', warna: 'ungu' },
  { judul: 'Mengirim request data ke SISTER melalui API', ket: 'Sistem mengirim permintaan data beban kerja dosen', tag: 'Integrasia', warna: 'hijau' },
  { judul: 'SISTER menerima dan memproses request', ket: 'Menerima dan menyiapkan data', tag: 'SISTER', warna: 'biru' },
  { judul: 'Menerima validasi beban lebih dari SISTER', ket: 'BKD pengajaran, BKD akhir, pengajaran sebagai pembanding, serta kelebihan non-pengajaran', tag: 'Integrasia', warna: 'hijau' },
  { judul: 'Menyimpan hasil sinkronisasi', ket: 'Data ditambahkan ke database Integrasia', tag: 'Database', warna: 'abu' },
  { judul: 'Menghitung honor otomatis', ket: 'Honor per minggu (tarif Personalia) dan non-pengajaran semua dosen dihitung dari data terbaru', tag: 'Integrasia', warna: 'hijau' },
]
const NAMA_STATUS = { menunggu: 'Menunggu', berjalan: 'Berjalan…', selesai: 'Selesai', gagal: 'Gagal', dilewati: 'Dilewati' }

const koneksi = ref(null)
const riwayat = ref([])
const galat = ref('')
const status = ref('siap') // siap | berjalan | berhasil | gagal
const persen = ref(0)
// Panel log di bawah progress bar: catatan proses dari server (Endpoint x/22, waktu terpakai, perkiraan sisa).
const barisLog = ref([])
const kotakLog = ref(null)
const galatLog = ref('')
async function muatBaris(id) {
  try {
    const b = await getBarisSinkron(id)
    if (idDipantau !== null && idDipantau !== id) return
    const dekatDasar = !kotakLog.value || kotakLog.value.scrollHeight - kotakLog.value.scrollTop - kotakLog.value.clientHeight < 60
    barisLog.value = b
    galatLog.value = ''
    if (dekatDasar) {
      await nextTick()
      if (kotakLog.value) kotakLog.value.scrollTop = kotakLog.value.scrollHeight
    }
  } catch (e) {
    // log hanya pelengkap: gagal dibaca tidak mengganggu pemantauan, tetapi alasannya ditampilkan di panel
    galatLog.value = e?.status === 404
      ? 'Log belum bisa dibaca (404). Pastikan rute GET /sinkron/{id}/baris sudah ditambahkan di routes/api.php lalu jalankan php artisan route:clear.'
      : `Log belum bisa dibaca: ${e?.message || 'galat tidak diketahui'}`
  }
}
const langkah = ref(Array(LANGKAH.length).fill('menunggu'))
// Server lama hanya mengirim empat atau enam langkah: sisanya ikut hasil akhir.
const st = (i) => langkah.value[i] ?? (status.value === 'berhasil' ? 'selesai' : 'menunggu')
const logId = ref(null)

// Sesi SSO: Personalia dan Academia dibaca dengan token SSO pengguna yang menekan tombol. Sisa waktu dihitung mundur di browser sejak data dimuat.
const router = useRouter()
const sekarang = ref(Date.now())
const dimuatPada = ref(Date.now())
let detak = null
const sso = computed(() => koneksi.value?.sso ?? null)
const sisaDetik = computed(() => (sso.value ? Math.max(0, sso.value.sisaDetik - Math.floor((sekarang.value - dimuatPada.value) / 1000)) : 0))
const ssoKeadaan = computed(() => {
  if (!sso.value) return null
  if (!sso.value.via) return 'tidak'
  return sisaDetik.value >= sso.value.minimalDetik ? 'aktif' : 'habis'
})
const labelSisa = computed(() => {
  const m = Math.floor(sisaDetik.value / 60)
  return m >= 60 ? `${Math.floor(m / 60)} jam ${m % 60} menit` : `${m} menit`
})
const perluLogin = computed(() => ssoKeadaan.value === 'tidak' || ssoKeadaan.value === 'habis')
async function loginUlang() {
  let url = null
  try { url = await logout() } finally { setUser(null) }
  if (url) location.assign(url)
  else router.push('/login')
}

let timer = null
let hidup = true // false setelah halaman ditinggalkan: menghentikan polling, TIDAK menghentikan proses di server
let idDipantau = null

const labelStatus = computed(() => ({ siap: 'Siap', berjalan: 'Berjalan', berhasil: 'Berhasil', gagal: 'Gagal' })[status.value])

async function muat() {
  try {
    ;[koneksi.value, riwayat.value] = await Promise.all([getKoneksi(), getRiwayatSinkron()])
    dimuatPada.value = Date.now()
    sekarang.value = Date.now()
  } catch (e) {
    galat.value = e.message
    return
  }
  // Halaman dibuka (lagi) saat sinkronisasi masih berjalan di server: lanjutkan pemantauan.
  const berjalan = koneksi.value?.berjalan
  if (hidup && berjalan && berjalan !== idDipantau) {
    status.value = 'berjalan'
    pantau(berjalan)
  }
}

// Memantau satu sinkronisasi sampai selesai. Dipakai oleh tombol dan oleh pemulihan saat halaman dibuka lagi.
function pantau(id) {
  clearTimeout(timer)
  idDipantau = id
  const putaran = async () => {
    if (!hidup || idDipantau !== id) return
    try {
      const s = await cekSinkron(id)
      if (!hidup || idDipantau !== id) return
      persen.value = s.persen
      langkah.value = s.langkah
      await muatBaris(id)
      if (s.status === 'berjalan') {
        timer = setTimeout(putaran, 1500)
        return
      }
      status.value = s.status
      logId.value = s.logId
      idDipantau = null
      await muat()
    } catch (err) {
      if (!hidup) return
      status.value = 'gagal'
      galat.value = err.message || 'Gagal memantau sinkronisasi.'
      idDipantau = null
    }
  }
  return putaran()
}

onMounted(() => {
  muat()
  detak = setInterval(() => { sekarang.value = Date.now() }, 15000)
})
onUnmounted(() => {
  hidup = false
  clearTimeout(timer)
  clearInterval(detak)
})

async function klikSinkron(e) {
  if (status.value === 'berjalan') return
  const ya = await tanya({
    judul: 'Mulai sinkronisasi data?',
    isi: 'Data dari Personalia, Academia dan SISTER akan ditarik ulang, lalu honor dihitung ulang. Proses memakan waktu lama (bisa lebih dari 2 jam) dan berjalan di server walau halaman ditutup.',
    peringatan: 'Jangan memulai sinkronisasi kedua selama yang pertama masih berjalan.',
    centang: ['Saya sudah masuk lewat SSO PNJ dan tidak ada sinkronisasi lain yang sedang berjalan.'],
    ya: 'Mulai sinkronisasi',
  })
  if (ya) await jalankan(e)
}

async function jalankan(e) {
  if (status.value === 'berjalan') return
  galat.value = ''
  persen.value = 0
  logId.value = null
  barisLog.value = []
  galatLog.value = ''
  langkah.value = ['berjalan', ...Array(LANGKAH.length - 1).fill('menunggu')]
  status.value = 'berjalan'
  try {
    // Shift + klik: simulasi gagal (hanya mode tiruan) untuk melihat tampilan kegagalan.
    const { id } = await mulaiSinkron({ simulasiGagal: !!e?.shiftKey, periode: periodeSinkron.value })
    await pantau(id)
  } catch (err) {
    status.value = 'gagal'
    galat.value = err.message || 'Sinkronisasi gagal dimulai.'
  }
}
</script>

<template>
  <div class="head">
    <div>
      <h1 class="page-title">Sinkronisasi Data</h1>
      <p class="page-sub">Ambil data pegawai dan tarif dari Personalia, beban kerja dari SISTER, serta jadwal perkuliahan dari Academia, lalu hitung honor, dengan satu tombol</p>
    </div>
    <div class="aksi">
    <label class="psel">
      <span>Periode</span>
      <select v-model="periodeSinkron" :disabled="status === 'berjalan'">
        <option value="">Otomatis (terbaru yang belum terkunci)</option>
        <option v-for="p in honorState.periodeOptions" :key="p" :value="p">{{ p }}</option>
      </select>
    </label>
    <button class="btn sinkron" :disabled="status === 'berjalan' || ssoKeadaan === 'tidak'" :title="ssoKeadaan === 'tidak' ? 'Masuk lewat SSO PNJ dulu' : ''" @click="klikSinkron">
      <svg viewBox="0 0 24 24" aria-hidden="true" :class="{ putar: status === 'berjalan' }"><path d="M20 12a8 8 0 1 1-2.6-5.9M20 4v5h-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
      {{ status === 'berjalan' ? 'Menyinkronkan…' : 'Sinkronisasi Data' }}
    </button>
    </div>
  </div>
  <p v-if="galat" class="galat" role="alert">{{ galat }}</p>
  <div v-if="perluLogin" class="peringatan" role="alert">
    <span v-if="ssoKeadaan === 'tidak'">Anda belum masuk lewat SSO PNJ. Data Personalia dan Academia dibaca memakai akun SSO Anda, jadi sinkronisasi hanya bisa dijalankan setelah masuk lewat SSO.</span>
    <span v-else>Sesi SSO Anda tinggal {{ labelSisa }}, kurang dari batas aman untuk sinkronisasi ({{ Math.round(sso.minimalDetik / 60) }} menit). Masuk ulang lewat SSO sebelum menjalankan sinkronisasi.</span>
    <button class="btn btn--ghost btn--sm" type="button" @click="loginUlang">Masuk ulang lewat SSO</button>
  </div>

  <div class="kolom">
    <section class="panel proses">
      <div class="proses__head">
        <h2><span class="bar-aksen"></span>Proses Sinkronisasi</h2>
        <span class="pill" :class="`pill--${status}`">{{ labelStatus }}</span>
      </div>
      <div class="persen" role="progressbar" :aria-valuenow="persen" aria-valuemin="0" aria-valuemax="100">
        <span class="persen__isi" :class="{ 'persen__isi--gagal': status === 'gagal' }" :style="{ width: persen + '%' }"></span>
      </div>
      <div class="persen__angka">{{ persen }}%</div>
      <section v-if="status !== 'siap' || barisLog.length" class="logpanel" aria-label="Log proses sinkronisasi">
        <div class="logpanel__judul">Log proses <span>{{ barisLog.length }} baris terakhir</span></div>
        <p v-if="galatLog" class="logpanel__pesan logpanel__pesan--galat">{{ galatLog }}</p>
        <p v-else-if="!barisLog.length" class="logpanel__pesan">Menunggu baris log pertama dari server…</p>
        <div ref="kotakLog" class="logpanel__isi" role="log" aria-live="off">
          <div v-for="(b, i) in barisLog" :key="i" class="logbaris" :class="'logbaris--' + b.tingkat">
            <time>{{ b.waktu }}</time><span>{{ b.pesan }}</span>
          </div>
        </div>
      </section>

      <ol class="langkah">
        <li v-for="(l, i) in LANGKAH" :key="i" class="item" :class="`item--${st(i)}`">
          <span class="no">{{ i + 1 }}</span>
          <div class="txt"><strong>{{ l.judul }}</strong><span>{{ l.ket }}</span></div>
          <span class="tag" :class="`tag--${l.warna}`">{{ l.tag }}</span>
          <span class="st">{{ NAMA_STATUS[st(i)] }}</span>
        </li>
      </ol>

      <p v-if="status === 'berhasil'" class="hasil hasil--ok">Sinkronisasi selesai. <RouterLink v-if="logId" :to="`${base}/dashboard/log/${logId}`">Lihat log aktivitas</RouterLink></p>
      <p v-if="status === 'gagal' && logId" class="hasil hasil--gagal">Sinkronisasi berhenti. <RouterLink :to="`${base}/dashboard/log/${logId}`">Lihat log aktivitas</RouterLink></p>
    </section>

    <aside class="samping">
      <section class="panel">
        <div class="kop"><h2>Koneksi SISTER</h2><span v-if="koneksi" class="pill" :class="koneksi.status === 'Terhubung' ? 'pill--berhasil' : 'pill--gagal'">{{ koneksi.status }}</span></div>
        <dl v-if="koneksi" class="info">
          <dt>Layanan</dt><dd>{{ koneksi.layanan }}</dd>
          <dt>Metode</dt><dd>{{ koneksi.metode }}</dd>
          <dt>Terakhir</dt><dd>{{ koneksi.terakhir }}</dd>
          <dt>Dijalankan</dt><dd><strong>{{ koneksi.dijalankan }}</strong></dd>
        </dl>
      </section>
      <section v-if="sso" class="panel">
        <div class="kop"><h2>Akses Open API PNJ</h2><span class="pill" :class="ssoKeadaan === 'aktif' ? 'pill--berhasil' : 'pill--gagal'">{{ ssoKeadaan === 'aktif' ? 'SSO aktif' : ssoKeadaan === 'habis' ? 'Hampir habis' : 'Belum SSO' }}</span></div>
        <dl class="info">
          <dt>Layanan</dt><dd>Personalia, Academia, AcademiaV2</dd>
          <dt>Akses</dt><dd>Token SSO akun Anda</dd>
          <dt>Sisa sesi</dt><dd><strong>{{ ssoKeadaan === 'tidak' ? '-' : labelSisa }}</strong></dd>
        </dl>
      </section>
      <section class="panel">
        <h2>Riwayat Sinkronisasi</h2>
        <p v-if="!riwayat.length" class="kosong">Belum ada sinkronisasi.</p>
        <ul class="riwayat">
          <li v-for="r in riwayat.slice(0, 8)" :key="r.id">
            <RouterLink :to="`${base}/dashboard/log/${r.id}`" class="baris">
              <span>{{ r.mulai }}</span>
              <span class="pill" :class="r.status === 'berhasil' ? 'pill--berhasil' : 'pill--gagal'">{{ r.status === 'berhasil' ? 'Berhasil' : 'Gagal' }}</span>
            </RouterLink>
          </li>
        </ul>
      </section>
    </aside>
  </div>
</template>

<style scoped>
.head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 8px; }
.head .page-sub { margin-bottom: 16px; }
.aksi { display: flex; gap: 16px; align-items: flex-end; flex-wrap: wrap; }
.psel { display: grid; gap: 4px; font-size: 15px; }
.psel select { font: inherit; font-size: 16px; padding: 12px 14px; border: 0; border-radius: 4px; background: #e4ecea; min-width: 230px; cursor: pointer; }
.sinkron { display: inline-flex; align-items: center; gap: 10px; background: #0d8177; padding: 14px 22px; font-weight: 600; }
.sinkron svg { width: 22px; height: 22px; }
.putar { animation: putar 1s linear infinite; }
@keyframes putar { to { transform: rotate(360deg); } }
.galat { color: var(--color-error); }
.peringatan { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; background: #fff8e1; border: 1px solid #e0a800; border-radius: 8px; padding: 10px 14px; margin: 0 0 16px; }
.btn--sm { padding: 4px 18px; font-size: 15px; white-space: nowrap; }
.kolom { display: grid; grid-template-columns: minmax(0, 1.9fr) minmax(280px, 1fr); gap: 20px; align-items: start; }
.proses { padding: 28px 40px 32px; }
.proses__head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
.proses h2 { display: flex; align-items: center; gap: 10px; font-size: 18px; margin: 0; }
.bar-aksen { width: 4px; height: 20px; background: #0d8177; border-radius: 2px; }
.pill { display: inline-block; border-radius: 7px; padding: 3px 14px; font-size: 15px; background: #c9ccd1; color: #333; white-space: nowrap; }
.pill--berjalan { background: #cfe0ff; color: #12408c; }
.pill--berhasil { background: #c8efd7; color: #0a5928; }
.pill--gagal { background: #fdc5c5; color: #b42318; }
.persen { height: 12px; border-radius: 6px; background: #e4ecea; overflow: hidden; }
.persen__isi { display: block; height: 100%; background: #0d8177; transition: width .35s ease; }
.persen__isi--gagal { background: #d33; }
.logpanel { margin: 0 0 16px; border: 1px solid #d7e1df; border-radius: 10px; background: #0f1b1a; overflow: hidden; }
.logpanel__judul { display: flex; justify-content: space-between; padding: 8px 12px; background: #17302d; color: #cfe6e2; font-size: 13px; font-weight: 600; }
.logpanel__judul span { font-weight: 400; opacity: .75; }
.logpanel__pesan { margin: 0; padding: 10px 12px; color: #cfe6e2; font-size: 13px; }
.logpanel__pesan--galat { color: #ffb4a8; }
.logpanel__isi { max-height: 260px; overflow-y: auto; padding: 8px 12px; font: 12.5px/1.55 ui-monospace, Consolas, monospace; color: #d6e4e1; }
.logbaris { display: flex; gap: 10px; white-space: pre-wrap; word-break: break-word; }
.logbaris time { color: #7f9c97; flex: none; }
.logbaris--mulai { color: #8fc7ff; }
.logbaris--selesai { color: #7be0a0; }
.logbaris--lewat { color: #e7cf7a; }
.logbaris--gagal { color: #ff8e8e; font-weight: 600; }
.persen__angka { text-align: right; font-size: 15px; color: #4a5755; margin: 2px 0 12px; }
.langkah { list-style: none; margin: 0; padding: 0; display: grid; gap: 16px; }
.item { display: flex; align-items: center; gap: 16px; background: #fff; border: 1px solid #a9bcb8; border-radius: 8px; padding: 14px 16px; transition: background .25s, opacity .25s; }
.item--menunggu { opacity: .85; }
.item--berjalan { background: #eaf6f4; border-color: #0d8177; }
.item--selesai .no { background: #0d8177; color: #fff; }
.item--gagal { background: #fdeaea; border-color: #b42318; }
.item--gagal .no { background: #b42318; color: #fff; }
.item--dilewati .no { background: #c9ccd1; color: #333; }
.no { width: 50px; height: 50px; flex: none; border-radius: 50%; background: #e4ecea; display: grid; place-items: center; font-size: 22px; font-weight: 600; }
.txt { flex: 1; display: grid; gap: 2px; min-width: 0; }
.txt strong { font-weight: 500; font-size: 16px; }
.txt span { color: #4a5755; font-size: 15px; }
.tag { border-radius: 7px; padding: 3px 16px; font-size: 15px; min-width: 100px; text-align: center; }
.tag--hijau { background: #c8efd7; color: #0a5928; }
.tag--biru { background: #7cc4ff; color: #0b3d6e; }
.tag--abu { background: #c9ccd1; color: #333; }
.tag--oranye { background: #fde3c4; color: #7a3d00; }
.tag--ungu { background: #e2d4fb; color: #3f2380; }
.st { width: 82px; text-align: right; font-size: 15px; color: #4a5755; }
.hasil { margin: 18px 0 0; }
.hasil--ok { color: #0a5928; }
.hasil--gagal { color: var(--color-error); }
.hasil a { color: inherit; font-weight: 600; }
.samping { display: grid; gap: 16px; }
.samping .panel { padding: 18px 22px; }
.kop { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
.kop h2, .samping h2 { margin: 0; font-size: 18px; }
.info { display: grid; grid-template-columns: auto 1fr; gap: 8px 40px; margin: 8px 0 0; color: #3f4c4a; }
.info dd { margin: 0; }
.info strong { color: #000; }
.riwayat { list-style: none; margin: 8px 0 0; padding: 0; }
.baris { display: flex; justify-content: space-between; align-items: center; padding: 11px 0 9px; border-bottom: 1px solid #a9bcb8; color: #3f4c4a; text-decoration: none; }
.baris:hover { background: rgba(13, 129, 119, .08); }
.kosong { color: #4a5755; }
@media (max-width: 1100px) { .kolom { grid-template-columns: 1fr; } .proses { padding: 22px; } }
@media (max-width: 640px) { .item { flex-wrap: wrap; } .tag, .st { min-width: 0; width: auto; } }
</style>