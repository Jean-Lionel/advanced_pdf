<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { PDFDocument } from 'pdf-lib'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import { documentsApi } from '@/api'
import { useToolDocument } from '@/composables/useToolDocument'
import {
  addPdfHeadersFooters,
  addPdfPageNumbers,
  addBatesNumbers,
  createNUpPdf,
  cropPdfPages,
  createPdfBookmarks,
  readPdfMetadata,
  resizePdfPages,
  removePdfAnnotations,
  updatePdfMetadata,
} from '@/lib/pdfDocumentTools'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import type { DocumentItem } from '@/types'
import type { AnnotationCategory, BatesOptions, PdfBookmark, PdfMetadata, PdfPageMargins, PdfPageSize } from '@/lib/pdfDocumentTools'
import { useRouter } from 'vue-router'
import DocumentPicker from './DocumentPicker.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import ToolLayout from './ToolLayout.vue'

type ToolMode =
  | 'remove-annotations' | 'edit-metadata' | 'create-bookmarks' | 'add-page-numbers' | 'header-footer'
  | 'crop-pdf' | 'resize-pages' | 'n-up-pdf' | 'bates-numbering'
const props = defineProps<{ mode: ToolMode; initialDocumentId?: string }>()
const { t } = useI18n()
const { document: selectedDocument, pageCount } = useToolDocument(props.initialDocumentId)
const library = useLibraryStore()
const ui = useUiStore()
const router = useRouter()

const picking = ref(false)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const sourceBytes = ref<ArrayBuffer | null>(null)
const metadata = ref<PdfMetadata>({ title: '', author: '', subject: '', keywords: '', creator: '' })
const bookmarks = ref<PdfBookmark[]>([{ title: '', page: 1 }])
const pageNumberFormat = ref('Page {page} of {pages}')
const pageNumberPosition = ref<'bottom-center' | 'bottom-right' | 'top-center'>('bottom-center')
const headerFooter = ref({
  headerLeft: '',
  headerCenter: '',
  headerRight: '',
  footerLeft: '',
  footerCenter: '',
  footerRight: '',
})
const cropMargins = ref<PdfPageMargins>({ top: 0, right: 0, bottom: 0, left: 0 })
const pageSize = ref<PdfPageSize>('a4')
const pageLandscape = ref(false)
const pagesPerSheet = ref<2 | 4 | 6 | 9>(4)
const bates = ref<BatesOptions>({ prefix: '', start: 1, digits: 6, position: 'bottom-right' })
const categories = ['comments', 'markup', 'drawings', 'links', 'forms'] as const
const marginSides = ['top', 'right', 'bottom', 'left'] as const
const selectedCategories = ref<AnnotationCategory[]>(['comments', 'markup', 'drawings'])
let requestId = 0

const canSave = computed(() => {
  const document = selectedDocument.value
  if (!document || document.status === 'failed' || document.pdf.encrypted || loading.value || saving.value || !sourceBytes.value) return false
  if (props.mode === 'remove-annotations') return selectedCategories.value.length > 0
  if (props.mode === 'create-bookmarks') {
    return bookmarks.value.some((bookmark) =>
      bookmark.title.trim()
      && Number.isInteger(bookmark.page)
      && bookmark.page >= 1
      && bookmark.page <= pageCount.value,
    )
  }
  if (props.mode === 'add-page-numbers') return !!pageNumberFormat.value.trim()
  if (props.mode === 'header-footer') return Object.values(headerFooter.value).some((value) => value.trim())
  if (props.mode === 'crop-pdf') {
    const margins = Object.values(cropMargins.value)
    return margins.some((value) => value > 0) && margins.every((value) => Number.isFinite(value) && value >= 0)
  }
  if (props.mode === 'bates-numbering') {
    return Number.isSafeInteger(bates.value.start) && bates.value.start > 0
      && Number.isInteger(bates.value.digits) && bates.value.digits >= 1 && bates.value.digits <= 12
      && Number.isSafeInteger(bates.value.start + pageCount.value - 1)
  }
  return true
})

