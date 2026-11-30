<script setup lang="ts">
import '@fontsource/great-vibes/400.css'
import '@fontsource/dancing-script/400.css'
import '@fontsource/satisfy/400.css'
import '@fontsource/caveat/400.css'
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Eraser, ImageUp, PenLine, Type } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import AppModal from '@/components/ui/AppModal.vue'
import { signaturesApi } from '@/api'
import { toApiError } from '@/api/http'
import { canvasToPng, fitCanvas, removeWhiteBackground, SIGNATURE_FONTS, trimCanvas } from '@/lib/signatureImage'
import { useAuthStore } from '@/stores/auth'
import type { SignatureItem } from '@/types'

/**
 * Creates a visual signature: drawn (mouse, finger, stylus), typed in a handwriting font, or imported.
 * The result is a trimmed transparent PNG saved in the user's signature library.
 */
const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: []; created: [signature: SignatureItem] }>()
const { t } = useI18n()
const auth = useAuthStore()

type Mode = 'drawn' | 'typed' | 'uploaded'
const mode = ref<Mode>('drawn')
const name = ref('')
const color = ref('#1F2A55')
const makeDefault = ref(false)
const error = ref('')
const saving = ref(false)

// ---- draw
const pad = ref<HTMLCanvasElement | null>(null)
const hasInk = ref(false)
let drawing = false
let last: { x: number; y: number } | null = null

function setupPad() {
  const canvas = pad.value
  if (!canvas) return
  const dpr = Math.min(window.devicePixelRatio || 1, 2)
  const rect = canvas.getBoundingClientRect()
  canvas.width = Math.round(rect.width * dpr)
  canvas.height = Math.round(rect.height * dpr)
  const ctx = canvas.getContext('2d')!
  ctx.scale(dpr, dpr)
  ctx.lineCap = 'round'
  ctx.lineJoin = 'round'
  hasInk.value = false
}

function point(e: PointerEvent) {
  const rect = pad.value!.getBoundingClientRect()
  return { x: e.clientX - rect.left, y: e.clientY - rect.top, p: e.pressure || 0.5 }
}

function down(e: PointerEvent) {
  drawing = true
  pad.value!.setPointerCapture(e.pointerId)
  last = point(e)
}

function move(e: PointerEvent) {
  if (!drawing || !last) return
  const ctx = pad.value!.getContext('2d')!
  const p = point(e)
  ctx.strokeStyle = color.value
  ctx.lineWidth = 1.6 + p.p * 2.2
  ctx.beginPath()
  ctx.moveTo(last.x, last.y)
  ctx.quadraticCurveTo(last.x, last.y, (last.x + p.x) / 2, (last.y + p.y) / 2)
  ctx.lineTo(p.x, p.y)
  ctx.stroke()
  last = p
  hasInk.value = true
}

function up() {
  drawing = false
  last = null
}

function clearPad() {
  setupPad()
}

// ---- type
const typed = ref('')
const font = ref<(typeof SIGNATURE_FONTS)[number]>('Great Vibes')

function renderTyped(text: string, family: string): HTMLCanvasElement {
  const canvas = document.createElement('canvas')
  canvas.width = 1400
  canvas.height = 300
  const ctx = canvas.getContext('2d')!
  ctx.font = `120px "${family}"`
  ctx.fillStyle = color.value
  ctx.textBaseline = 'middle'
  ctx.fillText(text, 30, 150)
  return canvas
}

// ---- upload
const uploaded = ref<HTMLCanvasElement | null>(null)
const uploadedPreview = ref('')
const removeBackground = ref(true)
const fileInput = ref<HTMLInputElement | null>(null)

async function onFile(e: Event) {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) return
  try {
    const bitmap = await createImageBitmap(file)
    const canvas = document.createElement('canvas')
    canvas.width = bitmap.width
    canvas.height = bitmap.height
    canvas.getContext('2d')!.drawImage(bitmap, 0, 0)
    uploaded.value = fitCanvas(canvas, 2000, 1000)
    refreshUploadPreview()
  } catch {
    error.value = t('upload.unsupported')
  }
}

function processedUpload(): HTMLCanvasElement | null {
  if (!uploaded.value) return null
  const copy = document.createElement('canvas')
  copy.width = uploaded.value.width
  copy.height = uploaded.value.height
  copy.getContext('2d')!.drawImage(uploaded.value, 0, 0)
  if (removeBackground.value) removeWhiteBackground(copy)
  return copy
}

function refreshUploadPreview() {
  const canvas = processedUpload()
  uploadedPreview.value = canvas ? canvas.toDataURL('image/png') : ''
}
watch(removeBackground, refreshUploadPreview)

// ---- lifecycle
watch(
  () => props.open,
  async (open) => {
    if (!open) return
    error.value = ''
    typed.value = auth.user?.name ?? ''
    name.value = ''
    uploaded.value = null
    uploadedPreview.value = ''
    await nextTick()
    setupPad()
  },
)
watch(mode, async (m) => {
  if (m === 'drawn') {
    await nextTick()
    setupPad()
  }
})

const canSave = computed(() => (mode.value === 'drawn' ? hasInk.value : mode.value === 'typed' ? typed.value.trim().length > 0 : !!uploaded.value))

