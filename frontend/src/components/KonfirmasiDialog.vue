<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { dialog, jawab } from '../lib/konfirmasi.js'

const tombol = ref(null)
const lengkap = computed(() => dialog.tercentang.every(Boolean) && (!dialog.alasan || dialog.teksAlasan.trim().length >= 5))
// dengan centang, fokus awal di tombol Batal (bukan tombol Ya) supaya Enter tidak langsung menyetujui
const batal = ref(null)
watch(() => dialog.buka, async (b) => { if (b) { await nextTick(); (dialog.centang.length ? batal.value : tombol.value)?.focus() } })
const onKey = (e) => { if (dialog.buka && e.key === 'Escape') jawab(false) }
onMounted(() => window.addEventListener('keydown', onKey))
onUnmounted(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <Teleport to="body">
    <Transition name="modal">
      <div v-if="dialog.buka" class="tirai-konf" @mousedown.self="jawab(false)">
        <div class="konf" role="alertdialog" aria-modal="true" aria-labelledby="konf-judul" aria-describedby="konf-isi">
          <h2 id="konf-judul">{{ dialog.judul }}</h2>
          <p id="konf-isi">{{ dialog.isi }}</p>
          <p v-if="dialog.peringatan" class="peringatan" role="alert">{{ dialog.peringatan }}</p>
          <label v-for="(t, i) in dialog.centang" :key="i" class="centang">
            <input v-model="dialog.tercentang[i]" type="checkbox" />
            <span>{{ t }}</span>
          </label>
          <label v-if="dialog.alasan" class="alasan">
            <span>{{ dialog.alasan }}</span>
            <textarea v-model="dialog.teksAlasan" rows="3" maxlength="500" placeholder="Tulis alasan (minimal 5 karakter)"></textarea>
          </label>
          <div class="aksi">
            <button ref="batal" class="btn btn--ghost" type="button" @click="jawab(false)">{{ dialog.tidak }}</button>
            <button ref="tombol" class="btn" type="button" :disabled="!lengkap" :title="lengkap ? '' : (dialog.alasan ? 'Centang pernyataan dan tulis alasan dulu' : 'Centang semua pernyataan dulu')" @click="jawab(true)">{{ dialog.ya }}</button>
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.peringatan { background: #fff4d6; border: 1px solid #e0b83a; border-radius: 8px; padding: 10px 12px; font-weight: 600; color: #5a4400; }
.alasan { display: block; margin: 0 0 12px; font-weight: 600; }
.alasan textarea { display: block; width: 100%; margin-top: 6px; padding: 8px 10px; border: 1px solid #b6c2c0; border-radius: 8px; font: inherit; resize: vertical; box-sizing: border-box; }
.centang { display: flex; gap: 10px; align-items: flex-start; margin: 0 0 12px; cursor: pointer; line-height: 1.4; }
.centang input { width: 20px; height: 20px; margin-top: 2px; flex: none; accent-color: #0f766e; }
.btn:disabled { opacity: .45; cursor: not-allowed; }
.tirai-konf { position: fixed; inset: 0; background: rgba(0, 0, 0, .45); display: grid; place-items: center; padding: 16px; z-index: 200; }
</style>