async function loadDocument(item: DocumentItem) {
  const request = ++requestId
  loading.value = false
  sourceBytes.value = null
  error.value = ''
  metadata.value = { title: '', author: '', subject: '', keywords: '', creator: '' }
  bookmarks.value = [{ title: '', page: 1 }]
  pageNumberFormat.value = 'Page {page} of {pages}'
  headerFooter.value = { headerLeft: '', headerCenter: '', headerRight: '', footerLeft: '', footerCenter: '', footerRight: '' }
  cropMargins.value = { top: 0, right: 0, bottom: 0, left: 0 }
  pageSize.value = 'a4'
  pageLandscape.value = false
  pagesPerSheet.value = 4
  bates.value = { prefix: '', start: 1, digits: 6, position: 'bottom-right' }
  if (item.pdf.encrypted || item.status === 'failed') {
    error.value = t('pdfDocumentTool.loadError')
    return
  }

  loading.value = true
  try {
    const bytes = await documentsApi.content(item.id)
    if (request !== requestId) return
    const pdf = await PDFDocument.load(bytes)
    if (request !== requestId) return
    sourceBytes.value = bytes
    metadata.value = readPdfMetadata(pdf)
  } catch {
    if (request === requestId) error.value = t('pdfDocumentTool.loadError')
  } finally {
    if (request === requestId) loading.value = false
  }
}

function select(items: DocumentItem[]) {
  selectedDocument.value = items[0] ?? selectedDocument.value
}

function addBookmark() {
  bookmarks.value.push({ title: '', page: 1 })
}

function saveFilename(name: string) {
  const suffix = props.mode === 'remove-annotations' ? 'annotations removed'
    : props.mode === 'edit-metadata' ? 'metadata'
      : props.mode === 'create-bookmarks' ? 'bookmarked'
        : props.mode === 'add-page-numbers' ? 'numbered'
          : props.mode === 'header-footer' ? 'header-footer'
            : props.mode === 'crop-pdf' ? 'cropped'
              : props.mode === 'resize-pages' ? 'resized'
                : props.mode === 'n-up-pdf' ? 'n-up'
                  : 'bates'
  return `${name.replace(/\.pdf$/i, '')} - ${suffix}.pdf`
}

async function save() {
  const document = selectedDocument.value
  const bytes = sourceBytes.value
  if (!document || !bytes || !canSave.value) return

  saving.value = true
  error.value = ''
  try {
    let output: Uint8Array
    if (props.mode === 'remove-annotations') {
      const result = await removePdfAnnotations(bytes, selectedCategories.value)
      if (result.removed === 0) {
        ui.toast(t('pdfDocumentTool.noAnnotations'), 'info')
        return
      }
      output = result.bytes
    } else if (props.mode === 'edit-metadata') {
      output = await updatePdfMetadata(bytes, metadata.value)
    } else if (props.mode === 'create-bookmarks') {
      output = await createPdfBookmarks(bytes, bookmarks.value)
    } else if (props.mode === 'add-page-numbers') {
      output = await addPdfPageNumbers(bytes, { format: pageNumberFormat.value, position: pageNumberPosition.value })
    } else if (props.mode === 'header-footer') {
      output = await addPdfHeadersFooters(bytes, headerFooter.value)
    } else if (props.mode === 'crop-pdf') {
      output = await cropPdfPages(bytes, cropMargins.value)
    } else if (props.mode === 'resize-pages') {
      output = await resizePdfPages(bytes, pageSize.value, pageLandscape.value)
    } else if (props.mode === 'n-up-pdf') {
      output = await createNUpPdf(bytes, pagesPerSheet.value)
    } else {
      output = await addBatesNumbers(bytes, bates.value)
    }

    const fileBuffer = new Uint8Array(output.byteLength)
    fileBuffer.set(output)
    const file = new File([fileBuffer.buffer], saveFilename(document.name), { type: 'application/pdf' })
    const saved = await documentsApi.upload(file, document.folder_id, () => {})
    library.documentsChanged()
    ui.toast(t('pdfDocumentTool.saved'), 'success', {
      label: t('documents.actions.open'),
      run: () => void router.push(`/documents/${saved.id}`),
    })
  } catch (cause) {
    error.value = cause instanceof RangeError && props.mode === 'crop-pdf'
      ? t('pdfDocumentTool.invalidCrop')
      : cause instanceof RangeError && props.mode === 'create-bookmarks'
        ? t('pdfDocumentTool.invalidBookmark')
        : cause instanceof RangeError && props.mode === 'bates-numbering'
          ? t('pdfDocumentTool.invalidBates')
        : t('pdfDocumentTool.saveError')
  } finally {
    saving.value = false
  }
}

