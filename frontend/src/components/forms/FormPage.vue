<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { PDFDocumentProxy, RenderTask } from 'pdfjs-dist'

/**
 * One page of the forms editor: PDF.js rendering with an overlay slot (fields, links).
 * When `drawing` is on, dragging on the page emits a rectangle in PDF points (displayed orientation).
 */
const props = defineProps<{ pdf: PDFDocumentProxy; index: number; width: number; height: number; scale: number; drawing: boolean }>()
const emit = defineEmits<{ draw: [rect: { x: number; y: number; w: number; h: number }] }>()

const root = ref<HTMLElement | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const draft = ref<{ x: number; y: number; w: number; h: number } | null>(null)
let start: { x: number; y: number } | null = null
let task: RenderTask | null = null
let rendered = 0
let visible = false
let observer: IntersectionObserver | null = null

async function render() {
  if (!visible || !canvas.value || rendered === props.scale) return
  const page = await props.pdf.getPage(props.index + 1)
  const dpr = Math.min(window.devicePixelRatio || 1, 2)
  const viewport = page.getViewport({ scale: props.scale })
  task?.cancel()
  canvas.value.width = Math.floor(viewport.width * dpr)
  canvas.value.height = Math.floor(viewport.height * dpr)
  // AnnotationMode.ENABLE_FORMS (2): other annotations are drawn, form widgets are left to our own inputs.
  task = page.render({ canvas: canvas.value, viewport, transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : undefined, annotationMode: 2 })
  try {
    await task.promise
    rendered = props.scale
  } catch {
    /* superseded */
  }
}

function toPoint(e: PointerEvent) {
  const rect = root.value!.getBoundingClientRect()
  return { x: (e.clientX - rect.left) / props.scale, y: (e.clientY - rect.top) / props.scale }
}

function down(e: PointerEvent) {
  if (!props.drawing || e.button !== 0) return
  e.preventDefault()
  root.value!.setPointerCapture(e.pointerId)
  start = toPoint(e)
  draft.value = { x: start.x, y: start.y, w: 0, h: 0 }
}

function move(e: PointerEvent) {
  if (!start) return
  const p = toPoint(e)
  draft.value = { x: Math.min(start.x, p.x), y: Math.min(start.y, p.y), w: Math.abs(p.x - start.x), h: Math.abs(p.y - start.y) }
}

function up() {
  if (!start || !draft.value) return
  emit('draw', draft.value)
  start = null
  draft.value = null
}

watch(() => props.scale, () => void render())

onMounted(() => {
  observer = new IntersectionObserver((entries) => {
    if (entries.some((e) => e.isIntersecting)) {
      visible = true
      void render()
    }
  }, { rootMargin: '800px 0px' })
  if (root.value) observer.observe(root.value)
})
onBeforeUnmount(() => {
  observer?.disconnect()
  task?.cancel()
})
</script>

<template>
  <div
    ref="root"
    class="relative shrink-0 bg-white shadow-[0_1px_3px_rgb(15_23_42/0.12),0_6px_20px_rgb(15_23_42/0.07)]"
    :class="drawing && 'cursor-crosshair'"
    :style="{ width: `${width * scale}px`, height: `${height * scale}px`, touchAction: drawing ? 'none' : 'auto' }"
    :data-page="index"
    @pointerdown="down"
    @pointermove="move"
    @pointerup="up"
    @pointercancel="up"
  >
    <canvas ref="canvas" class="pointer-events-none absolute inset-0 size-full" />
    <slot />
    <div v-if="draft" class="pointer-events-none absolute border-2 border-dashed border-primary-500 bg-primary-500/10" :style="{ left: `${draft.x * scale}px`, top: `${draft.y * scale}px`, width: `${draft.w * scale}px`, height: `${draft.h * scale}px` }" />
  </div>
</template>
