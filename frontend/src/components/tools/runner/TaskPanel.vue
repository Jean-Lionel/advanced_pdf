<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { Ban, CircleCheck, CircleX, Download, Eye, LoaderCircle, RotateCcw, Sparkles } from 'lucide-vue-next'
import DocumentThumb from '@/components/documents/DocumentThumb.vue'
import AppButton from '@/components/ui/AppButton.vue'
import { processingApi } from '@/api'
import { toApiError } from '@/api/http'
import { useFormat } from '@/composables/useFormat'
import { TOOL_ICONS } from '@/data/tools'
import { useAuthStore } from '@/stores/auth'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import type { ProcessingTask } from '@/types'

/**
 * Follows a processing task (polling) and shows progress, then the result or the error.
 */
const props = defineProps<{ taskId: string }>()
const emit = defineEmits<{ restart: []; retried: [task: ProcessingTask] }>()

const { t, te } = useI18n()
const { bytes, number } = useFormat()
const auth = useAuthStore()
const library = useLibraryStore()
const ui = useUiStore()

const task = ref<ProcessingTask | null>(null)
const loadError = ref(false)
const cancelling = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined

const running = computed(() => task.value?.status === 'pending' || task.value?.status === 'processing')

async function poll() {
  clearTimeout(timer)
  try {
    const previous = task.value?.status
    task.value = await processingApi.get(props.taskId)
    loadError.value = false
    if (running.value) timer = setTimeout(poll, 1000)
    else if (previous && previous !== task.value.status && task.value.status === 'completed') library.documentsChanged()
  } catch {
    loadError.value = true
    timer = setTimeout(poll, 3000)
  }
}

watch(() => props.taskId, () => { task.value = null; void poll() }, { immediate: true })
onBeforeUnmount(() => clearTimeout(timer))

async function cancel() {
  cancelling.value = true
  try {
    task.value = await processingApi.cancel(props.taskId)
  } catch (error) {
    ui.toast(toApiError(error, t('common.genericError')).message, 'error')
    void poll()
  } finally {
    cancelling.value = false
  }
}

async function retry() {
  try {
    emit('retried', await processingApi.retry(props.taskId))
  } catch (error) {
    ui.toast(toApiError(error, t('common.genericError')).message, 'error')
  }
}

const errorText = computed(() => {
  const code = task.value?.error_code
  return code && te(`processingErrors.${code}`) ? t(`processingErrors.${code}`) : (task.value?.error_message ?? t('common.genericError'))
})

/** Tools that can continue working on a single PDF result. */
const nextTools = computed(() =>
  ['compress-pdf', 'organize-pages', 'split-pdf', 'rotate-pages', 'extract-pages']
    .filter((slug) => slug !== task.value?.tool)
    .filter((slug) => library.tools.find((tool) => tool.slug === slug)?.status === 'available'),
)

const stage = computed(() => {
  const p = task.value?.progress ?? 0
  if (task.value?.status === 'pending') return t('runner.stages.queued')
  return p < 30 ? t('runner.stages.preparing') : p < 90 ? t('runner.stages.processing') : t('runner.stages.saving')
})
</script>

