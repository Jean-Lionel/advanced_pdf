<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { ProcessingStatus } from '@/types'

defineProps<{ status: ProcessingStatus }>()
const { t } = useI18n()

const styles: Record<ProcessingStatus, string> = {
  uploaded: 'bg-success-50 text-emerald-700',
  completed: 'bg-success-50 text-emerald-700',
  processing: 'bg-primary-50 text-primary-700',
  pending: 'bg-slate-100 text-slate-600',
  failed: 'bg-danger-50 text-red-700',
  cancelled: 'bg-slate-100 text-slate-600',
}
</script>

<template>
  <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium" :class="styles[status]">
    <span class="size-1.5 rounded-full bg-current" :class="status === 'processing' && 'animate-pulse'" aria-hidden="true" />
    {{ t(`status.${status}`) }}
  </span>
</template>
