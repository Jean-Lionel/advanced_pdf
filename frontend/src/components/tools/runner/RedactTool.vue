<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PDFDocumentProxy, RenderTask } from 'pdfjs-dist'
import { PDFDocument } from 'pdf-lib'
import AppButton from '@/components/ui/AppButton.vue'
import { documentsApi } from '@/api'
import { useToolDocument } from '@/composables/useToolDocument'
import { PDFJS_ASSETS, pdfjs } from '@/lib/pdfjs'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import DocumentPicker from './DocumentPicker.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import type { DocumentItem } from '@/types'
import { useRouter } from 'vue-router'

type Redaction = { x: number; y: number; width: number; height: number }
type Point = { x: number; y: number }

const PREVIEW_SCALE = 1.5
const OUTPUT_SCALE = 3
const MAX_PAGE_PIXELS = 24_000_000
const MAX_TOTAL_PIXELS = 120_000_000

const props = defineProps<{ mode: 'redact-pdf' | 'flatten-pdf'; initialDocumentId?: string }>()
const { t } = useI18n()
const { document: selectedDocument } = useToolDocument(props.initialDocumentId)
const library = useLibraryStore()
const ui = useUiStore()
const router = useRouter()

const pdf = shallowRef<PDFDocumentProxy | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const maskCanvas = ref<HTMLCanvasElement | null>(null)
const page = ref(1)
const pageCount = ref(0)
const picking = ref(false)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const redactions = ref<Record<number, Redaction[]>>({})
const draft = ref<Redaction | null>(null)

let loadingTask: ReturnType<typeof pdfjs.getDocument> | null = null
let renderTask: RenderTask | null = null
let requestId = 0
let pointerStart: Point | null = null
const previewDimensions = new Map<number, { width: number; height: number }>()

const totalRedactions = computed(() => Object.values(redactions.value).reduce((sum, items) => sum + items.length, 0))
const canDraw = computed(() =>
  props.mode === 'redact-pdf'
  &&
  !!pdf.value
  && !loading.value
  && !saving.value
  && !selectedDocument.value?.pdf.encrypted,
)
const canSave = computed(() =>
  !!pdf.value
  && (props.mode === 'flatten-pdf' || totalRedactions.value > 0)
  && !loading.value
  && !saving.value
  && !selectedDocument.value?.pdf.encrypted,
)

function clearPreview() {
  renderTask?.cancel()
  renderTask = null
  if (canvas.value) {
    canvas.value.width = 0
    canvas.value.height = 0
  }
  if (maskCanvas.value) {
    maskCanvas.value.width = 0
    maskCanvas.value.height = 0
  }
}

async function openDocument(item: DocumentItem) {
  const currentRequest = ++requestId
  loadingTask?.destroy()
  loadingTask = null
  pdf.value = null
  pageCount.value = 0
  page.value = 1
  redactions.value = {}
  previewDimensions.clear()
  error.value = ''
  clearPreview()
  loading.value = false

  if (item.pdf.encrypted || item.status === 'failed') {
    error.value = t('passwordTool.redaction.unlockFirst')
    return
  }

  loading.value = true
  try {
    const bytes = await documentsApi.content(item.id)
    if (currentRequest !== requestId) return
    const task = pdfjs.getDocument({ data: new Uint8Array(bytes), ...PDFJS_ASSETS })
    loadingTask = task
    const loaded = await task.promise
    if (currentRequest !== requestId) {
      await task.destroy()
      return
    }
    pdf.value = loaded
    pageCount.value = loaded.numPages
    await renderPage()
  } catch {
    if (currentRequest === requestId) error.value = t('passwordTool.redaction.loadError')
  } finally {
    if (currentRequest === requestId) loading.value = false
  }
}

async function renderPage() {
  const source = pdf.value
  if (!source) return
  await nextTick()
  if (!canvas.value || (props.mode === 'redact-pdf' && !maskCanvas.value)) return

  try {
    renderTask?.cancel()
    const pdfPage = await source.getPage(page.value)
    const viewport = pdfPage.getViewport({ scale: PREVIEW_SCALE })
    canvas.value.width = Math.ceil(viewport.width)
    canvas.value.height = Math.ceil(viewport.height)
    if (maskCanvas.value) {
      maskCanvas.value.width = canvas.value.width
      maskCanvas.value.height = canvas.value.height
    }
    previewDimensions.set(page.value, { width: canvas.value.width, height: canvas.value.height })
    renderTask = pdfPage.render({ canvas: canvas.value, viewport })
    await renderTask.promise
    if (props.mode === 'redact-pdf') renderMasks()
  } catch (renderError) {
    if ((renderError as { name?: string }).name !== 'RenderingCancelledException') {
      error.value = t('passwordTool.redaction.loadError')
    }
  }
}