<template>
  <div class="mx-auto max-w-2xl">
    <div v-if="!task" class="card grid place-items-center py-16">
      <LoaderCircle :size="28" class="animate-spin text-primary-500" />
      <p v-if="loadError" class="mt-3 text-[13px] text-ink-muted">{{ t('common.networkError') }}</p>
    </div>

    <!-- Running -->
    <div v-else-if="running" class="card p-6 sm:p-8" role="status" aria-live="polite">
      <div class="flex items-center gap-4">
        <span class="grid size-12 shrink-0 place-items-center rounded-lg bg-primary-50 text-primary-600">
          <component :is="TOOL_ICONS[task.tool]" :size="22" />
        </span>
        <div class="min-w-0 flex-1">
          <p class="text-[15px] font-semibold">{{ t(`tools.${task.tool}.name`) }}</p>
          <p class="text-[13px] text-ink-muted">{{ stage }}</p>
        </div>
        <span class="text-lg font-semibold tabular-nums text-primary-600">{{ task.progress }}%</span>
      </div>
      <div class="mt-5 h-2 overflow-hidden rounded-full bg-canvas" role="progressbar" :aria-valuenow="task.progress" aria-valuemin="0" aria-valuemax="100">
        <div class="h-full rounded-full bg-gradient-to-r from-primary-500 to-accent-500 transition-[width] duration-500" :style="{ width: `${Math.max(task.progress, 4)}%` }" />
      </div>
      <p class="mt-3 truncate text-xs text-ink-subtle">{{ task.inputs.map((i) => i.name).join(' · ') }}</p>
      <div class="mt-5 flex justify-end">
        <AppButton variant="ghost" size="sm" :icon="Ban" :loading="cancelling" @click="cancel">{{ t('common.cancel') }}</AppButton>
      </div>
    </div>

    <!-- Completed -->
    <div v-else-if="task.status === 'completed'" class="card overflow-hidden">
      <div class="flex items-center gap-3 border-b border-line bg-success-50/60 px-6 py-4">
        <CircleCheck :size="22" class="shrink-0 text-success" />
        <div>
          <p class="text-[15px] font-semibold">{{ t('runner.done') }}</p>
          <p class="text-[13px] text-ink-muted">
            <template v-if="task.result.already_optimized">{{ t('pdfProcessingTool.alreadyOptimized') }}</template>
            <template v-else-if="task.tool === 'extract-images' && task.result.images === 0">{{ t('runner.noImages') }}</template>
            <template v-else-if="!auth.isMember">{{ t('guest.ready', { n: task.outputs.length }, task.outputs.length) }}</template>
            <template v-else>{{ t('runner.savedIn', { n: task.outputs.length }, task.outputs.length) }}</template>
          </p>
        </div>
      </div>

      <!-- Compression summary -->
      <div v-if="task.tool === 'compress-pdf' && task.result.original_bytes" class="grid grid-cols-3 divide-x divide-line border-b border-line text-center">
        <div class="p-4"><p class="text-xs text-ink-muted">{{ t('compress.original') }}</p><p class="mt-1 font-semibold tabular-nums">{{ bytes(task.result.original_bytes) }}</p></div>
        <div class="p-4"><p class="text-xs text-ink-muted">{{ t('compress.compressed') }}</p><p class="mt-1 font-semibold tabular-nums">{{ bytes(task.result.output_bytes ?? 0) }}</p></div>
        <div class="p-4"><p class="text-xs text-ink-muted">{{ t('compress.reduction') }}</p><p class="mt-1 font-semibold tabular-nums text-success">−{{ number(task.result.reduction_percent ?? 0) }} %</p></div>
      </div>

      <ul v-if="task.outputs.length" class="max-h-80 divide-y divide-line overflow-y-auto">
        <li v-for="doc in task.outputs" :key="doc.id" class="flex items-center gap-3 px-6 py-3">
          <DocumentThumb :document="doc" size="sm" />
          <div class="min-w-0 flex-1">
            <RouterLink :to="`/documents/${doc.id}`" class="block truncate text-[13px] font-medium hover:text-primary-600">{{ doc.name }}</RouterLink>
            <p class="text-xs text-ink-subtle">{{ bytes(doc.size_bytes) }}<template v-if="doc.page_count"> · {{ t('common.pages', { n: doc.page_count }, doc.page_count) }}</template></p>
          </div>
          <AppButton :to="`/documents/${doc.id}`" variant="ghost" size="sm" icon-only :icon="Eye" :label="t('documents.actions.open')" />
          <AppButton :href="doc.download_url" variant="ghost" size="sm" icon-only :icon="Download" :label="t('documents.actions.download')" />
        </li>
      </ul>

      <div class="flex flex-col gap-2 border-t border-line p-4 sm:flex-row sm:items-center">
        <AppButton v-if="task.download_url" :href="task.download_url" :icon="Download">
          {{ task.outputs.length > 1 ? t('runner.downloadZip') : t('documents.actions.download') }}
        </AppButton>
        <AppButton variant="secondary" :icon="RotateCcw" @click="emit('restart')">{{ t('runner.again') }}</AppButton>
      </div>

      <div v-if="task.outputs.length === 1 && task.outputs[0]!.kind === 'pdf' && nextTools.length" class="border-t border-line bg-canvas/50 px-6 py-4">
        <p class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-[0.08em] text-ink-subtle"><Sparkles :size="13" />{{ t('runner.continueWith') }}</p>
        <div class="mt-2.5 flex flex-wrap gap-2">
          <RouterLink
            v-for="slug in nextTools"
            :key="slug"
            :to="{ path: `/tools/${slug}`, query: { document: task.outputs[0]!.id } }"
            class="inline-flex h-8 items-center gap-1.5 rounded-full bg-surface px-3 text-[13px] font-medium ring-1 ring-line transition hover:ring-primary-300"
          >
            <component :is="TOOL_ICONS[slug]" :size="14" class="text-primary-600" />
            {{ t(`tools.${slug}.name`) }}
          </RouterLink>
        </div>
      </div>
    </div>

    <!-- Failed / cancelled -->
    <div v-else class="card p-6 sm:p-8" role="alert">
      <div class="flex items-start gap-3">
        <component :is="task.status === 'cancelled' ? Ban : CircleX" :size="22" class="mt-0.5 shrink-0" :class="task.status === 'cancelled' ? 'text-ink-muted' : 'text-danger'" />
        <div>
          <p class="text-[15px] font-semibold">{{ task.status === 'cancelled' ? t('runner.cancelled') : t('runner.failed') }}</p>
          <p class="mt-1 text-[13px] text-ink-muted">{{ errorText }}</p>
        </div>
      </div>
      <div class="mt-5 flex flex-wrap gap-2">
        <AppButton v-if="task.status === 'failed' && !['add-watermark', 'protect-pdf', 'unlock-pdf'].includes(task.tool)" :icon="RotateCcw" @click="retry">{{ t('common.retry') }}</AppButton>
        <AppButton variant="secondary" @click="emit('restart')">{{ t('runner.backToOptions') }}</AppButton>
      </div>
    </div>
  </div>
</template>
