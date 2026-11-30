import { defineStore } from 'pinia'
import { ref } from 'vue'
import { documentsApi } from '@/api'
import { toApiError } from '@/api/http'
import { i18n } from '@/i18n'
import type { DocumentItem } from '@/types'
import { useLibraryStore } from './library'
import { useUiStore } from './ui'

export type DocumentDialog = 'rename' | 'move' | 'tags'

/**
 * Actions available on a document from any screen (dashboard, lists, viewer).
 * Every change bumps the library revision so open lists refresh.
 */
export const useDocumentActions = defineStore('documentActions', () => {
  const dialog = ref<DocumentDialog | null>(null)
  const target = ref<DocumentItem | null>(null)

  const t = (key: string, params: Record<string, unknown> = {}) => i18n.global.t(key, params)
  const ui = () => useUiStore()
  const changed = () => useLibraryStore().documentsChanged()

  function fail(error: unknown) {
    ui().toast(toApiError(error, t('common.genericError')).message, 'error')
  }

  function openDialog(type: DocumentDialog, document: DocumentItem) {
    target.value = document
    dialog.value = type
  }

  function closeDialog() {
    dialog.value = null
  }

  function download(document: DocumentItem) {
    const link = window.document.createElement('a')
    link.href = document.download_url
    link.rel = 'noopener'
    link.click()
  }

  async function toggleFavorite(document: DocumentItem) {
    try {
      document.is_favorite = await documentsApi.toggleFavorite(document.id)
      changed()
    } catch (error) {
      fail(error)
    }
  }

  async function copyLink(document: DocumentItem) {
    try {
      const { url } = await documentsApi.temporaryLink(document.id)
      await navigator.clipboard.writeText(new URL(url, window.location.origin).toString())
      ui().toast(t('documents.toasts.linkCopied'))
    } catch (error) {
      fail(error)
    }
  }

  async function trash(document: DocumentItem) {
    try {
      await documentsApi.trash(document.id)
      changed()
      ui().toast(t('documents.toasts.trashed'), 'success', {
        label: t('documents.toasts.undo'),
        run: () => void restore(document, true),
      })
    } catch (error) {
      fail(error)
    }
  }

  async function restore(document: DocumentItem, silent = false) {
    try {
      await documentsApi.restore(document.id)
      changed()
      if (!silent) ui().toast(t('documents.toasts.restored'))
    } catch (error) {
      fail(error)
    }
  }

  async function destroy(document: DocumentItem): Promise<boolean> {
    const ok = await ui().confirm({
      title: t('documents.actions.deleteForever'),
      message: t('documents.deleteForeverConfirm', { name: document.name }),
      confirmLabel: t('common.delete'),
      danger: true,
    })
    if (!ok) return false
    try {
      await documentsApi.destroy(document.id)
      changed()
      ui().toast(t('documents.toasts.deleted'))
      return true
    } catch (error) {
      fail(error)
      return false
    }
  }

  async function rename(name: string) {
    if (!target.value) return
    const updated = await documentsApi.update(target.value.id, { name })
    Object.assign(target.value, updated)
    changed()
    ui().toast(t('documents.toasts.renamed'))
  }

  async function move(folderId: string | null) {
    if (!target.value) return
    const updated = await documentsApi.update(target.value.id, { folder_id: folderId })
    Object.assign(target.value, updated)
    changed()
    ui().toast(t('documents.toasts.moved'))
  }

  async function saveTags(tags: string[]) {
    if (!target.value) return
    const updated = await documentsApi.syncTags(target.value.id, tags)
    Object.assign(target.value, updated)
    changed()
    ui().toast(t('documents.toasts.tagsSaved'))
  }

  return { dialog, target, openDialog, closeDialog, download, toggleFavorite, copyLink, trash, restore, destroy, rename, move, saveTags }
})
