import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import http from '@/services/http'
import type { User, LoginResponse, SubscriptionSummary } from '@/types'

export const useAuthStore = defineStore('auth', () => {
  // ── State ────────────────────────────────────────────────────────────────
  const user = ref<User | null>(null)
  const token = ref<string | null>(localStorage.getItem('token') ?? null)

  /** Écran en veille : survit au rechargement, sinon F5 le contournerait. */
  const locked = ref(localStorage.getItem('locked') === '1')

  function setLocked(value: boolean): void {
    locked.value = value
    if (value) localStorage.setItem('locked', '1')
    else localStorage.removeItem('locked')
  }

  // ── Getters ──────────────────────────────────────────────────────────────
  const isAuthenticated = computed(() => !!token.value)
  const userName = computed(() => user.value?.name ?? '')
  const userEmail = computed(() => user.value?.email ?? '')
  const userRole = computed(() => user.value?.role ?? '')
  const userAvatar = computed(() => user.value?.avatar ?? null)
  const userPermissions = computed(() => user.value?.permissions ?? [])
  const activeModules = computed(() => user.value?.active_modules ?? [])
  const isAdmin = computed(() => user.value?.role === 'admin')

  // ── Abonnement ───────────────────────────────────────────────────────────
  // L'etat commercial arrive avec le profil : il conditionne le bandeau et,
  // cote serveur, le droit d'ecrire. Absent sur le domaine central, ou aucun
  // tenant n'est resolu.
  const subscription = computed<SubscriptionSummary | null>(() => user.value?.subscription ?? null)
  const isTrial = computed(() => subscription.value?.status === 'trial')
  const daysLeft = computed(() => subscription.value?.days_left ?? null)

  /**
   * Vrai quand le serveur refusera les ecritures. On se fie a `can_write`
   * plutot qu'au statut : c'est la meme valeur que celle appliquee par le
   * middleware, donc le bandeau ne peut pas annoncer autre chose que ce que
   * l'API fera reellement.
   */
  const isReadOnly = computed(() => subscription.value !== null && !subscription.value.can_write)

  function hasPermission(permission: string): boolean {
    if (isAdmin.value) return true
    return userPermissions.value.includes(permission)
  }

  function hasAnyPermission(...permissions: string[]): boolean {
    if (isAdmin.value) return true
    return permissions.some((p) => userPermissions.value.includes(p))
  }

  function hasModule(slug: string): boolean {
    return activeModules.value.includes(slug)
  }

  // ── Helpers ──────────────────────────────────────────────────────────────
  function setToken(raw: string | null): void {
    token.value = raw
    if (raw) localStorage.setItem('token', raw)
    else localStorage.removeItem('token')
  }

  function setUser(data: User | null): void {
    user.value = data ?? null
  }

  async function unlock(password: string): Promise<void> {
    await http.post('/auth/verify-password', { password })
    setLocked(false)
  }

  // ── Actions ──────────────────────────────────────────────────────────────
  async function login(email: string, password: string, code?: string): Promise<LoginResponse> {
    const { data } = await http.post<LoginResponse>('/auth/login', { email, password, code })
    if (data.two_factor_required) return data
    setLocked(false)
    setToken(data.token)
    setUser(data.user)
    return data
  }

  async function logout(): Promise<void> {
    try {
      await http.post('/auth/logout')
    } catch {
      // swallow — token may already be invalid
    } finally {
      setLocked(false)
      setToken(null)
      setUser(null)
    }
  }

  async function fetchMe(): Promise<void> {
    if (!token.value) return
    try {
      const { data } = await http.get<User>('/auth/me')
      setUser(data)
    } catch {
      setToken(null)
      setUser(null)
    }
  }

  return {
    // state
    user,
    token,
    locked,
    setLocked,
    unlock,
    // getters
    isAuthenticated,
    isAdmin,
    userName,
    userEmail,
    userRole,
    userAvatar,
    userPermissions,
    activeModules,
    subscription,
    isTrial,
    isReadOnly,
    daysLeft,
    // permission helpers
    hasPermission,
    hasAnyPermission,
    hasModule,
    // actions
    login,
    logout,
    fetchMe,
    setUser,
  }
})