watch(selectedDocument, (item) => {
  if (item) void loadDocument(item)
  else {
    requestId++
    sourceBytes.value = null
  }
}, { immediate: true })
</script>

<template>
  <ToolLayout :can-run="canSave" :busy="loading || saving" :run-label="t(`pdfDocumentTool.${mode}.save`)" @run="save">
    <div v-if="selectedDocument" class="space-y-4">
      <SelectedDocument :document="selectedDocument" @change="picking = true" />
      <div class="card space-y-4 p-5">
        <p class="text-sm leading-6 text-ink-muted">{{ t(`pdfDocumentTool.${mode}.hint`) }}</p>

        <template v-if="mode === 'remove-annotations'">
          <label v-for="category in categories" :key="category" class="flex items-center gap-2 text-sm">
            <input v-model="selectedCategories" type="checkbox" :value="category" class="size-4 accent-primary-600" />
            {{ t(`pdfDocumentTool.annotationCategories.${category}`) }}
          </label>
        </template>

        <template v-else-if="mode === 'edit-metadata'">
          <AppInput v-model="metadata.title" :label="t('pdfDocumentTool.metadata.title')" maxlength="240" />
          <AppInput v-model="metadata.author" :label="t('pdfDocumentTool.metadata.author')" maxlength="240" />
          <AppInput v-model="metadata.subject" :label="t('pdfDocumentTool.metadata.subject')" maxlength="500" />
          <AppInput v-model="metadata.keywords" :label="t('pdfDocumentTool.metadata.keywords')" maxlength="500" />
          <AppInput v-model="metadata.creator" :label="t('pdfDocumentTool.metadata.creator')" maxlength="240" />
        </template>

        <template v-else-if="mode === 'create-bookmarks'">
          <div v-for="(bookmark, index) in bookmarks" :key="index" class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_120px_auto]">
            <AppInput v-model="bookmark.title" :label="t('pdfDocumentTool.bookmarkTitle')" maxlength="200" />
            <label class="block space-y-1.5 text-[13px] font-medium text-ink">
              <span>{{ t('pdfDocumentTool.bookmarkPage') }}</span>
              <input v-model.number="bookmark.page" type="number" min="1" :max="pageCount" class="field" />
            </label>
            <AppButton v-if="bookmarks.length > 1" class="self-end" variant="ghost" size="sm" @click="bookmarks.splice(index, 1)">{{ t('pdfDocumentTool.removeBookmark') }}</AppButton>
          </div>
          <AppButton variant="secondary" size="sm" @click="addBookmark">{{ t('pdfDocumentTool.addBookmark') }}</AppButton>
          <p class="text-xs text-ink-muted">{{ t('pdfDocumentTool.pageCount', { count: pageCount }) }}</p>
        </template>

        <template v-else-if="mode === 'add-page-numbers'">
          <AppInput v-model="pageNumberFormat" :label="t('pdfDocumentTool.pageNumberFormat')" maxlength="120" />
          <p class="text-xs text-ink-muted">{{ t('pdfDocumentTool.pageNumberTokens') }}</p>
          <label class="block space-y-1.5 text-[13px] font-medium text-ink">
            <span>{{ t('pdfDocumentTool.pageNumberPosition') }}</span>
            <select v-model="pageNumberPosition" class="field">
              <option value="bottom-center">{{ t('pdfDocumentTool.positions.bottomCenter') }}</option>
              <option value="bottom-right">{{ t('pdfDocumentTool.positions.bottomRight') }}</option>
              <option value="top-center">{{ t('pdfDocumentTool.positions.topCenter') }}</option>
            </select>
          </label>
        </template>

        <template v-else-if="mode === 'crop-pdf'">
          <p class="text-xs text-ink-muted">{{ t('pdfDocumentTool.cropUnits') }}</p>
          <label v-for="side in marginSides" :key="side" class="block space-y-1.5 text-[13px] font-medium text-ink">
            <span>{{ t(`pdfDocumentTool.margins.${side}`) }}</span>
            <input v-model.number="cropMargins[side]" type="number" min="0" step="1" class="field" />
          </label>
        </template>

        <template v-else-if="mode === 'resize-pages'">
          <label class="block space-y-1.5 text-[13px] font-medium text-ink">
            <span>{{ t('pdfDocumentTool.targetSize') }}</span>
            <select v-model="pageSize" class="field">
              <option value="a4">A4</option>
              <option value="letter">Letter</option>
              <option value="a3">A3</option>
            </select>
          </label>
          <label class="flex items-center gap-2 text-sm">
            <input v-model="pageLandscape" type="checkbox" class="size-4 accent-primary-600" />
            {{ t('pdfDocumentTool.landscape') }}
          </label>
        </template>

        <template v-else-if="mode === 'n-up-pdf'">
          <label class="block space-y-1.5 text-[13px] font-medium text-ink">
            <span>{{ t('pdfDocumentTool.pagesPerSheet') }}</span>
            <select v-model.number="pagesPerSheet" class="field">
              <option :value="2">2</option><option :value="4">4</option><option :value="6">6</option><option :value="9">9</option>
            </select>
          </label>
        </template>

        <template v-else-if="mode === 'bates-numbering'">
          <AppInput v-model="bates.prefix" :label="t('pdfDocumentTool.batesPrefix')" maxlength="40" />
          <label class="block space-y-1.5 text-[13px] font-medium text-ink">
            <span>{{ t('pdfDocumentTool.batesStart') }}</span>
            <input v-model.number="bates.start" type="number" min="1" class="field" />
          </label>
          <label class="block space-y-1.5 text-[13px] font-medium text-ink">
            <span>{{ t('pdfDocumentTool.batesDigits') }}</span>
            <input v-model.number="bates.digits" type="number" min="1" max="12" class="field" />
          </label>
          <label class="block space-y-1.5 text-[13px] font-medium text-ink">
            <span>{{ t('pdfDocumentTool.batesPosition') }}</span>
            <select v-model="bates.position" class="field">
              <option value="bottom-right">{{ t('pdfDocumentTool.positions.bottomRight') }}</option>
              <option value="top-right">{{ t('pdfDocumentTool.positions.topRight') }}</option>
            </select>
          </label>
        </template>

        <template v-else>
          <AppInput v-model="headerFooter.headerLeft" :label="t('pdfDocumentTool.headerLeft')" maxlength="200" />
          <AppInput v-model="headerFooter.headerCenter" :label="t('pdfDocumentTool.headerCenter')" maxlength="200" />
          <AppInput v-model="headerFooter.headerRight" :label="t('pdfDocumentTool.headerRight')" maxlength="200" />
          <AppInput v-model="headerFooter.footerLeft" :label="t('pdfDocumentTool.footerLeft')" maxlength="200" />
          <AppInput v-model="headerFooter.footerCenter" :label="t('pdfDocumentTool.footerCenter')" maxlength="200" />
          <AppInput v-model="headerFooter.footerRight" :label="t('pdfDocumentTool.footerRight')" maxlength="200" />
          <p class="text-xs text-ink-muted">{{ t('pdfDocumentTool.pageNumberTokens') }}</p>
        </template>

        <p v-if="loading" class="text-sm text-ink-muted">{{ t('pdfDocumentTool.loading') }}</p>
        <p v-if="error" class="rounded-md bg-danger-50 px-3 py-2 text-[13px] text-danger" role="alert">{{ error }}</p>
      </div>
    </div>
    <PickPrompt v-else :text="t('runner.pickHint')" @pick="picking = true" />

    <template #options>
      <p class="text-xs leading-5 text-ink-muted">{{ t(`pdfDocumentTool.${mode}.notice`) }}</p>
    </template>
  </ToolLayout>

  <DocumentPicker :open="picking" @close="picking = false" @select="select" />
</template>
