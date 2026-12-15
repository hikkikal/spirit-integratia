<script setup>
import { computed, ref, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { kembaliKe } from '../../lib/kembali.js'
import { tanya } from '../../lib/konfirmasi.js'
import { honorState, siapkanPeriode, tandaiTerverifikasi } from '../../stores/honor.js'
import { auth } from '../../stores/auth.js'
import { getRincianDosen } from '../../services/data.js'
import { useBase } from '../../lib/useBase.js'
import RincianPeriode from '../../components/RincianPeriode.vue'
import StatusBadge from '../../components/StatusBadge.vue'
import PeriodeSelect from '../../components/PeriodeSelect.vue'

const props = defineProps({ id: String })
const router = useRouter()
const base = useBase()
const rincian = ref(null)
const selesai = ref(false)
const galat = ref('')
async function muat() {
  galat.value = ''
  try {
    await siapkanPeriode()
    rincian.value = await getRincianDosen(props.id, honorState.periode)
  } catch (e) {
    rincian.value = null
    galat.value = e.message
  }
  selesai.value = true
}
onMounted(muat)
watch(() => [props.id, honorState.periode], muat)
const dosen = computed(() => rincian.value && { id: props.id, nama: rincian.value.profil.nama, status: rincian.value.ringkasan.status })
// Verifikasi dilakukan di halaman Detail Honor (satu tempat saja); halaman ini hanya menampilkan statusnya.
const kelas = computed(() => rincian.value?.kelas ?? [])
const minggu = computed(() => rincian.value?.minggu ?? [])
const detailTo = (m) => ({ path: `${base}/data-honor/${props.id}/detail`, query: { periode: honorState.periode, ...(m ? { minggu: m.no } : {}) } })
const pertemuanTo = (m) => ({ path: `${base}/data-honor/${props.id}/pertemuan`, query: { periode: honorState.periode, ...(m ? { minggu: m.no } : {}) } })
// Verifikasi dilakukan di halaman ini, bersama kartu total honor. Hanya Bidang Keuangan; backend memeriksa ulang.
const bisaVerifikasi = computed(() => auth.user?.role === 'keuangan')
const memverifikasi = ref(false)
// Catatan yang memblokir (tombol dikunci) dan yang hanya memperingatkan (perlu alasan tertulis); server memeriksa ulang.
const cek = computed(() => rincian.value?.ringkasan?.cekVerifikasi ?? { blok: [], peringatan: [] })
const terkunciCatatan = computed(() => cek.value.blok.length > 0)
async function verif() {
  const dgCatatan = cek.value.peringatan.length > 0
  const ya = await tanya({
    judul: dgCatatan ? 'Verifikasi honor dengan catatan?' : 'Verifikasi honor dosen ini?',
    isi: `${dosen.value?.nama ?? 'Dosen ini'}: honor semester ini akan dikunci sebagai terverifikasi dan tidak ikut dihitung ulang oleh sinkronisasi.`,
    peringatan: dgCatatan ? `Masih ada catatan: ${cek.value.peringatan.join('; ')}. Verifikasi tidak dapat dibatalkan.` : 'Verifikasi tidak dapat dibatalkan.',
    centang: ['Saya sudah memeriksa rincian honor, SKS, dan tarifnya.', 'Saya paham verifikasi ini final dan tidak bisa dibatalkan.'],
    alasan: dgCatatan ? 'Alasan angka ini diterima walau ada catatan' : '',
    ya: dgCatatan ? 'Verifikasi dengan catatan' : 'Verifikasi honor',
  })
  if (!ya) return
  memverifikasi.value = true
  galat.value = ''
  try {
    await tandaiTerverifikasi(props.id, dgCatatan ? ya : '')
    await muat()
  } catch (e) {
    galat.value = e.message
  }
  memverifikasi.value = false
}
</script>

<template>
  <p v-if="!selesai" class="panel">Memuat…</p>
  <p v-else-if="!dosen" class="panel" role="alert">{{ galat || 'Dosen tidak ditemukan.' }}</p>
  <template v-else>
    <div class="top">
      <button type="button" class="kembali" @click="kembaliKe(router, `${base}/data-honor`)">◂ Kembali</button>
      <PeriodeSelect />
    </div>

    <RincianPeriode
      :nama="rincian.profil.nama" :jabatan="rincian.profil.jabatan" :prodi="rincian.profil.prodi" :struktural="rincian.profil.struktural" :wajib-ket="rincian.ringkasan.wajibKet" :email="rincian.profil.email"
      :total-kelas="rincian.ringkasan.totalKelas" :terlaksana="rincian.ringkasan.sksTerlaksana" :wajib="rincian.ringkasan.sksWajib" :lebih="rincian.ringkasan.sksLebih" :catatan="rincian.ringkasan.catatan"
      :minggu="minggu" :detail-to="detailTo" :pertemuan-to="pertemuanTo" :dosen-id="id" :periode="honorState.periode"
    >
      <template #total-aksi>
        <StatusBadge :status="dosen.status" />
        <button v-if="bisaVerifikasi && dosen.status !== 'terverifikasi'" class="btn" type="button" :disabled="memverifikasi || terkunciCatatan" :title="terkunciCatatan ? 'Selesaikan catatan dulu: ' + cek.blok.join('; ') : ''" @click="verif">{{ memverifikasi ? 'Memverifikasi…' : (cek.peringatan.length ? 'Verifikasi dengan catatan' : 'Verifikasi honor') }}</button>
      </template>
    </RincianPeriode>
    <p v-if="bisaVerifikasi && terkunciCatatan && dosen.status !== 'terverifikasi'" class="galat" role="alert">Verifikasi dikunci sampai catatan selesai: {{ cek.blok.join('; ') }}.</p>
    <p v-if="galat" class="galat" role="alert">{{ galat }}</p>
  </template>
</template>

<style scoped>
.top { display: flex; align-items: flex-end; gap: 16px; margin-bottom: 16px; flex-wrap: wrap; }
.verif { margin-left: auto; display: flex; align-items: center; gap: 12px; }
.kembali { background: #fff; color: var(--color-primary); border: 1px solid var(--color-primary); border-radius: 8px; padding: 8px 16px; font: inherit; text-decoration: none; cursor: pointer; margin-bottom: 20px; }
.kembali:hover { background: #e3efed; }
</style>
