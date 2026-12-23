<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Plus, X } from 'lucide-vue-next'
import DocumentPicker from './DocumentPicker.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import ToolLayout from './ToolLayout.vue'
import AppButton from '@/components/ui/AppButton.vue'
import { documentsApi } from '@/api'
import type { DocumentItem, DocumentKind } from '@/types'

const props = defineProps<{ tool: string; initialDocumentId?: string; busy?: boolean }>()
const emit = defineEmits<{ run: [payload: Record<string, unknown>] }>()
const { t } = useI18n()
const documents = ref<DocumentItem[]>([])
const picking = ref(false)
const dpi = ref(150)
const languages = ref('fra+eng')

watch(() => props.initialDocumentId, async (id) => {
  if (!id) return
  try {
    const loaded = await Promise.all(id.split(',').map((item) => documentsApi.get(item)))
    select(loaded.filter((document) => kinds.value.includes(document.kind)))
  } catch { /* The normal document picker remains available. */ }
}, { immediate: true })

const multiple = computed(() => props.tool === 'image-to-pdf')
const kinds = computed<DocumentKind[]>(() => {
  if (props.tool === 'image-to-pdf') return ['image']
  if (props.tool === 'word-to-pdf') return ['word']
  if (props.tool === 'excel-to-pdf') return ['excel']
  if (props.tool === 'powerpoint-to-pdf') return ['powerpoint']
  if (props.tool === 'html-to-pdf') return ['other']
  return ['pdf']
})
const canRun = computed(() => documents.value.length > 0 && (!multiple.value || documents.value.length <= 30))

function select(items: DocumentItem[]) {
  if (multiple.value) {
    const byId = new Map(documents.value.map((doc) => [doc.id, doc]))
    for (const item of items) byId.set(item.id, item)
    documents.value = [...byId.values()]
  } else {
    documents.value = items.slice(0, 1)
  }
}

function run() {
  const options: Record<string, unknown> = {}
  if (props.tool === 'pdf-to-jpg' || props.tool === 'pdf-to-png') options.dpi = dpi.value
  if (props.tool === 'ocr-pdf') options.languages = languages.value
  emit('run', { document_ids: documents.value.map((doc) => doc.id), ...options })
}
</script>

<template>
  <ToolLayout :can-run="canRun" :busy="busy" :hint="multiple ? t('conversion.multipleHint') : undefined" @run="run">
    <div v-if="documents.length" class="space-y-2">
      <div v-for="document in documents" :key="document.id" class="flex items-center gap-2">
        <SelectedDocument class="flex-1" :document="document" @change="picking = true" />
        <AppButton v-if="multiple" variant="ghost" icon-only :icon="X" :label="t('conversion.removeImage')" @click="documents = documents.filter((item) => item.id !== document.id)" />
      </div>
      <AppButton v-if="multiple" variant="secondary" :icon="Plus" @click="picking = true">{{ t('conversion.addImages') }}</AppButton>
    </div>
    <PickPrompt v-else :multiple="multiple" :text="t('conversion.pickHint')" @pick="picking = true" />

    <template #options>
      <label v-if="tool === 'pdf-to-jpg' || tool === 'pdf-to-png'" class="block text-sm font-medium">
        {{ t('conversion.resolution') }}
        <select v-model.number="dpi" class="field mt-1.5 w-full">
          <option :value="150">150 DPI · standard</option>
          <option :value="220">220 DPI · high</option>
          <option :value="300">300 DPI · print</option>
        </select>
      </label>
      <label v-if="tool === 'ocr-pdf'" class="block text-sm font-medium">
        {{ t('conversion.ocrLanguages') }}
        <select v-model="languages" class="field mt-1.5 w-full">
          <option value="fra+eng">{{ t('conversion.frenchEnglish') }}</option>
          <option value="eng">{{ t('conversion.english') }}</option>
          <option value="fra">{{ t('conversion.french') }}</option>
          <option value="swa">{{ t('conversion.swahili') }}</option>
          <option value="eng+fra+swa">{{ t('conversion.allLanguages') }}</option>
        </select>
      </label>
      <p v-if="tool === 'pdf-to-excel'" class="text-xs leading-relaxed text-ink-muted">{{ t('conversion.excelHint') }}</p>
      <p v-if="tool === 'pdf-to-word'" class="text-xs leading-relaxed text-ink-muted">{{ t('conversion.officeHint') }}</p>
      <p v-if="tool === 'pdf-to-powerpoint'" class="text-xs leading-relaxed text-ink-muted">{{ t('conversion.powerpointHint') }}</p>
    </template>
  </ToolLayout>

  <DocumentPicker :open="picking" :multiple="multiple" :kinds="kinds" @close="picking = false" @select="select" />
</template>
