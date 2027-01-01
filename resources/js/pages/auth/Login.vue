<template>
  <div class="min-h-screen flex bg-gray-950">
    <!-- ── Left panel: Orange branding ──────────────────────── -->
    <div class="hidden lg:flex lg:w-[44%] relative bg-gradient-to-br from-orange-500 to-orange-600 flex-col items-center justify-center p-12 overflow-hidden">
      <!-- Decorative circles -->
      <div class="absolute -top-20 -left-20 w-64 h-64 rounded-full bg-white/10" />
      <div class="absolute -bottom-16 -right-16 w-48 h-48 rounded-full bg-white/10" />
      <div class="absolute top-1/3 right-10 w-24 h-24 rounded-full bg-white/5" />

      <!-- Logo -->
      <div class="relative z-10 flex flex-col items-center text-center">
        <div class="w-16 h-16 rounded-2xl bg-white/20 backdrop-blur flex items-center justify-center mb-8 shadow-lg">
          <span class="text-2xl font-black text-white tracking-tight">O3</span>
        </div>
        <h2 class="text-3xl font-bold text-white leading-tight mb-3">
          Simplifiez votre<br>gestion commerciale.
        </h2>
        <p class="text-base text-white/80 max-w-xs">
          Produits, ventes, achats et stocks en un seul endroit.
        </p>
      </div>
    </div>

    <!-- ── Right panel: Login form ─────────────────────────── -->
    <div class="flex-1 flex items-center justify-center p-6 sm:p-8 bg-gray-900">
      <div class="w-full max-w-sm">
        <!-- Mobile logo (shown on small screens) -->
        <div class="flex justify-center mb-8 lg:hidden">
          <div class="w-12 h-12 rounded-xl bg-orange-500 flex items-center justify-center shadow-lg">
            <span class="text-lg font-black text-white">O3</span>
          </div>
        </div>

        <!-- Form container -->
        <div class="bg-gray-800 rounded-2xl border border-gray-700 px-8 py-10">
          <h1 class="text-2xl font-bold text-white text-center mb-1">{{ $t('auth.welcomeBack') }}</h1>
          <p class="text-sm text-gray-400 text-center mb-8">{{ $t('auth.signInAccount') }}</p>

          <!-- Demo Credentials Banner -->
          <div
            v-if="isDemo"
            class="mb-5 px-4 py-4 rounded-xl bg-orange-500/10 border border-orange-500/20"
          >
            <div class="flex items-start gap-3">
              <div class="w-8 h-8 rounded-lg bg-orange-500/20 flex items-center justify-center flex-shrink-0 mt-0.5">
                <svg class="w-4 h-4 text-orange-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.455 2.456L21.75 6l-1.036.259a3.375 3.375 0 00-2.455 2.456z" />
                </svg>
              </div>
              <div class="flex-1">
                <p class="text-sm font-semibold text-orange-300 mb-2">{{ $t('auth.demoMode') || 'Mode Démonstration' }}</p>
                <div class="space-y-1.5">
                  <div class="flex items-center gap-2">
                    <span class="text-xs text-orange-400 font-medium w-14">Email :</span>
                    <code class="text-xs bg-gray-900 px-2 py-0.5 rounded border border-gray-600 text-gray-200 font-mono select-all">demo@o3app.ma</code>
                  </div>
                  <div class="flex items-center gap-2">
                    <span class="text-xs text-orange-400 font-medium w-14">{{ $t('auth.password') || 'Password' }} :</span>
                    <code class="text-xs bg-gray-900 px-2 py-0.5 rounded border border-gray-600 text-gray-200 font-mono select-all">demo1234</code>
                  </div>
                </div>
                <button
                  type="button"
                  @click="fillDemo"
                  class="mt-3 inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-white bg-orange-700 hover:bg-orange-800 rounded-lg transition"
                >
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.042 21.672L13.684 16.6m0 0l-2.51 2.225.569-9.47 5.227 7.917-3.286-.672zm-7.518-.267A8.25 8.25 0 1120.25 10.5M8.288 14.212A5.25 5.25 0 1117.25 10.5" />
                  </svg>
                  {{ $t('auth.fillDemo') || 'Remplir et se connecter' }}
                </button>
              </div>
            </div>
          </div>

          <!-- Error -->
          <div
            v-if="error"
            class="mb-4 px-4 py-3 rounded-lg bg-red-900/20 border border-red-800 text-red-300 text-sm"
          >
            {{ error }}
          </div>

          <form class="space-y-5" @submit.prevent="handleLogin">
            <!-- Email -->
            <div>
              <label for="login-email" class="block text-sm font-medium text-gray-300 mb-1.5">{{
                $t('auth.email')
              }}</label>
              <input
                id="login-email"
                v-model="form.email"
                type="email"
                autocomplete="email"
                required
                placeholder="you@example.com"
                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-600 bg-gray-900 text-input text-gray-200 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent transition"
              />
            </div>

            <!-- Password -->
            <div>
              <div class="flex items-center justify-between mb-1.5">
                <label for="login-password" class="block text-sm font-medium text-gray-300">{{
                  $t('auth.password')
                }}</label>
                <a href="#" class="text-xs text-orange-400 hover:text-orange-300 hover:underline">{{ $t('auth.forgotPassword') }}</a>
              </div>
              <div class="relative">
                <input
                  id="login-password"
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  autocomplete="current-password"
                  required
                  placeholder="••••••••"
                  class="w-full px-3.5 py-2.5 pr-10 rounded-lg border border-gray-600 bg-gray-900 text-input text-gray-200 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent transition"
                />
                <button
                  type="button"
                  class="absolute inset-y-0 right-3 flex items-center text-gray-500 hover:text-gray-300"
                  @click="showPassword = !showPassword"
                >
                  <svg
                    v-if="!showPassword"
                    class="w-4 h-4"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    viewBox="0 0 24 24"
                  >
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    <path
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"
                    />
                  </svg>
                  <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"
                    />
                  </svg>
                </button>
              </div>
            </div>

            <!-- Second facteur -->
            <div v-if="needsCode">
              <label for="login-code" class="block text-sm font-medium text-gray-300 mb-1.5">Code de vérification</label>
              <input
                id="login-code"
                ref="codeInput"
                v-model="form.code"
                type="text"
                inputmode="text"
                autocomplete="one-time-code"
                required
                placeholder="123456"
                class="w-full px-3.5 py-2.5 rounded-lg border border-gray-600 bg-gray-900 text-input text-gray-200 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent transition"
              />
              <p class="text-xs text-gray-400 mt-1">Code à 6 chiffres de votre application, ou un code de secours.</p>
            </div>

            <!-- Remember me -->
            <div class="flex items-center gap-2">
              <input
                id="remember"
                v-model="form.remember"
                type="checkbox"
                class="w-4 h-4 rounded border-gray-600 bg-gray-900 text-orange-500 focus:ring-orange-500"
              />
              <label for="remember" class="text-sm text-gray-400">{{ $t('auth.rememberMe') }}</label>
            </div>

            <!-- Submit -->
            <button
              type="submit"
              :disabled="loading"
              class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg bg-gradient-to-r from-orange-500 to-orange-600 hover:from-orange-600 hover:to-orange-700 text-white text-sm font-semibold transition shadow-lg shadow-orange-500/25 disabled:opacity-60 disabled:cursor-not-allowed"
            >
              <svg v-if="loading" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
              </svg>
              {{ loading ? $t('auth.signingIn') : $t('auth.signIn') }}
            </button>
          </form>
        </div>

        <p class="text-center text-xs text-gray-600 mt-6">
          &copy; {{ year }} {{ $t('common.appName') }}
        </p>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, nextTick, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/authStore'
