<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { RenderTask } from 'pdfjs-dist'
import { loadPdf } from '@/lib/pdfjs'

/**
 * One rendered PDF page, drawn lazily when it scrolls into view.
 * `rotation` is added to the page's own rotation (preview of a pending rotation).
 */
const props = withDefaults(defineProps<{ url: string; page: number; rotation?: number; width?: number }>(), { rotation: 0, width: 132 })

const root = ref<HTMLElement | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const ratio = ref(1.414) // height / width until the page is known
const state = ref<'idle' | 'ready' | 'error'>('idle')
let visible = false
let task: RenderTask | null = null
let observer: IntersectionObserver | null = null

async function render() {
  if (!visible || !canvas.value) return
  try {
    const doc = await loadPdf(props.url)
    const page = await doc.getPage(props.page)
    const rotation = (page.rotate + props.rotation) % 360
    const base = page.getViewport({ scale: 1, rotation })
    ratio.value = base.height / base.width
    const scale = (props.width * Math.min(window.devicePixelRatio || 1, 2)) / base.width
    const viewport = page.getViewport({ scale, rotation })
    task?.cancel()
    canvas.value.width = Math.floor(viewport.width)
    canvas.value.height = Math.floor(viewport.height)
    task = page.render({ canvas: canvas.value, viewport })
    await task.promise
    state.value = 'ready'
  } catch (error) {
    if ((error as { name?: string }).name !== 'RenderingCancelledException') state.value = 'error'
  }
}

watch(() => [props.url, props.page, props.rotation], () => void render())

onMounted(() => {
  observer = new IntersectionObserver(
    (entries) => {
      if (entries.some((e) => e.isIntersecting) && !visible) {
        visible = true
        void render()
      }
    },
    { rootMargin: '200px' },
  )
  if (root.value) observer.observe(root.value)
})

onBeforeUnmount(() => {
  observer?.disconnect()
  task?.cancel()
})
</script>

<template>
  <div ref="root" class="relative overflow-hidden rounded-sm bg-white shadow-[0_1px_3px_rgb(15_23_42/0.15)]" :style="{ width: `${width}px`, height: `${Math.round(width * ratio)}px` }">
    <canvas ref="canvas" class="block size-full transition-opacity" :class="state === 'ready' ? 'opacity-100' : 'opacity-0'" />
    <div v-if="state !== 'ready'" class="absolute inset-0 animate-pulse bg-canvas" :class="state === 'error' && 'animate-none bg-danger-50'" />
  </div>
</template>
