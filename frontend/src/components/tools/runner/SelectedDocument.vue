<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { Repeat } from 'lucide-vue-next'
import DocumentThumb from '@/components/documents/DocumentThumb.vue'
import AppButton from '@/components/ui/AppButton.vue'
import { useFormat } from '@/composables/useFormat'
import type { DocumentItem } from '@/types'

defineProps<{ document: DocumentItem }>()
defineEmits<{ change: [] }>()
const { t } = useI18n()
const { bytes } = useFormat()
</script>

<template>
  <div class="card flex items-center gap-3 p-3">
    <DocumentThumb :document="document" size="sm" />
    <div class="min-w-0 flex-1">
      <p class="truncate text-[13px] font-semibold" :title="document.name">{{ document.name }}</p>
      <p class="text-xs text-ink-subtle">{{ bytes(document.size_bytes) }}<template v-if="document.page_count"> · {{ t('common.pages', { n: document.page_count }, document.page_count) }}</template></p>
    </div>
    <AppButton variant="secondary" size="sm" :icon="Repeat" @click="$emit('change')">{{ t('runner.change') }}</AppButton>
  </div>
</template>
