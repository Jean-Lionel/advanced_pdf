<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToolDocument } from '@/composables/useToolDocument'
import type { DocumentItem } from '@/types'
import DocumentPicker from './DocumentPicker.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import ToolLayout from './ToolLayout.vue'

const props = defineProps<{
  tool: 'optimize-pdf' | 'repair-pdf' | 'grayscale-pdf' | 'extract-images'
  initialDocumentId?: string
  busy?: boolean
}>()
const emit = defineEmits<{ run: [payload: Record<string, unknown>] }>()
const { t } = useI18n()
const { document } = useToolDocument(props.initialDocumentId)
const picking = ref(false)

const canRun = computed(() => {
  const selected = document.value
  return !!selected
    && selected.kind === 'pdf'
    && !selected.pdf.encrypted
    && (props.tool === 'repair-pdf' || selected.status !== 'failed')
})

function select(items: DocumentItem[]) {
  document.value = items[0] ?? document.value
}

function run() {
  if (!document.value || !canRun.value) return
  emit('run', { document_id: document.value.id })
}
</script>

<template>
  <ToolLayout :can-run="canRun" :busy="busy" :run-label="t(`pdfProcessingTool.${tool}.run`)" @run="run">
    <div v-if="document" class="space-y-4">
      <SelectedDocument :document="document" @change="picking = true" />
      <div class="card p-5">
        <p class="text-sm leading-6 text-ink-muted">{{ t(`pdfProcessingTool.${tool}.hint`) }}</p>
      </div>
    </div>
    <PickPrompt v-else :text="t('runner.pickHint')" @pick="picking = true" />

    <template #options>
      <p class="text-xs leading-5 text-ink-muted">{{ t(`pdfProcessingTool.${tool}.notice`) }}</p>
    </template>
  </ToolLayout>

  <DocumentPicker :open="picking" :allow-failed="tool === 'repair-pdf'" @close="picking = false" @select="select" />
</template>
