<script setup lang="ts">
import { computed, markRaw, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import * as pdfjs from 'pdfjs-dist'
import type { PDFDocumentProxy, PDFPageProxy, RenderTask } from 'pdfjs-dist'
import workerSrc from 'pdfjs-dist/build/pdf.worker.min.mjs?url'
import {
  ChevronLeft, ChevronRight, FileWarning, KeyRound, LoaderCircle, Maximize, Minimize,
  MoveHorizontal, PanelLeft, Scan, ZoomIn, ZoomOut,
} from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'

pdfjs.GlobalWorkerOptions.workerSrc = workerSrc

// Runtime assets copied to public/pdfjs by scripts/copy-pdfjs-assets.mjs.
const ASSETS = {
  standardFontDataUrl: '/pdfjs/standard_fonts/',
  cMapUrl: '/pdfjs/cmaps/',
  cMapPacked: true,
  wasmUrl: '/pdfjs/wasm/',
  iccUrl: '/pdfjs/iccs/',
}

const props = defineProps<{ url: string }>()
const emit = defineEmits<{ loaded: [pages: number] }>()
const { t } = useI18n()

type FitMode = 'width' | 'page' | 'custom'
const ZOOM_STEPS = [0.25, 0.5, 0.67, 0.75, 0.9, 1, 1.1, 1.25, 1.5, 1.75, 2, 2.5, 3, 4]
const GAP = 16

const root = ref<HTMLElement | null>(null)
const scroller = ref<HTMLElement | null>(null)
const pdf = shallowRef<PDFDocumentProxy | null>(null)
const sizes = ref<{ width: number; height: number }[]>([]) // page sizes at scale 1, in CSS px
const scale = ref(1)
const fit = ref<FitMode>('width')
const current = ref(1)
const pageInput = ref('1')
const showThumbs = ref(window.matchMedia('(min-width: 768px)').matches)
const fullscreen = ref(false)
const state = ref<'loading' | 'ready' | 'password' | 'failed'>('loading')
const password = ref('')
const passwordError = ref('')
const unlocking = ref(false)

const pageCanvases = new Map<number, HTMLCanvasElement>()
const thumbCanvases = new Map<number, HTMLCanvasElement>()
const renderedScale = new Map<number, number>()
const renderTasks = new Map<number, RenderTask>()
const thumbsDone = new Set<number>()
let pageObserver: IntersectionObserver | null = null
let thumbObserver: IntersectionObserver | null = null
let loadingTask: ReturnType<typeof pdfjs.getDocument> | null = null

const numPages = computed(() => sizes.value.length)
const percent = computed(() => Math.round(scale.value * 100))

// ---------- Loading ----------
async function open(withPassword?: string) {
  await destroy()
  state.value = 'loading'
  loadingTask = pdfjs.getDocument({ url: props.url, withCredentials: true, password: withPassword, ...ASSETS })
  try {
    const doc = await loadingTask.promise
    pdf.value = markRaw(doc)
    const list: { width: number; height: number }[] = []
    for (let i = 1; i <= doc.numPages; i++) {
      const page = await doc.getPage(i)
      const vp = page.getViewport({ scale: 1 })
      list.push({ width: vp.width, height: vp.height })
    }
    sizes.value = list
    state.value = 'ready'
    emit('loaded', doc.numPages)
    await nextTick()
    applyFit()
    observe()
  } catch (error) {
    const name = (error as { name?: string }).name
    if (name === 'PasswordException') {
      state.value = 'password'
      passwordError.value = withPassword ? t('viewer.wrongPassword') : ''
    } else {
      state.value = 'failed'
    }
  }
}

async function unlock() {
  unlocking.value = true
  await open(password.value)
  unlocking.value = false
}

async function destroy() {
  pageObserver?.disconnect()
  thumbObserver?.disconnect()
  renderTasks.forEach((task) => task.cancel())
  renderTasks.clear()
  renderedScale.clear()
  thumbsDone.clear()
  await loadingTask?.destroy()
  loadingTask = null
  pdf.value = null
}

// ---------- Rendering ----------
async function renderPage(n: number) {
  const doc = pdf.value
  const canvas = pageCanvases.get(n)
  if (!doc || !canvas || renderedScale.get(n) === scale.value) return
  renderTasks.get(n)?.cancel()
  const page: PDFPageProxy = await doc.getPage(n)
  const dpr = Math.min(window.devicePixelRatio || 1, 2)
  const viewport = page.getViewport({ scale: scale.value })
  canvas.width = Math.floor(viewport.width * dpr)
  canvas.height = Math.floor(viewport.height * dpr)
  const task = page.render({ canvas, viewport, transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : undefined })
  renderTasks.set(n, task)
  try {
    await task.promise
    renderedScale.set(n, scale.value)
  } catch {
    /* cancelled by a newer render */
  } finally {
    if (renderTasks.get(n) === task) renderTasks.delete(n)
  }
}

async function renderThumb(n: number) {
  const doc = pdf.value
  const canvas = thumbCanvases.get(n)
  if (!doc || !canvas || thumbsDone.has(n)) return
  thumbsDone.add(n)
  const page = await doc.getPage(n)
  const base = page.getViewport({ scale: 1 })
  const viewport = page.getViewport({ scale: (120 * 2) / base.width })
  canvas.width = Math.floor(viewport.width)
  canvas.height = Math.floor(viewport.height)
  await page.render({ canvas, viewport }).promise.catch(() => thumbsDone.delete(n))
}

function observe() {
  pageObserver = new IntersectionObserver(
    (entries) => entries.forEach((e) => e.isIntersecting && void renderPage(Number((e.target as HTMLElement).dataset.page))),
    { root: scroller.value, rootMargin: '600px 0px' },
  )
  scroller.value?.querySelectorAll('[data-page]').forEach((el) => pageObserver!.observe(el))
  thumbObserver = new IntersectionObserver(
    (entries) => entries.forEach((e) => e.isIntersecting && void renderThumb(Number((e.target as HTMLElement).dataset.thumb))),
    { rootMargin: '300px 0px' },
  )
  root.value?.querySelectorAll('[data-thumb]').forEach((el) => thumbObserver!.observe(el))
}

function rerenderVisible() {
  renderedScale.clear()
  pageObserver?.disconnect()
  scroller.value?.querySelectorAll('[data-page]').forEach((el) => pageObserver?.observe(el))
}

// ---------- Zoom ----------
function applyFit() {
  const el = scroller.value
  const first = sizes.value[0]
  if (!el || !first) return
  const widest = Math.max(...sizes.value.map((s) => s.width))
  const availableW = el.clientWidth - GAP * 2
  const availableH = el.clientHeight - GAP * 2
  if (fit.value === 'width') setScale(Math.min(availableW / widest, 3), 'width')
  else if (fit.value === 'page') setScale(Math.min(availableW / first.width, availableH / first.height), 'page')
}

function setScale(value: number, mode: FitMode = 'custom') {
  const anchor = current.value
  scale.value = Math.max(0.25, Math.min(4, Math.round(value * 100) / 100))
  fit.value = mode
  rerenderVisible()
  void nextTick(() => goTo(anchor, false))
}

function zoom(direction: 1 | -1) {
  const next = direction > 0 ? ZOOM_STEPS.find((s) => s > scale.value + 0.001) : [...ZOOM_STEPS].reverse().find((s) => s < scale.value - 0.001)
  if (next) setScale(next)
}

// ---------- Navigation ----------
function pageTop(n: number) {
  let top = GAP
  for (let i = 0; i < n - 1; i++) top += sizes.value[i]!.height * scale.value + GAP
  return top
}

function goTo(n: number, smooth = true) {
  const target = Math.max(1, Math.min(numPages.value, n))
  scroller.value?.scrollTo({ top: pageTop(target) - GAP / 2, behavior: smooth ? 'smooth' : 'auto' })
  current.value = target
  pageInput.value = String(target)
}

function onScroll() {
  const el = scroller.value
  if (!el) return
  const middle = el.scrollTop + el.clientHeight / 3
  let top = GAP
  for (let i = 0; i < sizes.value.length; i++) {
    const h = sizes.value[i]!.height * scale.value
    if (middle < top + h + GAP) {
      current.value = i + 1
      break
    }
    top += h + GAP
  }
}

watch(current, (n) => {
  pageInput.value = String(n)
  root.value?.querySelector(`[data-thumb="${n}"]`)?.scrollIntoView({ block: 'nearest' })
})

function submitPage() {
  const n = Number.parseInt(pageInput.value, 10)
  if (Number.isFinite(n)) goTo(n)
  else pageInput.value = String(current.value)
}

// ---------- Full screen & keyboard ----------
async function toggleFullscreen() {
  if (document.fullscreenElement) await document.exitFullscreen()
  else await root.value?.requestFullscreen()
}

function onFullscreenChange() {
  fullscreen.value = document.fullscreenElement === root.value
  void nextTick(applyFit)
}

function onKey(e: KeyboardEvent) {
  if ((e.target as HTMLElement).closest('input, textarea, select')) return
  if ((e.ctrlKey || e.metaKey) && (e.key === '+' || e.key === '=')) { e.preventDefault(); zoom(1) }
  else if ((e.ctrlKey || e.metaKey) && e.key === '-') { e.preventDefault(); zoom(-1) }
  else if (e.key === 'PageDown' || (e.key === 'ArrowRight' && !e.ctrlKey)) { e.preventDefault(); goTo(current.value + 1) }
  else if (e.key === 'PageUp' || (e.key === 'ArrowLeft' && !e.ctrlKey)) { e.preventDefault(); goTo(current.value - 1) }
  else if (e.key === 'Home') { e.preventDefault(); goTo(1) }
  else if (e.key === 'End') { e.preventDefault(); goTo(numPages.value) }
}

let resizeObserver: ResizeObserver | null = null
onMounted(() => {
  void open()
  document.addEventListener('fullscreenchange', onFullscreenChange)
  window.addEventListener('keydown', onKey)
  resizeObserver = new ResizeObserver(() => fit.value !== 'custom' && applyFit())
  if (scroller.value) resizeObserver.observe(scroller.value)
})

onBeforeUnmount(() => {
  document.removeEventListener('fullscreenchange', onFullscreenChange)
  window.removeEventListener('keydown', onKey)
  resizeObserver?.disconnect()
  void destroy()
})

watch(() => props.url, () => void open())

function bindPage(n: number, el: unknown) {
  if (el instanceof HTMLCanvasElement) pageCanvases.set(n, el)
  else pageCanvases.delete(n)
}
function bindThumb(n: number, el: unknown) {
  if (el instanceof HTMLCanvasElement) thumbCanvases.set(n, el)
  else thumbCanvases.delete(n)
}
</script>

<template>
  <div ref="root" class="flex h-full min-h-0 flex-col bg-[#e9edf4]" :class="fullscreen && 'bg-navy-950'">
    <!-- Toolbar -->
    <div class="flex h-12 shrink-0 items-center gap-1 border-b border-line bg-surface px-2 sm:gap-2 sm:px-3">
      <AppButton variant="ghost" size="sm" icon-only :icon="PanelLeft" :label="t('viewer.thumbnails')" :aria-pressed="showThumbs" :disabled="state !== 'ready'" @click="showThumbs = !showThumbs" />
      <div class="mx-1 h-5 w-px bg-line" />
      <AppButton variant="ghost" size="sm" icon-only :icon="ChevronLeft" :label="t('viewer.previous')" :disabled="state !== 'ready' || current <= 1" @click="goTo(current - 1)" />
      <form class="flex items-center gap-1.5 text-[13px] text-ink-muted" @submit.prevent="submitPage">
        <label class="sr-only" for="page-input">{{ t('viewer.page') }}</label>
        <input id="page-input" v-model="pageInput" inputmode="numeric" class="field h-7 w-11 px-1 text-center tabular-nums" :disabled="state !== 'ready'" @blur="submitPage" />
        <span class="whitespace-nowrap tabular-nums">{{ t('viewer.of', { n: numPages || '—' }) }}</span>
      </form>
      <AppButton variant="ghost" size="sm" icon-only :icon="ChevronRight" :label="t('viewer.next')" :disabled="state !== 'ready' || current >= numPages" @click="goTo(current + 1)" />

      <div class="ml-auto flex items-center gap-0.5 sm:gap-1">
        <AppButton variant="ghost" size="sm" icon-only :icon="ZoomOut" :label="t('viewer.zoomOut')" :disabled="state !== 'ready' || scale <= 0.25" @click="zoom(-1)" />
        <span class="hidden w-12 text-center text-[13px] tabular-nums text-ink-muted sm:inline">{{ percent }}%</span>
        <AppButton variant="ghost" size="sm" icon-only :icon="ZoomIn" :label="t('viewer.zoomIn')" :disabled="state !== 'ready' || scale >= 4" @click="zoom(1)" />
        <div class="mx-1 hidden h-5 w-px bg-line sm:block" />
        <AppButton class="hidden sm:inline-flex" variant="ghost" size="sm" icon-only :icon="MoveHorizontal" :label="t('viewer.fitWidth')" :aria-pressed="fit === 'width'" :disabled="state !== 'ready'" @click="fit = 'width'; applyFit()" />
        <AppButton class="hidden sm:inline-flex" variant="ghost" size="sm" icon-only :icon="Scan" :label="t('viewer.fitPage')" :aria-pressed="fit === 'page'" :disabled="state !== 'ready'" @click="fit = 'page'; applyFit()" />
        <AppButton variant="ghost" size="sm" icon-only :icon="fullscreen ? Minimize : Maximize" :label="fullscreen ? t('viewer.exitFullscreen') : t('viewer.fullscreen')" @click="toggleFullscreen" />
      </div>
    </div>

    <div class="flex min-h-0 flex-1">
      <!-- Thumbnails -->
      <aside v-show="showThumbs && state === 'ready'" class="w-40 shrink-0 overflow-y-auto border-r border-line bg-surface p-3" :aria-label="t('viewer.thumbnails')">
        <ol class="space-y-3">
          <li v-for="(size, i) in sizes" :key="i">
            <button
              type="button"
              class="group block w-full"
              :aria-label="`${t('viewer.page')} ${i + 1}`"
              :aria-current="current === i + 1 ? 'page' : undefined"
              :data-thumb="i + 1"
              @click="goTo(i + 1)"
            >
              <span
                class="block overflow-hidden rounded-sm bg-white ring-1 transition"
                :class="current === i + 1 ? 'ring-2 ring-primary-500' : 'ring-line group-hover:ring-line-strong'"
                :style="{ aspectRatio: `${size.width} / ${size.height}` }"
              >
                <canvas :ref="(el) => bindThumb(i + 1, el)" class="block size-full" />
              </span>
              <span class="mt-1 block text-center text-xs tabular-nums" :class="current === i + 1 ? 'font-semibold text-primary-600' : 'text-ink-subtle'">{{ i + 1 }}</span>
            </button>
          </li>
        </ol>
      </aside>

      <!-- Pages -->
      <div ref="scroller" class="relative min-w-0 flex-1 overflow-auto" tabindex="0" :aria-label="t('viewer.page')" @scroll.passive="onScroll">
        <div v-if="state === 'loading'" class="absolute inset-0 grid place-items-center">
          <LoaderCircle :size="28" class="animate-spin text-primary-500" />
        </div>

        <div v-else-if="state === 'password'" class="grid h-full place-items-center p-6">
          <form class="card w-full max-w-sm p-6 text-center" @submit.prevent="unlock">
            <span class="mx-auto grid size-12 place-items-center rounded-lg bg-primary-50 text-primary-600"><KeyRound :size="22" /></span>
            <h2 class="mt-4 text-[15px] font-semibold">{{ t('viewer.encrypted') }}</h2>
            <p class="mt-1 text-[13px] text-ink-muted">{{ t('viewer.encryptedHint') }}</p>
            <div class="mt-5 text-left">
              <AppInput v-model="password" type="password" :label="t('auth.password')" autocomplete="off" autofocus :error="passwordError" />
            </div>
            <AppButton class="mt-4" type="submit" block :loading="unlocking" :disabled="!password">{{ t('viewer.unlockView') }}</AppButton>
          </form>
        </div>

        <div v-else-if="state === 'failed'" class="grid h-full place-items-center p-6 text-center">
          <div>
            <span class="mx-auto grid size-12 place-items-center rounded-lg bg-danger-50 text-danger"><FileWarning :size="22" /></span>
            <h2 class="mt-4 text-[15px] font-semibold">{{ t('viewer.failed') }}</h2>
            <p class="mt-1 max-w-sm text-[13px] text-ink-muted">{{ t('viewer.failedHint') }}</p>
            <slot name="failed" />
          </div>
        </div>

        <div v-else class="flex flex-col items-center" :style="{ padding: `${GAP}px`, gap: `${GAP}px` }">
          <div
            v-for="(size, i) in sizes"
            :key="i"
            :data-page="i + 1"
            class="relative shrink-0 bg-white shadow-[0_1px_3px_rgb(15_23_42/0.12),0_4px_16px_rgb(15_23_42/0.06)]"
            :style="{ width: `${size.width * scale}px`, height: `${size.height * scale}px` }"
          >
            <canvas :ref="(el) => bindPage(i + 1, el)" class="block size-full" :aria-label="`${t('viewer.page')} ${i + 1}`" role="img" />
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