function renderMasks() {
  const target = maskCanvas.value
  const context = target?.getContext('2d')
  if (!target || !context) return
  context.clearRect(0, 0, target.width, target.height)
  context.fillStyle = '#000000'
  for (const box of redactions.value[page.value] ?? []) {
    context.fillRect(box.x, box.y, box.width, box.height)
  }
  if (draft.value) {
    context.fillRect(draft.value.x, draft.value.y, draft.value.width, draft.value.height)
  }
}

function point(event: PointerEvent): Point | null {
  const target = maskCanvas.value
  if (!target) return null
  const bounds = target.getBoundingClientRect()
  return {
    x: Math.max(0, Math.min(target.width, (event.clientX - bounds.left) * target.width / bounds.width)),
    y: Math.max(0, Math.min(target.height, (event.clientY - bounds.top) * target.height / bounds.height)),
  }
}

function startSelection(event: PointerEvent) {
  if (!canDraw.value || !maskCanvas.value) return
  pointerStart = point(event)
  if (!pointerStart) return
  maskCanvas.value.setPointerCapture(event.pointerId)
  draft.value = { x: pointerStart.x, y: pointerStart.y, width: 0, height: 0 }
}

function moveSelection(event: PointerEvent) {
  if (!pointerStart) return
  const current = point(event)
  if (!current) return
  draft.value = {
    x: Math.min(pointerStart.x, current.x),
    y: Math.min(pointerStart.y, current.y),
    width: Math.abs(current.x - pointerStart.x),
    height: Math.abs(current.y - pointerStart.y),
  }
  renderMasks()
}

function finishSelection() {
  if (draft.value && draft.value.width >= 4 && draft.value.height >= 4) {
    redactions.value[page.value] = [...(redactions.value[page.value] ?? []), draft.value]
  }
  pointerStart = null
  draft.value = null
  renderMasks()
}

function undoRedaction() {
  const boxes = redactions.value[page.value] ?? []
  redactions.value[page.value] = boxes.slice(0, -1)
  renderMasks()
}

async function buildRedactedPdf(): Promise<File> {
  const source = pdf.value
  if (!source) throw new Error('No PDF is loaded.')
  const output = await PDFDocument.create()
  output.setProducer('Advanced PDF')
  let totalPixels = 0

  for (let pageNumber = 1; pageNumber <= source.numPages; pageNumber++) {
    const sourcePage = await source.getPage(pageNumber)
    const viewport = sourcePage.getViewport({ scale: OUTPUT_SCALE })
    const pixelWidth = Math.ceil(viewport.width)
    const pixelHeight = Math.ceil(viewport.height)
    const pagePixels = pixelWidth * pixelHeight
    totalPixels += pagePixels
    if (pagePixels > MAX_PAGE_PIXELS || totalPixels > MAX_TOTAL_PIXELS) {
      throw new RangeError('Page resolution exceeds the safe raster limit.')
    }

    const pageCanvas = window.document.createElement('canvas')
    pageCanvas.width = pixelWidth
    pageCanvas.height = pixelHeight
    try {
      const context = pageCanvas.getContext('2d')
      if (!context) throw new Error('Canvas rendering is unavailable.')

      context.fillStyle = '#ffffff'
      context.fillRect(0, 0, pixelWidth, pixelHeight)
      await sourcePage.render({ canvas: pageCanvas, viewport, background: 'rgb(255, 255, 255)' }).promise

      const preview = previewDimensions.get(pageNumber)
      for (const box of redactions.value[pageNumber] ?? []) {
        const ratioX = preview ? pixelWidth / preview.width : OUTPUT_SCALE / PREVIEW_SCALE
        const ratioY = preview ? pixelHeight / preview.height : OUTPUT_SCALE / PREVIEW_SCALE
        context.fillStyle = '#000000'
        context.fillRect(box.x * ratioX, box.y * ratioY, box.width * ratioX, box.height * ratioY)
      }

      const blob = await new Promise<Blob>((resolve, reject) => {
        pageCanvas.toBlob((result) => result ? resolve(result) : reject(new Error('Could not encode the redacted page.')), 'image/png')
      })
      const image = await output.embedPng(new Uint8Array(await blob.arrayBuffer()))
      const outputPage = output.addPage([viewport.width / OUTPUT_SCALE, viewport.height / OUTPUT_SCALE])
      outputPage.drawImage(image, {
        x: 0,
        y: 0,
        width: viewport.width / OUTPUT_SCALE,
        height: viewport.height / OUTPUT_SCALE,
      })
    } finally {
      pageCanvas.width = 0
      pageCanvas.height = 0
    }
  }

  const bytes = await output.save()
  const fileBuffer = new Uint8Array(bytes.byteLength)
  fileBuffer.set(bytes)
  const suffix = props.mode === 'redact-pdf' ? 'redacted' : 'flattened'
  const filename = `${selectedDocument.value?.name.replace(/\.pdf$/i, '') ?? 'document'} - ${suffix}.pdf`
  return new File([fileBuffer.buffer], filename, { type: 'application/pdf' })
}

