<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { PDFDocumentProxy, RenderTask } from 'pdfjs-dist'
import { pdfjs } from '@/lib/pdfjs'
import type { Editor } from '@/editor/useEditor'

/**
 * One page of the editor: the PDF rendered by PDF.js, with the page's Fabric.js canvas on top.
 * In "edit text" mode, existing text runs are outlined and can be clicked to retype them.
 */
const props = defineProps<{ pdf: PDFDocumentProxy; index: number; width: number; height: number; scale: number; editor: Editor }>()

interface TextRun {
  x: number
  top: number
  baseline: number
  width: number
  fontSize: number
  text: string
}

const root = ref<HTMLElement | null>(null)
const pdfCanvas = ref<HTMLCanvasElement | null>(null)
const fabricCanvas = ref<HTMLCanvasElement | null>(null)
const runs = ref<TextRun[]>([])
let renderTask: RenderTask | null = null
let renderedScale = 0
let visible = false
let observer: IntersectionObserver | null = null

async function render() {
  if (!visible || !pdfCanvas.value || renderedScale === props.scale) return
  const page = await props.pdf.getPage(props.index + 1)
  const dpr = Math.min(window.devicePixelRatio || 1, 2)
  const viewport = page.getViewport({ scale: props.scale })
  renderTask?.cancel()
  const canvas = pdfCanvas.value
  canvas.width = Math.floor(viewport.width * dpr)
  canvas.height = Math.floor(viewport.height * dpr)
  renderTask = page.render({ canvas, viewport, transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : undefined })
  try {
    await renderTask.promise
    renderedScale = props.scale
  } catch {
    /* superseded by a newer render */
  }
}

/** Horizontal text runs in displayed page coordinates (PDF points, y down). */
async function loadText() {
  if (runs.value.length) return
  const page = await props.pdf.getPage(props.index + 1)
  const viewport = page.getViewport({ scale: 1 })
  const content = await page.getTextContent()
  const found: TextRun[] = []
  for (const item of content.items) {
    if (!('str' in item) || !item.str.trim()) continue
    const tx = pdfjs.Util.transform(viewport.transform, item.transform)
    if (Math.abs(tx[1]) > 0.01 || Math.abs(tx[2]) > 0.01) continue // rotated or skewed text
    const fontSize = Math.hypot(tx[2], tx[3])
    if (fontSize < 3) continue
    found.push({ x: tx[4], baseline: tx[5], top: tx[5] - fontSize, width: item.width, fontSize, text: item.str })
  }
  runs.value = found
}

watch(() => props.scale, () => void render())
watch(() => props.editor.state.tool, (tool) => tool === 'edit-text' && void loadText(), { immediate: true })

onMounted(() => {
  props.editor.register(props.index, fabricCanvas.value!, { width: props.width, height: props.height })
  observer = new IntersectionObserver(
    (entries) => {
      if (entries.some((e) => e.isIntersecting)) {
        visible = true
        void render()
      }
    },
    { rootMargin: '800px 0px' },
  )
  if (root.value) observer.observe(root.value)
})

onBeforeUnmount(() => {
  observer?.disconnect()
  renderTask?.cancel()
  props.editor.unregister(props.index)
})
</script>

<template>
  <div
    ref="root"
    class="relative shrink-0 bg-white shadow-[0_1px_3px_rgb(15_23_42/0.12),0_6px_20px_rgb(15_23_42/0.07)]"
    :style="{ width: `${width * scale}px`, height: `${height * scale}px` }"
    :data-page="index"
  >
    <canvas ref="pdfCanvas" class="pointer-events-none absolute inset-0 size-full" />
    <div class="absolute inset-0">
      <canvas ref="fabricCanvas" />
    </div>

    <!-- Existing text runs, clickable in "edit text" mode -->
    <div v-if="editor.state.tool === 'edit-text'" class="absolute inset-0 z-10">
      <button
        v-for="(run, i) in runs"
        :key="i"
        type="button"
        class="absolute rounded-[2px] outline outline-1 outline-primary-400/60 transition hover:bg-primary-500/15 hover:outline-2 hover:outline-primary-500"
        :style="{ left: `${run.x * scale}px`, top: `${run.top * scale}px`, width: `${Math.max(run.width, 4) * scale}px`, height: `${run.fontSize * 1.2 * scale}px` }"
        :title="run.text"
        @click="editor.replaceText(index, run)"
      />
    </div>
  </div>
</template>
