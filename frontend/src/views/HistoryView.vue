<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRouter } from 'vue-router'
import { Ban, Download, History, RotateCcw } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import { processingApi } from '@/api'
import { toApiError } from '@/api/http'
import { useFormat } from '@/composables/useFormat'
import { TOOL_ICONS } from '@/data/tools'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import type { ProcessingTask } from '@/types'

const { t, te } = useI18n()
const router = useRouter()
const { relative, dateTime, bytes, number } = useFormat()
const ui = useUiStore()
const library = useLibraryStore()

const status = ref('')
const tasks = ref<ProcessingTask[]>([])
const page = ref(1)
const lastPage = ref(1)
const loading = ref(true)
let timer: ReturnType<typeof setTimeout> | undefined

async function load(reset = true) {
  if (reset) page.value = 1
  try {
    const result = await processingApi.list({ status: status.value || undefined, page: page.value, per_page: 20 })
    tasks.value = reset ? result.data : [...tasks.value, ...result.data]
    lastPage.value = result.meta.last_page
  } finally {
    loading.value = false
  }
  clearTimeout(timer)
  if (tasks.value.some((task) => task.status === 'pending' || task.status === 'processing')) timer = setTimeout(() => load(true), 2000)
}

watch(status, () => load(true), { immediate: true })
watch(() => library.revision, () => load(true))
onBeforeUnmount(() => clearTimeout(timer))

const statuses = ['', 'completed', 'processing', 'failed', 'cancelled']

async function cancel(task: ProcessingTask) {
  try {
    await processingApi.cancel(task.id)
    await load(true)
  } catch (error) {
    ui.toast(toApiError(error, t('common.genericError')).message, 'error')
  }
}

async function retry(task: ProcessingTask) {
  try {
    const next = await processingApi.retry(task.id)
    await router.push({ path: `/tools/${next.tool}`, query: { task: next.id } })
  } catch (error) {
    ui.toast(toApiError(error, t('common.genericError')).message, 'error')
  }
}

function summary(task: ProcessingTask) {
  if (task.status === 'failed' || task.status === 'cancelled') {
    return task.error_code && te(`processingErrors.${task.error_code}`) ? t(`processingErrors.${task.error_code}`) : (task.error_message ?? '')
  }
  if (task.status !== 'completed') return `${task.progress}%`
  if (task.result.already_optimized) return t('pdfProcessingTool.alreadyOptimized')
  if (task.tool === 'compress-pdf' && task.result.original_bytes) {
    return `${bytes(task.result.original_bytes)} → ${bytes(task.result.output_bytes ?? 0)} (−${number(task.result.reduction_percent ?? 0)} %)`
  }
  return t('runner.savedIn', { n: task.outputs.length }, task.outputs.length)
}

const empty = computed(() => !loading.value && !tasks.value.length)
</script>

<template>
  <div class="mx-auto max-w-[1280px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h1 class="page-title flex items-center gap-2.5"><History :size="22" class="text-primary-600" />{{ t('history.title') }}</h1>
        <p class="mt-1 text-ink-muted">{{ t('history.subtitle') }}</p>
      </div>
      <label class="flex items-center gap-2 text-[13px]">
        <span class="text-ink-muted">{{ t('documents.columns.status') }}</span>
        <select v-model="status" class="field h-9 w-auto">
          <option v-for="value in statuses" :key="value" :value="value">{{ value ? t(`status.${value}`) : t('common.all') }}</option>
        </select>
      </label>
    </header>

    <div class="card mt-6">
      <EmptyState v-if="empty" :icon="History" :title="t('history.empty')" :text="t('history.emptyText')">
        <AppButton to="/tools">{{ t('nav.tools') }}</AppButton>
      </EmptyState>
      <ul v-else class="divide-y divide-line">
        <li v-if="loading" class="p-6"><div class="h-10 animate-pulse rounded bg-canvas" /></li>
        <li v-for="task in tasks" :key="task.id" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
          <div class="flex min-w-0 flex-1 items-center gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-md bg-primary-50 text-primary-600">
              <component :is="TOOL_ICONS[task.tool]" :size="18" />
            </span>
            <div class="min-w-0">
              <p class="flex flex-wrap items-center gap-2">
                <RouterLink :to="{ path: `/tools/${task.tool}`, query: { task: task.id } }" class="text-[13.5px] font-semibold hover:text-primary-600">{{ t(`tools.${task.tool}.name`) }}</RouterLink>
                <StatusBadge :status="task.status" />
              </p>
              <p class="truncate text-xs text-ink-subtle" :title="task.inputs.map((i) => i.name).join(', ')">{{ task.inputs.map((i) => i.name).join(' · ') }}</p>
              <p class="text-xs text-ink-muted">{{ summary(task) }}</p>
            </div>
          </div>
          <span class="text-xs text-ink-subtle sm:w-32 sm:text-right" :title="dateTime(task.created_at)">{{ relative(task.created_at) }}</span>
          <div class="flex gap-1 sm:w-48 sm:justify-end">
            <AppButton v-if="task.download_url" :href="task.download_url" variant="secondary" size="sm" :icon="Download">{{ task.outputs.length > 1 ? 'ZIP' : t('documents.actions.download') }}</AppButton>
            <AppButton v-if="task.status === 'failed'" variant="secondary" size="sm" :icon="RotateCcw" @click="retry(task)">{{ t('common.retry') }}</AppButton>
            <AppButton v-if="task.status === 'pending' || task.status === 'processing'" variant="ghost" size="sm" :icon="Ban" @click="cancel(task)">{{ t('common.cancel') }}</AppButton>
          </div>
        </li>
      </ul>
      <div v-if="page < lastPage" class="border-t border-line p-3 text-center">
        <AppButton variant="ghost" @click="page++; load(false)">{{ t('documents.loadMore') }}</AppButton>
      </div>
    </div>
  </div>
</template>
