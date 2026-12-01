<script setup lang="ts">
import { computed, onBeforeUnmount, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PDFPageProxy } from 'pdfjs-dist'
import { documentsApi } from '@/api'
import { useToolDocument } from '@/composables/useToolDocument'
import { comparePixelData } from '@/lib/pdfCompare'
import { PDFJS_ASSETS, pdfjs } from '@/lib/pdfjs'
import type { DocumentItem } from '@/types'
import AppButton from '@/components/ui/AppButton.vue'
import DocumentPicker from './DocumentPicker.vue'
import SelectedDocument from './SelectedDocument.vue'

const MAX_PAGES = 100
const CANVAS_WIDTH = 720
const CANVAS_HEIGHT = 900
const RENDER_MAX_WIDTH = 680
const RENDER_MAX_HEIGHT = 860

type PageDifference = { page: number; differencePercent: number; changedPixels: number; totalPixels: number }
const props = defineProps<{ initialDocumentId?: string }>()
const { t } = useI18n()
const { document: firstDocument } = useToolDocument(props.initialDocumentId)
const secondDocument = shallowRef<DocumentItem | null>(null)
const picking = ref(false)
const pickerTarget = ref<'first' | 'second'>('first')
const comparing = ref(false)
const error = ref('')
const results = ref<PageDifference[]>([])
const currentPage = ref(1)
const currentDifference = computed(() => results.value.find((item) => item.page === currentPage.value))
const canCompare = computed(() =>
  !!firstDocument.value
  && !!secondDocument.value
  && firstDocument.value.kind === 'pdf'
  && secondDocument.value.kind === 'pdf'
  && !firstDocument.value.pdf.encrypted
  && !secondDocument.value.pdf.encrypted
  && firstDocument.value.status !== 'failed'
  && secondDocument.value.status !== 'failed'
  && !comparing.value,
)

let activeTasks: ReturnType<typeof pdfjs.getDocument>[] = []

function openPicker(target: 'first' | 'second') {
  pickerTarget.value = target
  picking.value = true
}

function select(items: DocumentItem[]) {
  const item = items[0]
  if (!item) return
  if (pickerTarget.value === 'first') firstDocument.value = item
  else secondDocument.value = item
  results.value = []
  error.value = ''
}

async function renderPage(page: PDFPageProxy): Promise<Uint8ClampedArray> {
  const viewport = page.getViewport({ scale: 1 })
  const scale = Math.min(RENDER_MAX_WIDTH / viewport.width, RENDER_MAX_HEIGHT / viewport.height)
  const scaledViewport = page.getViewport({ scale })
  const pageCanvas = window.document.createElement('canvas')
  pageCanvas.width = Math.ceil(scaledViewport.width)
  pageCanvas.height = Math.ceil(scaledViewport.height)
  await page.render({ canvas: pageCanvas, viewport: scaledViewport, background: 'rgb(255, 255, 255)' }).promise

  const normalized = window.document.createElement('canvas')
  normalized.width = CANVAS_WIDTH
  normalized.height = CANVAS_HEIGHT
  const context = normalized.getContext('2d')
  if (!context) throw new Error('Canvas rendering is unavailable.')
  context.fillStyle = '#ffffff'
  context.fillRect(0, 0, CANVAS_WIDTH, CANVAS_HEIGHT)
  context.drawImage(
    pageCanvas,
    Math.round((CANVAS_WIDTH - pageCanvas.width) / 2),
    Math.round((CANVAS_HEIGHT - pageCanvas.height) / 2),
  )
  pageCanvas.width = 0
  pageCanvas.height = 0
  const pixels = context.getImageData(0, 0, CANVAS_WIDTH, CANVAS_HEIGHT).data
  normalized.width = 0
  normalized.height = 0
  return pixels
}

