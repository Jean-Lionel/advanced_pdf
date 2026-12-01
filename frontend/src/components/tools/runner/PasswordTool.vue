<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToolDocument } from '@/composables/useToolDocument'
import DocumentPicker from './DocumentPicker.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import ToolLayout from './ToolLayout.vue'
import AppInput from '@/components/ui/AppInput.vue'
import type { DocumentItem } from '@/types'

const props = defineProps<{
  tool: 'protect-pdf' | 'unlock-pdf'
  initialDocumentId?: string
  busy?: boolean
}>()
const emit = defineEmits<{ run: [payload: Record<string, unknown>] }>()
const { t } = useI18n()
const { document } = useToolDocument(props.initialDocumentId)
const picking = ref(false)
const password = ref('')
const confirmation = ref('')

const protecting = computed(() => props.tool === 'protect-pdf')
const canRun = computed(() =>
  !!document.value
  && password.value.length > 0
  && (!protecting.value || (password.value.length >= 8 && password.value === confirmation.value && !document.value.pdf.encrypted)),
)

function run() {
  if (!document.value || !canRun.value) return
  const payload: Record<string, unknown> = {
    document_id: document.value.id,
    password: password.value,
  }
  if (protecting.value) payload.password_confirmation = confirmation.value
  emit('run', payload)
  password.value = ''
  confirmation.value = ''
}

function select(items: DocumentItem[]) {
  document.value = items[0] ?? document.value
  password.value = ''
  confirmation.value = ''
}
</script>

<template>
  <ToolLayout :can-run="canRun" :busy="busy" :run-label="t(`passwordTool.run.${tool}`)" @run="run">
    <div v-if="document" class="space-y-4">
      <SelectedDocument :document="document" @change="picking = true" />
      <div class="card space-y-4 p-5">
        <p class="text-sm leading-6 text-ink-muted">{{ t(`passwordTool.hint.${tool}`) }}</p>
        <AppInput
          v-model="password"
          type="password"
          :label="t('passwordTool.password')"
          :autocomplete="protecting ? 'new-password' : 'current-password'"
          required
        />
        <AppInput
          v-if="protecting"
          v-model="confirmation"
          type="password"
          autocomplete="new-password"
          :label="t('passwordTool.confirm')"
          required
        />
        <p v-if="protecting" class="text-xs text-ink-subtle">{{ t('passwordTool.passwordHint') }}</p>
      </div>
    </div>
    <PickPrompt v-else :text="t('runner.pickHint')" @pick="picking = true" />

    <template #options>
      <p class="text-xs leading-5 text-ink-muted">{{ t(`passwordTool.privacy.${tool}`) }}</p>
    </template>
  </ToolLayout>

  <DocumentPicker
    :open="picking"
    :allow-locked="!protecting"
    @close="picking = false"
    @select="select"
  />
</template>
