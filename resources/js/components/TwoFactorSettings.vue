<template>
  <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
      <h2 class="text-lg font-bold text-gray-900 dark:text-white">Double authentification</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">
        Un code de votre téléphone en plus du mot de passe. Recommandée pour les administrateurs.
      </p>
    </div>

    <div class="p-6 space-y-5">
      <!-- Codes de secours, montrés une seule fois -->
      <div v-if="recoveryCodes.length" class="space-y-3">
        <p class="text-sm font-semibold text-gray-900 dark:text-white">
          Activée. Notez ces codes de secours : ils ne seront plus affichés.
        </p>
        <ul class="grid grid-cols-2 gap-2 font-mono text-sm text-gray-800 dark:text-gray-200">
          <li v-for="c in recoveryCodes" :key="c" class="px-3 py-1.5 rounded bg-gray-100 dark:bg-gray-900">{{ c }}</li>
        </ul>
        <p class="text-xs text-gray-500 dark:text-gray-400">Chaque code sert une fois, si vous n'avez plus votre téléphone.</p>
        <button type="button" :class="primary" @click="recoveryCodes = []">J'ai noté mes codes</button>
      </div>

      <!-- Saisie du secret dans l'application -->
      <form v-else-if="secret" class="space-y-4" @submit.prevent="confirm">
        <p class="text-sm text-gray-600 dark:text-gray-400">
          Dans votre application (Google Authenticator, Microsoft Authenticator…), ajoutez un compte avec
          « saisir une clé », puis entrez le code affiché.
        </p>
        <p class="font-mono text-sm break-all px-3 py-2 rounded bg-gray-100 dark:bg-gray-900 text-gray-800 dark:text-gray-200 select-all">
          {{ groupedSecret }}
        </p>
        <a :href="otpauthUrl" class="text-xs text-orange-700 dark:text-orange-400 hover:underline">
          Sur ce téléphone : ouvrir l'application
        </a>
        <div>
          <label for="two-factor-code" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Code à 6 chiffres</label>
          <input id="two-factor-code" v-model="code" type="text" inputmode="numeric" autocomplete="one-time-code" required :class="input" />
        </div>
        <div class="flex justify-end gap-3">
          <button type="button" class="px-4 py-2.5 text-sm text-gray-600 dark:text-gray-400" @click="reset">Annuler</button>
          <button type="submit" :disabled="busy" :class="primary">Activer</button>
        </div>
      </form>

      <!-- Activer ou désactiver, mot de passe à l'appui -->
      <form v-else class="space-y-4" @submit.prevent="enabled ? disable() : setup()">
        <p v-if="enabled" class="text-sm font-semibold text-green-700 dark:text-green-400">Active sur votre compte.</p>
        <div>
          <label for="two-factor-password" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Mot de passe actuel</label>
          <input id="two-factor-password" v-model="password" type="password" autocomplete="current-password" required :class="input" />
        </div>
        <div class="flex justify-end">
          <button type="submit" :disabled="busy" :class="primary">{{ enabled ? 'Désactiver' : 'Configurer' }}</button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import { useAuthStore } from '@/stores/authStore'
import { useToastStore } from '@/stores/toastStore'
import http from '@/services/http'

const auth = useAuthStore()
const toast = useToastStore()

const password = ref('')
const code = ref('')
const secret = ref('')
const otpauthUrl = ref('')
const recoveryCodes = ref<string[]>([])
const busy = ref(false)

const enabled = computed(() => !!auth.user?.two_factor_enabled)
const groupedSecret = computed(() => secret.value.replace(/(.{4})/g, '$1 ').trim())

const input =
  'w-full px-3.5 py-2.5 rounded-lg border border-gray-300 dark:border-gray-600 text-input focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent'
const primary =
  'px-5 py-2.5 bg-orange-700 hover:bg-orange-800 text-white text-sm font-semibold rounded-lg transition disabled:opacity-50'

function reset() {
  password.value = ''
  code.value = ''
  secret.value = ''
  otpauthUrl.value = ''
}

// Les erreurs sont affichées par l'intercepteur Axios.
async function run(action: () => Promise<void>) {
  busy.value = true
  try {
    await action()
  } catch { /* toast déjà affiché */ }
  busy.value = false
}

function setup() {
  return run(async () => {
    const { data } = await http.post('/auth/two-factor', { current_password: password.value })
    password.value = ''
    secret.value = data.secret
    otpauthUrl.value = data.otpauth_url
  })
}

function confirm() {
  return run(async () => {
    const { data } = await http.post('/auth/two-factor/confirm', { code: code.value })
    reset()
    recoveryCodes.value = data.recovery_codes
    await auth.fetchMe()
  })
}

function disable() {
  return run(async () => {
    await http.delete('/auth/two-factor', { data: { current_password: password.value } })
    reset()
    await auth.fetchMe()
    toast.success('Double authentification désactivée.')
  })
}
</script>
