import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { authApi } from '@/api'
import { setLocale } from '@/i18n'
import type { User } from '@/types'

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const checked = ref(false)

  const isAuthenticated = computed(() => user.value !== null)
  /** Has a real account, as opposed to a visitor with a temporary session. */
  const isMember = computed(() => user.value !== null && !user.value.is_guest)
  const isGuest = computed(() => user.value?.is_guest === true)
  const initials = computed(() =>
    (user.value?.name ?? '')
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((part) => part[0]!.toUpperCase())
      .join(''),
  )

  function setUser(value: User | null) {
    user.value = value
    if (value) setLocale(value.locale)
  }

  /** Loads the current session once (on first navigation). */
  async function fetchUser() {
    try {
      setUser(await authApi.user())
    } catch {
      user.value = null
    } finally {
      checked.value = true
    }
  }

  let starting: Promise<void> | null = null
  /** Gives visitors a temporary session, created only when they bring their first file. */
  function ensureSession(): Promise<void> {
    if (user.value) return Promise.resolve()
    starting ??= authApi.guest().then(setUser).finally(() => (starting = null))
    return starting
  }

  async function login(email: string, password: string, remember: boolean) {
    setUser(await authApi.login({ email, password, remember }))
  }

  async function register(payload: { name: string; email: string; password: string; password_confirmation: string; locale: string }) {
    setUser(await authApi.register(payload))
  }

  async function logout() {
    try {
      await authApi.logout()
    } finally {
      user.value = null
    }
  }

  /** Called when the API answers 401 (expired session). */
  function clear() {
    user.value = null
  }

  return { user, checked, isAuthenticated, isMember, isGuest, initials, ensureSession, setUser, fetchUser, login, register, logout, clear }
})
