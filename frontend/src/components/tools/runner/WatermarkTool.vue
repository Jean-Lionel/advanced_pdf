<script setup lang="ts">
import { computed, ref } from 'vue'
import { PDFDocument, StandardFonts, degrees, rgb } from 'pdf-lib'
import { useI18n } from 'vue-i18n'
import AppInput from '@/components/ui/AppInput.vue'
import { documentsApi } from '@/api'
import { useToolDocument } from '@/composables/useToolDocument'
import DocumentPicker from './DocumentPicker.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import ToolLayout from './ToolLayout.vue'
import type { DocumentItem } from '@/types'

const props = defineProps<{ initialDocumentId?: string; busy?: boolean }>()
const emit = defineEmits<{ run: [payload: Record<string, unknown>] }>()
const { t } = useI18n()
const { document } = useToolDocument(props.initialDocumentId)
const picking = ref(false)
const generating = ref(false)
const text = ref('CONFIDENTIEL')
const color = ref('#b91c1c')
const opacity = ref(0.25)
const size = ref(48)
const error = ref('')

const canRun = computed(() =>
  !!document.value
  && document.value.status !== 'failed'
  && !document.value.pdf.encrypted
  && !!text.value.trim()
  && !generating.value,
)

function select(items: DocumentItem[]) {
  document.value = items[0] ?? document.value
  error.value = ''
}

async function buildOverlay(sourceBytes: ArrayBuffer): Promise<File> {
  const source = await PDFDocument.load(sourceBytes)
  const output = await PDFDocument.create()
  const font = await output.embedFont(StandardFonts.HelveticaBold)
  const mark = text.value.trim().slice(0, 120)
  const paint = rgb(
    Number.parseInt(color.value.slice(1, 3), 16) / 255,
    Number.parseInt(color.value.slice(3, 5), 16) / 255,
    Number.parseInt(color.value.slice(5, 7), 16) / 255,
  )
  const angle = -45
  const radians = angle * Math.PI / 180

  for (const originalPage of source.getPages()) {
    const { width, height } = originalPage.getSize()
    const page = output.addPage([width, height])
    const fontWidth = font.widthOfTextAtSize(mark, size.value)
    const fontHeight = size.value
    const x = width / 2 - (Math.cos(radians) * fontWidth / 2 - Math.sin(radians) * fontHeight / 2)
    const y = height / 2 - (Math.sin(radians) * fontWidth / 2 + Math.cos(radians) * fontHeight / 2)
    page.drawText(mark, { x, y, size: size.value, font, color: paint, opacity: opacity.value, rotate: degrees(angle) })
  }

  const bytes = await output.save()
  const fileBuffer = new Uint8Array(bytes.byteLength)
  fileBuffer.set(bytes)
  return new File([fileBuffer.buffer], 'watermark-overlay.pdf', { type: 'application/pdf' })
}

async function run() {
  if (!document.value || !canRun.value) return
  error.value = ''
  generating.value = true
  try {
    const content = await documentsApi.content(document.value.id)
    const overlay = await buildOverlay(content)
    emit('run', { document_id: document.value.id, overlay })
  } catch {
    error.value = t('passwordTool.watermark.generateError')
  } finally {
    generating.value = false
  }
}
</script>

<template>
  <ToolLayout :can-run="canRun" :busy="busy || generating" :run-label="t('passwordTool.watermark.run')" @run="run">
    <div v-if="document" class="space-y-4">
      <SelectedDocument :document="document" @change="picking = true" />
      <div class="card space-y-4 p-5">
        <AppInput v-model="text" :label="t('passwordTool.watermark.text')" maxlength="120" required />
        <label class="flex items-center justify-between gap-3 text-[13px]">
          <span class="font-medium">{{ t('passwordTool.watermark.color') }}</span>
          <input v-model="color" type="color" class="size-10 cursor-pointer rounded border border-line bg-surface p-1" />
        </label>
        <label class="block text-[13px]">
          <span class="flex justify-between font-medium">{{ t('passwordTool.watermark.opacity') }} <span class="tabular-nums text-ink-muted">{{ Math.round(opacity * 100) }}%</span></span>
          <input v-model.number="opacity" type="range" min="0.05" max="0.8" step="0.05" class="mt-2 w-full accent-primary-600" />
        </label>
        <label class="block text-[13px]">
          <span class="flex justify-between font-medium">{{ t('passwordTool.watermark.size') }} <span class="tabular-nums text-ink-muted">{{ size }} pt</span></span>
          <input v-model.number="size" type="range" min="12" max="96" step="2" class="mt-2 w-full accent-primary-600" />
        </label>
        <p v-if="error" class="rounded-md bg-danger-50 px-3 py-2 text-[13px] text-danger" role="alert">{{ error }}</p>
      </div>
    </div>
    <PickPrompt v-else :text="t('runner.pickHint')" @pick="picking = true" />

    <template #options>
      <p class="text-xs leading-5 text-ink-muted">{{ t('passwordTool.watermark.hint') }}</p>
    </template>
  </ToolLayout>

  <DocumentPicker :open="picking" @close="picking = false" @select="select" />
</template>