async function save() {
  if (!selectedDocument.value || !canSave.value) return
  saving.value = true
  error.value = ''
  try {
    const file = await buildRedactedPdf()
    const saved = await documentsApi.upload(file, selectedDocument.value.folder_id, () => {})
    library.documentsChanged()
    ui.toast(t(`passwordTool.${props.mode}.saved`), 'success', {
      label: t('documents.actions.open'),
      run: () => void router.push(`/documents/${saved.id}`),
    })
  } catch (cause) {
    error.value = cause instanceof RangeError
      ? t('passwordTool.redaction.resolutionError')
      : t(`passwordTool.${props.mode}.saveError`)
  } finally {
    saving.value = false
  }
}

function select(items: DocumentItem[]) {
  selectedDocument.value = items[0] ?? selectedDocument.value
}

watch(selectedDocument, (item) => {
  if (item) void openDocument(item)
}, { immediate: true })

watch(page, () => void renderPage())

onBeforeUnmount(() => {
  requestId++
  renderTask?.cancel()
  loadingTask?.destroy()
})
</script>

<template>
  <div class="grid gap-5 xl:grid-cols-[minmax(0,1.3fr)_minmax(320px,0.7fr)]">
    <section class="card min-w-0 p-4 sm:p-5">
      <div v-if="selectedDocument" class="mb-4">
        <SelectedDocument :document="selectedDocument" @change="picking = true" />
      </div>
      <PickPrompt v-else :text="t('passwordTool.redaction.pickHint')" @pick="picking = true" />

      <div v-if="loading" class="py-12 text-center text-sm text-ink-muted">{{ t('passwordTool.redaction.loading') }}</div>
      <template v-else-if="pdf && pageCount">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <AppButton variant="secondary" size="sm" :disabled="page <= 1" @click="page--">{{ t('passwordTool.redaction.previous') }}</AppButton>
            <span class="text-sm tabular-nums text-ink-muted">{{ t('passwordTool.redaction.page', { page, pages: pageCount }) }}</span>
            <AppButton variant="secondary" size="sm" :disabled="page >= pageCount" @click="page++">{{ t('passwordTool.redaction.next') }}</AppButton>
          </div>
          <AppButton v-if="mode === 'redact-pdf'" variant="ghost" size="sm" :disabled="!(redactions[page]?.length)" @click="undoRedaction">{{ t('passwordTool.redaction.undo') }}</AppButton>
        </div>

        <div class="max-h-[68vh] overflow-auto rounded-lg bg-canvas p-3">
          <div class="relative mx-auto w-fit max-w-full">
            <canvas ref="canvas" class="block h-auto max-h-[64vh] max-w-full bg-white shadow-pop" />
            <canvas
              v-if="mode === 'redact-pdf'"
              ref="maskCanvas"
              class="absolute inset-0 h-full w-full touch-none cursor-crosshair"
              :aria-label="t('passwordTool.redaction.drawHint')"
              @pointerdown="startSelection"
              @pointermove="moveSelection"
              @pointerup="finishSelection"
              @pointercancel="finishSelection"
            />
          </div>
        </div>
        <p class="mt-3 text-xs text-ink-muted">{{ t(`passwordTool.${mode}.drawHint`) }}</p>
        <p v-if="mode === 'redact-pdf'" class="mt-1 text-xs font-medium text-ink">{{ t('passwordTool.redaction.count', { n: totalRedactions }, totalRedactions) }}</p>
      </template>

      <p v-if="error" class="mt-4 rounded-md bg-danger-50 px-3 py-2.5 text-[13px] text-danger" role="alert">{{ error }}</p>
    </section>

    <aside class="card h-fit p-5 sm:p-6">
      <h2 class="section-title">{{ t(`passwordTool.${mode}.title`) }}</h2>
      <p class="mt-2 text-sm leading-6 text-ink-muted">{{ t(`passwordTool.${mode}.notice`) }}</p>
      <p class="mt-4 rounded-lg bg-warning-50 p-3 text-xs leading-5 text-ink-muted">{{ t(`passwordTool.${mode}.rasterHint`) }}</p>
      <AppButton class="mt-5" block :loading="saving" :disabled="!canSave" @click="save">{{ t(`passwordTool.${mode}.save`) }}</AppButton>
    </aside>

    <DocumentPicker :open="picking" @close="picking = false" @select="select" />
  </div>
</template>
