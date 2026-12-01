<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Check, Eraser, ImageUp, PenLine, Star, Trash2 } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import { signaturesApi } from '@/api'
import { toApiError } from '@/api/http'
import { useUiStore } from '@/stores/ui'
import type { SavedSignature } from '@/types'

const { t } = useI18n()
const ui = useUiStore()
const signatures = ref<SavedSignature[]>([])
const mode = ref<SavedSignature['type']>('typed')
const name = ref('')
const text = ref('')
const font = ref('script')
const isDefault = ref(false)
const selectedFile = ref<File | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const drawing = ref(false)
const hasDrawing = ref(false)
const saving = ref(false)
const error = ref('')

const modes: { id: SavedSignature['type']; icon: typeof PenLine; label: string }[] = [
  { id: 'typed', icon: PenLine, label: 'settings.signatureTyped' },
  { id: 'drawn', icon: Eraser, label: 'settings.signatureDrawn' },
  { id: 'uploaded', icon: ImageUp, label: 'settings.signatureUploaded' },
]

async function load() {
  try {
    signatures.value = await signaturesApi.list()
  } catch (requestError) {
    ui.toast(toApiError(requestError, t('common.genericError')).message, 'error')
  }
}

function clearCanvas() {
  const context = canvas.value?.getContext('2d')
  if (!context || !canvas.value) return
  context.clearRect(0, 0, canvas.value.width, canvas.value.height)
  hasDrawing.value = false
}

function drawPreview() {
  if (mode.value !== 'typed' || !canvas.value) return
  const context = canvas.value.getContext('2d')
  if (!context) return
  context.clearRect(0, 0, canvas.value.width, canvas.value.height)
  if (!text.value.trim()) return
  const family = font.value === 'script' ? 'cursive' : font.value === 'serif' ? 'Georgia, serif' : 'Arial, sans-serif'
  context.fillStyle = '#15203b'
  context.font = `italic 68px ${family}`
  context.textBaseline = 'middle'
  context.fillText(text.value.trim().slice(0, 40), 24, canvas.value.height / 2, canvas.value.width - 48)
}

watch([mode, text, font], () => {
  void nextTick(drawPreview)
})

function point(event: PointerEvent) {
  const rect = canvas.value!.getBoundingClientRect()
  return {
    x: (event.clientX - rect.left) * (canvas.value!.width / rect.width),
    y: (event.clientY - rect.top) * (canvas.value!.height / rect.height),
  }
}

function startDrawing(event: PointerEvent) {
  if (mode.value !== 'drawn' || !canvas.value) return
  drawing.value = true
  canvas.value.setPointerCapture(event.pointerId)
  const context = canvas.value.getContext('2d')!
  const position = point(event)
  context.beginPath()
  context.moveTo(position.x, position.y)
  context.strokeStyle = '#15203b'
  context.lineWidth = 5
  context.lineCap = 'round'
  context.lineJoin = 'round'
  hasDrawing.value = true
}

function draw(event: PointerEvent) {
  if (!drawing.value || !canvas.value) return
  const position = point(event)
  const context = canvas.value.getContext('2d')!
  context.lineTo(position.x, position.y)
  context.stroke()
}

function stopDrawing() {
  drawing.value = false
}

