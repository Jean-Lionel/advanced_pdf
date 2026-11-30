import { defineStore } from 'pinia'
import { ref } from 'vue'

export interface Toast {
  id: number
  kind: 'success' | 'error' | 'info'
  message: string
  action?: { label: string; run: () => void }
}

export interface ConfirmRequest {
  title: string
  message: string
  confirmLabel: string
  danger: boolean
  resolve: (ok: boolean) => void
}

let nextId = 1

export const useUiStore = defineStore('ui', () => {
  const toasts = ref<Toast[]>([])
  const drawerOpen = ref(false)

  // Desktop sidebar reduced to an icon rail (remembered per browser).
  const SIDEBAR_KEY = 'apdf.sidebarCollapsed'
  let initialCollapsed = false
  try {
    initialCollapsed = localStorage.getItem(SIDEBAR_KEY) === '1'
  } catch {
    /* storage unavailable */
  }
  const sidebarCollapsed = ref(initialCollapsed)

  function toggleSidebar() {
    sidebarCollapsed.value = !sidebarCollapsed.value
    try {
      localStorage.setItem(SIDEBAR_KEY, sidebarCollapsed.value ? '1' : '0')
    } catch {
      /* storage unavailable */
    }
  }
  const confirmRequest = ref<ConfirmRequest | null>(null)

  function toast(message: string, kind: Toast['kind'] = 'success', action?: Toast['action']) {
    const id = nextId++
    toasts.value.push({ id, kind, message, action })
    setTimeout(() => dismiss(id), action ? 6000 : 4000)
  }

  function dismiss(id: number) {
    toasts.value = toasts.value.filter((t) => t.id !== id)
  }

  /** Opens the confirmation dialog and resolves with the user's choice. */
  function confirm(options: Omit<ConfirmRequest, 'resolve' | 'danger'> & { danger?: boolean }): Promise<boolean> {
    return new Promise((resolve) => {
      confirmRequest.value = { danger: false, ...options, resolve }
    })
  }

  function settleConfirm(ok: boolean) {
    confirmRequest.value?.resolve(ok)
    confirmRequest.value = null
  }

  return { toasts, drawerOpen, sidebarCollapsed, toggleSidebar, confirmRequest, toast, dismiss, confirm, settleConfirm }
})
