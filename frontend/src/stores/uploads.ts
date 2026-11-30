import axios from 'axios'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { documentsApi } from '@/api'
import { toApiError } from '@/api/http'
import { formatBytes } from '@/composables/useFormat'
import { i18n } from '@/i18n'
import type { DocumentItem } from '@/types'
import { useAuthStore } from './auth'
import { useLibraryStore } from './library'

export const ACCEPTED_EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'tif', 'tiff', 'docx', 'xlsx', 'pptx']
export const ACCEPT_ATTRIBUTE = ACCEPTED_EXTENSIONS.map((e) => `.${e}`).join(',')

export interface UploadItem {
  id: number
  file: File
  folderId: string | null
  progress: number
  state: 'queued' | 'uploading' | 'done' | 'failed' | 'cancelled'
  error?: string
  document?: DocumentItem
  controller: AbortController
}

const CONCURRENCY = 3
let nextId = 1

/** Upload queue with per-file progress, shown in the floating upload panel. */
export const useUploadsStore = defineStore('uploads', () => {
  const items = ref<UploadItem[]>([])
  const panelOpen = ref(false)

  const active = computed(() => items.value.filter((i) => i.state === 'queued' || i.state === 'uploading').length)
  const doneCount = computed(() => items.value.filter((i) => i.state === 'done').length)

  function t(key: string, params: Record<string, unknown> = {}) {
    return i18n.global.t(key, params)
  }

  /** Client-side checks give instant feedback; the server re-validates everything. */
  function precheck(file: File): string | null {
    const ext = file.name.split('.').pop()?.toLowerCase() ?? ''
    if (!ACCEPTED_EXTENSIONS.includes(ext)) return t('upload.unsupported')
    const max = useAuthStore().user?.plan.max_file_size_bytes
    if (max && file.size > max) return t('upload.tooLarge', { size: formatBytes(max, i18n.global.locale.value) })
    return null
  }

  function add(files: FileList | File[], folderId: string | null = null) {
    for (const file of Array.from(files)) {
      const error = precheck(file)
      items.value.unshift({
        id: nextId++,
        file,
        folderId,
        progress: 0,
        state: error ? 'failed' : 'queued',
        error: error ?? undefined,
        controller: new AbortController(),
      })
    }
    panelOpen.value = true
    pump()
  }

  function pump() {
    const uploading = items.value.filter((i) => i.state === 'uploading').length
    const queued = items.value.filter((i) => i.state === 'queued').reverse()
    for (const item of queued.slice(0, Math.max(0, CONCURRENCY - uploading))) {
      void send(item)
    }
  }

  async function send(item: UploadItem) {
    item.state = 'uploading'
    try {
      item.document = await documentsApi.upload(
        item.file,
        item.folderId,
        (e) => {
          item.progress = e.total ? Math.round((e.loaded / e.total) * 100) : 0
        },
        item.controller.signal,
      )
      item.progress = 100
      item.state = 'done'
      useLibraryStore().documentsChanged()
    } catch (error) {
      if (axios.isCancel(error)) {
        item.state = 'cancelled'
      } else {
        item.state = 'failed'
        const apiError = toApiError(error, t('common.genericError'))
        const max = useAuthStore().user?.plan.max_file_size_bytes ?? 0
        item.error = apiError.errors.file?.[0]
          ?? (apiError.status === 413 ? t('upload.tooLarge', { size: formatBytes(max, i18n.global.locale.value) }) : apiError.message)
      }
    } finally {
      pump()
    }
  }

  function cancel(id: number) {
    const item = items.value.find((i) => i.id === id)
    if (!item) return
    if (item.state === 'uploading') item.controller.abort()
    if (item.state === 'queued') item.state = 'cancelled'
  }

  function clearFinished() {
    items.value = items.value.filter((i) => i.state === 'queued' || i.state === 'uploading')
    if (items.value.length === 0) panelOpen.value = false
  }

  return { items, panelOpen, active, doneCount, add, cancel, clearFinished }
})