async function save() {
  error.value = ''
  let source: HTMLCanvasElement | null
  if (mode.value === 'drawn') source = pad.value
  else if (mode.value === 'typed') {
    await document.fonts.load(`120px "${font.value}"`)
    source = renderTyped(typed.value.trim(), font.value)
  } else source = processedUpload()

  const trimmed = source ? trimCanvas(source) : null
  if (!trimmed) {
    error.value = t('sign.empty')
    return
  }

  saving.value = true
  try {
    const signature = await signaturesApi.create({
      name: name.value.trim() || t(`sign.defaultName.${mode.value}`),
      type: mode.value,
      font: mode.value === 'typed' ? font.value : null,
      image: await canvasToPng(fitCanvas(trimmed)),
      is_default: makeDefault.value,
    })
    emit('created', signature)
    emit('close')
  } catch (e) {
    const apiError = toApiError(e, t('common.genericError'))
    error.value = Object.values(apiError.errors)[0]?.[0] ?? apiError.message
  } finally {
    saving.value = false
  }
}

const tabs = [
  { id: 'drawn' as const, icon: PenLine },
  { id: 'typed' as const, icon: Type },
  { id: 'uploaded' as const, icon: ImageUp },
]
const inks = ['#1F2A55', '#0F172A', '#1C41C4']
</script>

<template>
  <AppModal :open="open" :title="t('sign.newSignature')" size="lg" @close="emit('close')">
    <div class="space-y-4">
      <div class="flex gap-1 rounded-md bg-canvas p-1" role="tablist">
        <button
          v-for="tab in tabs"
          :key="tab.id"
          type="button"
          role="tab"
          :aria-selected="mode === tab.id"
          class="flex flex-1 items-center justify-center gap-2 rounded-sm py-2 text-[13px] font-medium transition"
          :class="mode === tab.id ? 'bg-surface text-ink shadow-card' : 'text-ink-muted hover:text-ink'"
          @click="mode = tab.id"
        >
          <component :is="tab.icon" :size="15" />{{ t(`sign.tabs.${tab.id}`) }}
        </button>
      </div>

      <div class="flex items-center gap-2 text-[13px]">
        <span class="text-ink-muted">{{ t('sign.ink') }}</span>
        <button v-for="c in inks" :key="c" type="button" class="size-6 rounded-full ring-1 ring-line" :class="color === c && 'ring-2 ring-primary-500 ring-offset-1'" :style="{ background: c }" :aria-label="c" @click="color = c" />
      </div>

      <!-- Draw -->
      <div v-if="mode === 'drawn'">
        <div class="relative rounded-lg border-2 border-dashed border-line-strong bg-white">
          <canvas
            ref="pad"
            class="block h-48 w-full touch-none cursor-crosshair"
            @pointerdown="down"
            @pointermove="move"
            @pointerup="up"
            @pointercancel="up"
            @pointerleave="up"
          />
          <span class="pointer-events-none absolute inset-x-8 bottom-10 border-b border-line-strong" />
          <span v-if="!hasInk" class="pointer-events-none absolute inset-0 grid place-items-center text-[13px] text-ink-subtle">{{ t('sign.drawHere') }}</span>
        </div>
        <div class="mt-2 flex justify-end">
          <AppButton variant="ghost" size="sm" :icon="Eraser" :disabled="!hasInk" @click="clearPad">{{ t('sign.clear') }}</AppButton>
        </div>
      </div>

      <!-- Type -->
      <div v-else-if="mode === 'typed'" class="space-y-3">
        <AppInput v-model="typed" :label="t('sign.typedLabel')" maxlength="60" />
        <div class="grid gap-2 sm:grid-cols-2">
          <button
            v-for="f in SIGNATURE_FONTS"
            :key="f"
            type="button"
            class="truncate rounded-md border px-4 py-3 text-left text-3xl transition"
            :class="font === f ? 'border-primary-500 bg-primary-50/60' : 'border-line hover:border-line-strong'"
            :style="{ fontFamily: `'${f}', cursive`, color }"
            :aria-pressed="font === f"
            @click="font = f"
          >
            {{ typed || auth.user?.name }}
          </button>
        </div>
      </div>

      <!-- Upload -->
      <div v-else class="space-y-3">
        <div class="grid min-h-40 place-items-center rounded-lg border-2 border-dashed border-line-strong bg-[repeating-conic-gradient(#f1f4f9_0_25%,#fff_0_50%)] bg-[length:16px_16px] p-4">
          <img v-if="uploadedPreview" :src="uploadedPreview" alt="" class="max-h-40 max-w-full" />
          <AppButton v-else variant="secondary" :icon="ImageUp" @click="fileInput?.click()">{{ t('sign.chooseImage') }}</AppButton>
        </div>
        <div v-if="uploadedPreview" class="flex flex-wrap items-center justify-between gap-2">
          <label class="flex items-center gap-2 text-[13px]"><input v-model="removeBackground" type="checkbox" class="size-4 accent-primary-600" />{{ t('sign.removeBackground') }}</label>
          <AppButton variant="ghost" size="sm" @click="fileInput?.click()">{{ t('runner.change') }}</AppButton>
        </div>
        <input ref="fileInput" type="file" class="hidden" accept="image/png,image/jpeg,image/webp" @change="onFile" />
      </div>

      <div class="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
        <AppInput v-model="name" :label="`${t('sign.name')} (${t('common.optional')})`" :placeholder="t(`sign.defaultName.${mode}`)" maxlength="80" />
        <label class="flex h-10 items-center gap-2 text-[13px]"><input v-model="makeDefault" type="checkbox" class="size-4 accent-primary-600" />{{ t('sign.makeDefault') }}</label>
      </div>

      <p v-if="error" class="rounded-md bg-danger-50 px-3 py-2 text-[13px] text-red-700" role="alert">{{ error }}</p>
      <p class="text-xs text-ink-subtle">{{ t('sign.visualNotice') }}</p>
    </div>
    <template #footer>
      <AppButton variant="secondary" @click="emit('close')">{{ t('common.cancel') }}</AppButton>
      <AppButton :disabled="!canSave" :loading="saving" @click="save">{{ t('sign.saveSignature') }}</AppButton>
    </template>
  </AppModal>
</template>