import { useI18n } from 'vue-i18n'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const { t } = useI18n()

const form = reactive({ email: '', password: '', code: '', remember: false })
const needsCode = ref(false)
const codeInput = ref<HTMLInputElement | null>(null)

// Changer d'identifiants repart de l'étape mot de passe.
watch(() => [form.email, form.password], () => {
  needsCode.value = false
  form.code = ''
})
const loading = ref(false)
const error = ref('')
const showPassword = ref(false)
const year = new Date().getFullYear()

// Detect demo tenant by hostname
const isDemo = computed(() => {
  const host = window.location.hostname.toLowerCase()
  return host.startsWith('demo.')
})

function fillDemo() {
  form.email = 'demo@o3app.ma'
  form.password = 'demo1234'
  form.remember = true
  handleLogin()
}

async function handleLogin() {
  loading.value = true
  error.value = ''
  try {
    const result = await authStore.login(form.email, form.password, needsCode.value ? form.code : undefined)
    if (result.two_factor_required) {
      needsCode.value = true
      await nextTick()
      codeInput.value?.focus()
      return
    }
    const redirect = (route.query.redirect as string) || '/dashboard'
    router.push(redirect)
  } catch (err: unknown) {
    const e = err as { response?: { data?: { errors?: { email?: string[]; code?: string[] }; message?: string } } }
    error.value = e.response?.data?.errors?.code?.[0] ?? e.response?.data?.errors?.email?.[0] ?? e.response?.data?.message ?? t('auth.invalidCredentials')
  } finally {
    loading.value = false
  }
}
</script>
