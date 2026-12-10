<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'

// Hasil "Hitung ulang": ringkasan satu baris. Daftar panjang (misalnya kelas tanpa tarif) tidak ditempel di halaman,
// tetapi dibuka dalam jendela terpisah lewat tombol "Lihat daftar".
const props = defineProps({ info: String, galat: String, rincian: { type: Array, default: () => [] }, judulRincian: { type: String, default: 'Daftar' } })
const buka = ref(false)
const cari = ref('')
const tampil = computed(() => {
  const q = cari.value.trim().toLowerCase()
  return q ? props.rincian.filter((x) => x.toLowerCase().includes(q)) : props.rincian
})
const onKey = (e) => { if (buka.value && e.key === 'Escape') buka.value = false }
onMounted(() => window.addEventListener('keydown', onKey))
onUnmounted(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <p v-if="info" class="info" role="status">{{ info }}</p>
  <p v-if="galat" class="galat" role="alert">
    {{ galat }}
    <button v-if="rincian.length" type="button" class="btn btn--ghost btn--sm" @click="buka = true; cari = ''">Lihat daftar ({{ rincian.length }})</button>
  </p>
  <Teleport to="body">
    <div v-if="buka" class="tirai-hh" @mousedown.self="buka = false">
      <div class="hh" role="dialog" aria-modal="true" :aria-label="judulRincian">
        <div class="hh-kepala">
          <h2>{{ judulRincian }} ({{ rincian.length }})</h2>
          <button type="button" class="btn btn--ghost btn--sm" @click="buka = false">Tutup</button>
        </div>
        <input v-model="cari" type="search" class="hh-cari" placeholder="Cari nama atau kelas" aria-label="Cari" />
        <ol class="hh-daftar">
          <li v-for="(x, i) in tampil" :key="i">{{ x }}</li>
          <li v-if="!tampil.length" class="hh-kosong">Tidak ada yang cocok.</li>
        </ol>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.info { margin: -12px 0 16px; color: #0b5e58; }
.galat { margin: -12px 0 16px; color: #8a4b00; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
.tirai-hh { position: fixed; inset: 0; background: rgba(0, 0, 0, 0.45); display: grid; place-items: center; z-index: 90; padding: 16px; }
.hh { background: #fff; border-radius: 12px; width: min(760px, 100%); max-height: 80vh; display: flex; flex-direction: column; padding: 20px; gap: 12px; }
.hh-kepala { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.hh-kepala h2 { margin: 0; font-size: 19px; }
.hh-cari { padding: 8px 12px; border: 1px solid #a9bcb8; border-radius: 8px; font: inherit; }
.hh-daftar { margin: 0; padding-left: 28px; overflow: auto; font-size: 15px; line-height: 1.6; }
.hh-kosong { list-style: none; color: #555; }
</style>