async function compare() {
  if (!firstDocument.value || !secondDocument.value || !canCompare.value) return
  comparing.value = true
  error.value = ''
  results.value = []
  currentPage.value = 1
  try {
    const [firstBytes, secondBytes] = await Promise.all([
      documentsApi.content(firstDocument.value.id),
      documentsApi.content(secondDocument.value.id),
    ])
    const firstTask = pdfjs.getDocument({ data: new Uint8Array(firstBytes), ...PDFJS_ASSETS })
    const secondTask = pdfjs.getDocument({ data: new Uint8Array(secondBytes), ...PDFJS_ASSETS })
    activeTasks = [firstTask, secondTask]
    const [firstPdf, secondPdf] = await Promise.all([firstTask.promise, secondTask.promise])
    const pageTotal = Math.max(firstPdf.numPages, secondPdf.numPages)
    if (pageTotal > MAX_PAGES) throw new RangeError('The comparison page limit was exceeded.')

    const differences: PageDifference[] = []
    for (let pageNumber = 1; pageNumber <= pageTotal; pageNumber++) {
      if (pageNumber > firstPdf.numPages || pageNumber > secondPdf.numPages) {
        differences.push({
          page: pageNumber,
          differencePercent: 100,
          changedPixels: CANVAS_WIDTH * CANVAS_HEIGHT,
          totalPixels: CANVAS_WIDTH * CANVAS_HEIGHT,
        })
        continue
      }

      const [firstPage, secondPage] = await Promise.all([firstPdf.getPage(pageNumber), secondPdf.getPage(pageNumber)])
      const [firstPixels, secondPixels] = await Promise.all([renderPage(firstPage), renderPage(secondPage)])
      differences.push({ page: pageNumber, ...comparePixelData(firstPixels, secondPixels) })
    }

    results.value = differences
  } catch (cause) {
    error.value = cause instanceof RangeError && cause.message === 'The comparison page limit was exceeded.'
      ? t('comparePdf.pageLimit', { count: MAX_PAGES })
      : t('comparePdf.error')
  } finally {
    await Promise.all(activeTasks.map((task) => task.destroy()))
    activeTasks = []
    comparing.value = false
  }
}

onBeforeUnmount(() => {
  for (const task of activeTasks) void task.destroy()
})
</script>

<template>
  <div class="grid gap-5 xl:grid-cols-[minmax(0,1.3fr)_minmax(320px,0.7fr)]">
    <section class="space-y-4">
      <div class="card space-y-4 p-5">
        <div>
          <p class="mb-2 text-[13px] font-medium">{{ t('comparePdf.first') }}</p>
          <SelectedDocument v-if="firstDocument" :document="firstDocument" @change="openPicker('first')" />
          <AppButton v-else variant="secondary" @click="openPicker('first')">{{ t('runner.pickDocument') }}</AppButton>
        </div>
        <div>
          <p class="mb-2 text-[13px] font-medium">{{ t('comparePdf.second') }}</p>
          <SelectedDocument v-if="secondDocument" :document="secondDocument" @change="openPicker('second')" />
          <AppButton v-else variant="secondary" @click="openPicker('second')">{{ t('runner.pickDocument') }}</AppButton>
        </div>
        <p v-if="error" class="rounded-md bg-danger-50 px-3 py-2 text-[13px] text-danger" role="alert">{{ error }}</p>
      </div>

      <div v-if="results.length" class="card p-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
          <h2 class="section-title">{{ t('comparePdf.results') }}</h2>
          <div class="flex items-center gap-2">
            <AppButton variant="secondary" size="sm" :disabled="currentPage <= 1" @click="currentPage--">{{ t('comparePdf.previous') }}</AppButton>
            <span class="text-sm tabular-nums text-ink-muted">{{ t('comparePdf.page', { page: currentPage, pages: results.length }) }}</span>
            <AppButton variant="secondary" size="sm" :disabled="currentPage >= results.length" @click="currentPage++">{{ t('comparePdf.next') }}</AppButton>
          </div>
        </div>
        <p v-if="currentDifference" class="text-2xl font-semibold tabular-nums text-primary-700">
          {{ currentDifference.differencePercent }}%
          <span class="text-sm font-normal text-ink-muted">{{ t('comparePdf.differentPixels') }}</span>
        </p>
        <ul class="mt-4 grid gap-2 sm:grid-cols-2">
          <li v-for="result in results" :key="result.page">
            <button type="button" class="flex w-full items-center justify-between rounded-md bg-canvas px-3 py-2 text-sm" @click="currentPage = result.page">
              <span>{{ t('comparePdf.pageLabel', { page: result.page }) }}</span>
              <span class="font-medium tabular-nums">{{ result.differencePercent }}%</span>
            </button>
          </li>
        </ul>
      </div>
    </section>

    <aside class="card h-fit p-5 sm:p-6">
      <h2 class="section-title">{{ t('tools.compare-pdf.name') }}</h2>
      <p class="mt-2 text-sm leading-6 text-ink-muted">{{ t('comparePdf.hint') }}</p>
      <p class="mt-4 rounded-lg bg-warning-50 p-3 text-xs leading-5 text-ink-muted">{{ t('comparePdf.notice') }}</p>
      <AppButton class="mt-5" block :loading="comparing" :disabled="!canCompare" @click="compare">{{ t('comparePdf.run') }}</AppButton>
    </aside>

    <DocumentPicker :open="picking" @close="picking = false" @select="select" />
  </div>
</template>
