<template>
  <!-- Les touches ne sortent pas de l'écran de veille (douchette, raccourcis). -->
  <div
    class="fixed inset-0 z-[10000] flex items-center justify-center bg-slate-950 p-4"
    role="dialog"
    aria-modal="true"
    aria-label="Écran en veille"
    @keydown.stop
    @click="input?.focus()"
  >
    <form class="w-full max-w-sm bg-slate-900 border border-slate-700 rounded-2xl p-8 space-y-4 text-center" @submit.prevent="resume">
      <h2 class="text-xl font-bold text-white">En veille</h2>
      <p class="text-sm text-slate-400">{{ auth.userName ? auth.userName + ', saisissez' : 'Saisissez' }} votre mot de passe pour reprendre.</p>
      <input
        ref="input"
        v-model="password"
        type="password"
        autocomplete="current-password"
        aria-label="Mot de passe"
        required
        class="w-full px-3.5 py-2.5 rounded-lg border border-slate-600 bg-slate-950 text-white focus:outline-none focus:ring-2 focus:ring-orange-500"
      />
      <p v-if="error" class="text-sm text-red-400">{{ error }}</p>
      <button type="submit" :disabled="busy" class="w-full py-2.5 rounded-lg bg-orange-700 hover:bg-orange-800 text-white text-sm font-semibold transition disabled:opacity-50">
        Reprendre
      </button>
      <button type="button" class="text-xs text-slate-400 hover:text-slate-200" @click="leave">Se déconnecter</button>
    </form>
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/authStore'

const auth = useAuthStore()
const router = useRouter()
const password = ref('')
const error = ref('')
const busy = ref(false)
const input = ref<HTMLInputElement | null>(null)

onMounted(() => input.value?.focus())

async function resume() {
  busy.value = true
  error.value = ''
  try {
    await auth.unlock(password.value)
  } catch (err: unknown) {
    const status = (err as { response?: { status?: number } }).response?.status
    error.value = status === 429 ? 'Trop d’essais. Patientez une minute.' : 'Mot de passe incorrect.'
    password.value = ''
    input.value?.focus()
  }
  busy.value = false
}

async function leave() {
  await auth.logout()
  router.push('/login')
}
</script>