function chooseFile(event: Event) {
  selectedFile.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

function canvasFile(): Promise<File> {
  return new Promise((resolve, reject) => {
    canvas.value?.toBlob((blob) => {
      if (!blob) {
        reject(new Error(t('settings.signatureInvalid')))
        return
      }
      resolve(new File([blob], 'signature.png', { type: 'image/png' }))
    }, 'image/png')
  })
}

async function save() {
  error.value = ''
  if (!name.value.trim()) {
    error.value = t('settings.signatureInvalid')
    return
  }

  let image: File
  if (mode.value === 'uploaded') {
    if (!selectedFile.value) {
      error.value = t('settings.signatureInvalid')
      return
    }
    image = selectedFile.value
  } else if (mode.value === 'typed') {
    if (!text.value.trim()) {
      error.value = t('settings.signatureInvalid')
      return
    }
    drawPreview()
    image = await canvasFile()
  } else {
    if (!hasDrawing.value) {
      error.value = t('settings.signatureInvalid')
      return
    }
    image = await canvasFile()
  }

  saving.value = true
  try {
    await signaturesApi.create({
      name: name.value.trim(),
      type: mode.value,
      font: mode.value === 'typed' ? font.value : undefined,
      image,
      is_default: isDefault.value,
    })
    name.value = ''
    text.value = ''
    selectedFile.value = null
    isDefault.value = false
    if (fileInput.value) fileInput.value.value = ''
    clearCanvas()
    await load()
    ui.toast(t('settings.signatureSaved'), 'success')
  } catch (requestError) {
    const apiError = toApiError(requestError, t('common.genericError'))
    error.value = Object.values(apiError.errors)[0]?.[0] ?? apiError.message
  } finally {
    saving.value = false
  }
}

async function makeDefault(signature: SavedSignature) {
  try {
    await signaturesApi.setDefault(signature.id)
    await load()
  } catch (requestError) {
    ui.toast(toApiError(requestError, t('common.genericError')).message, 'error')
  }
}

async function remove(signature: SavedSignature) {
  if (!(await ui.confirm({
    title: t('settings.signatureDelete'),
    message: signature.name,
    confirmLabel: t('settings.signatureDelete'),
    danger: true,
  }))) return
  try {
    await signaturesApi.delete(signature.id)
    await load()
    ui.toast(t('settings.signatureDeleted'), 'success')
  } catch (requestError) {
    ui.toast(toApiError(requestError, t('common.genericError')).message, 'error')
  }
}

onMounted(load)
</script>

<template>
  <section class="card mt-6">
    <div class="flex items-center gap-3 border-b border-line px-5 py-4">
      <PenLine :size="18" class="text-primary-600" />
      <div>
        <h2 class="section-title">{{ t('settings.signatures') }}</h2>
        <p class="text-[13px] text-ink-muted">{{ t('settings.signaturesHint') }}</p>
      </div>
    </div>

    <div class="grid gap-6 p-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
      <form class="space-y-4" novalidate @submit.prevent="save">
        <div class="flex flex-wrap gap-2" role="group" :aria-label="t('settings.signatures')">
          <button
            v-for="item in modes"
            :key="item.id"
            type="button"
            class="inline-flex h-9 items-center gap-2 rounded-md border px-3 text-[13px] font-medium transition"
            :class="mode === item.id ? 'border-primary-200 bg-primary-50 text-primary-700' : 'border-line bg-surface text-ink-muted hover:bg-canvas'"
            :aria-pressed="mode === item.id"
            @click="mode = item.id; selectedFile = null; clearCanvas()"
          >
            <component :is="item.icon" :size="15" />
            {{ t(item.label) }}
          </button>
        </div>

        <AppInput v-model="name" :label="t('settings.signatureName')" required />

        <template v-if="mode === 'typed'">
          <AppInput v-model="text" :label="t('settings.signatureText')" required />
          <label class="block space-y-1.5">
            <span class="text-[13px] font-medium">{{ t('settings.signatureFont') }}</span>
            <select v-model="font" class="field">
              <option value="script">{{ t('settings.signatureTyped') }}</option>
              <option value="serif">Serif</option>
              <option value="sans-serif">Sans serif</option>
            </select>
          </label>
        </template>

        <template v-else-if="mode === 'drawn'">
          <p class="text-[13px] text-ink-muted">{{ t('settings.signatureDrawHint') }}</p>
          <canvas
            ref="canvas"
            width="900"
            height="260"
            class="h-36 w-full touch-none rounded-lg border border-dashed border-line-strong bg-white"
            @pointerdown="startDrawing"
            @pointermove="draw"
            @pointerup="stopDrawing"
            @pointercancel="stopDrawing"
          />
          <AppButton type="button" variant="secondary" size="sm" @click="clearCanvas">{{ t('settings.signatureClear') }}</AppButton>
        </template>

        <template v-else>
          <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp" class="field h-auto py-2" @change="chooseFile" />
          <p class="text-[13px] text-ink-muted">{{ selectedFile?.name ?? t('settings.signatureUpload') }}</p>
        </template>

        <label class="flex items-center gap-2 text-[13px] text-ink-muted">
          <input v-model="isDefault" type="checkbox" class="size-4 rounded border-line-strong accent-primary-600" />
          {{ t('settings.signatureDefault') }}
        </label>
        <p v-if="error" class="text-[13px] text-danger" role="alert">{{ error }}</p>
        <AppButton type="submit" :loading="saving">{{ t('settings.signatureSave') }}</AppButton>
      </form>

      <div class="space-y-3">
        <p v-if="!signatures.length" class="rounded-lg border border-dashed border-line px-4 py-8 text-center">
          <span class="block font-medium text-ink">{{ t('settings.signatureEmpty') }}</span>
          <span class="mt-1 block text-[13px] text-ink-muted">{{ t('settings.signatureEmptyHint') }}</span>
        </p>
        <article v-for="signature in signatures" :key="signature.id" class="flex items-center gap-3 rounded-lg border border-line p-3">
          <div class="grid h-14 w-24 shrink-0 place-items-center overflow-hidden rounded-md bg-canvas">
            <img :src="signature.image_url" :alt="signature.name" class="max-h-full max-w-full object-contain" />
          </div>
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium text-ink">{{ signature.name }}</p>
            <p v-if="signature.is_default" class="mt-1 inline-flex items-center gap-1 text-xs font-medium text-primary-700">
              <Check :size="13" />{{ t('settings.signatureDefault') }}
            </p>
          </div>
          <button
            v-if="!signature.is_default"
            type="button"
            class="grid size-8 shrink-0 place-items-center rounded-md text-ink-muted hover:bg-primary-50 hover:text-primary-700"
            :aria-label="t('settings.signatureMakeDefault')"
            :title="t('settings.signatureMakeDefault')"
            @click="makeDefault(signature)"
          >
            <Star :size="16" />
          </button>
          <button
            type="button"
            class="grid size-8 shrink-0 place-items-center rounded-md text-ink-muted hover:bg-danger-50 hover:text-danger"
            :aria-label="t('settings.signatureDelete')"
            :title="t('settings.signatureDelete')"
            @click="remove(signature)"
          >
            <Trash2 :size="16" />
          </button>
        </article>
      </div>
    </div>
  </section>
</template>
