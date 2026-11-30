import { ref, watch } from 'vue'
import { documentsApi } from '@/api'
import { loadPdf } from '@/lib/pdfjs'
import type { DocumentItem } from '@/types'

/**
 * The document a single-input tool works on, plus its real page count (read with PDF.js,
 * so it is known even before the server finished analysing a fresh upload).
 */
export function useToolDocument(initialId?: string) {
  const document = ref<DocumentItem | null>(null)
  const pageCount = ref(0)
  const loadError = ref(false)

  watch(document, async (doc) => {
    pageCount.value = 0
    loadError.value = false
    if (!doc) return
    if (doc.kind !== 'pdf') {
      pageCount.value = 1
      return
    }
    try {
      pageCount.value = (await loadPdf(doc.file_url)).numPages
    } catch {
      loadError.value = true
    }
  })

  if (initialId) {
    documentsApi.get(initialId).then(
      (doc) => {
        if (!doc.deleted_at) document.value = doc
      },
      () => undefined,
    )
  }

  return { document, pageCount, loadError }
}
