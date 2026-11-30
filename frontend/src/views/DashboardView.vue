<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { ArrowRight, FileStack, FileText, Gauge, HardDrive, Inbox, RotateCcw } from 'lucide-vue-next'
import DocumentRow from '@/components/documents/DocumentRow.vue'
import UploadDropzone from '@/components/documents/UploadDropzone.vue'
import ToolCard from '@/components/tools/ToolCard.vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { dashboardApi } from '@/api'
import { useFormat } from '@/composables/useFormat'
import { QUICK_ACTIONS } from '@/data/tools'
import { useAuthStore } from '@/stores/auth'
import { useLibraryStore } from '@/stores/library'
import type { DashboardData, Tool } from '@/types'

const { t } = useI18n()
const auth = useAuthStore()
const library = useLibraryStore()
const { bytes, number, relative } = useFormat()

const data = ref<DashboardData | null>(null)
const failed = ref(false)
let pollTimer: ReturnType<typeof setTimeout> | undefined

async function load() {
  failed.value = false
  try {
    data.value = await dashboardApi.get()
    // Thumbnails and page counts are computed in the background: refresh until done.
    clearTimeout(pollTimer)
    if (data.value.recent_documents.some((d) => d.status === 'processing')) {
      pollTimer = setTimeout(load, 2500)
    }
  } catch {
    failed.value = true
  }
}

onMounted(load)
onBeforeUnmount(() => clearTimeout(pollTimer))
watch(() => library.revision, load)

const firstName = computed(() => auth.user?.name.split(' ')[0] ?? '')
const quickTools = computed(() =>
  QUICK_ACTIONS.map((slug) => library.tools.find((tool) => tool.slug === slug)).filter((tool): tool is Tool => !!tool),
)
const storagePercent = computed(() => {
  const s = data.value?.stats
  return s && s.storage_quota_bytes ? Math.min(100, (s.storage_used_bytes / s.storage_quota_bytes) * 100) : 0
})
const isEmpty = computed(() => data.value?.stats.documents_total === 0)

function activityName(entry: DashboardData['recent_activity'][number]) {
  const props = entry.properties as { name?: string; to?: string }
  return props.to ?? props.name ?? ''
}
</script>

<template>
  <div class="mx-auto max-w-[1280px] space-y-8 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <header>
      <h1 class="page-title">{{ t('dashboard.welcome', { name: firstName }) }}</h1>
      <p class="mt-1 text-ink-muted">{{ t('dashboard.subtitle') }}</p>
    </header>

    <div v-if="failed" class="card flex items-center justify-between gap-4 p-4" role="alert">
      <p class="text-ink-muted">{{ t('common.genericError') }}</p>
      <AppButton variant="secondary" size="sm" :icon="RotateCcw" @click="load">{{ t('common.retry') }}</AppButton>
    </div>

    <!-- Statistics -->
    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4" :aria-label="t('dashboard.stats.documents')">
      <div class="card p-4">
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[13px] font-medium">{{ t('dashboard.stats.documents') }}</span>
          <FileStack :size="17" class="text-primary-500" />
        </div>
        <p class="mt-2 text-2xl font-semibold tabular-nums">
          <span v-if="data">{{ number(data.stats.documents_total) }}</span>
          <span v-else class="inline-block h-7 w-12 animate-pulse rounded bg-canvas" />
        </p>
        <p v-if="data" class="mt-0.5 text-xs text-ink-subtle">{{ t('dashboard.stats.thisWeek', { n: data.stats.uploads_last_7_days }) }}</p>
      </div>
      <div class="card p-4">
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[13px] font-medium">{{ t('dashboard.stats.pages') }}</span>
          <FileText :size="17" class="text-accent-500" />
        </div>
        <p class="mt-2 text-2xl font-semibold tabular-nums">
          <span v-if="data">{{ number(data.stats.pages_total) }}</span>
          <span v-else class="inline-block h-7 w-12 animate-pulse rounded bg-canvas" />
        </p>
      </div>
      <div class="card p-4">
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[13px] font-medium">{{ t('dashboard.stats.processed') }}</span>
          <Gauge :size="17" class="text-emerald-500" />
        </div>
        <p class="mt-2 text-2xl font-semibold tabular-nums">
          <span v-if="data">{{ number(data.stats.documents_processed) }}</span>
          <span v-else class="inline-block h-7 w-12 animate-pulse rounded bg-canvas" />
        </p>
      </div>
      <div class="card p-4">
        <div class="flex items-center justify-between text-ink-muted">
          <span class="text-[13px] font-medium">{{ t('dashboard.stats.storage') }}</span>
          <HardDrive :size="17" class="text-orange-500" />
        </div>
        <p class="mt-2 text-2xl font-semibold tabular-nums">
          <span v-if="data">{{ bytes(data.stats.storage_used_bytes) }}</span>
          <span v-else class="inline-block h-7 w-16 animate-pulse rounded bg-canvas" />
        </p>
        <div v-if="data" class="mt-2">
          <div class="h-1.5 overflow-hidden rounded-full bg-canvas">
            <div class="h-full rounded-full bg-gradient-to-r from-primary-500 to-accent-500" :style="{ width: `${Math.max(storagePercent, data.stats.storage_used_bytes ? 2 : 0)}%` }" />
          </div>
          <p class="mt-1 text-xs text-ink-subtle">{{ t('dashboard.stats.ofQuota', { total: bytes(data.stats.storage_quota_bytes) }) }}</p>
        </div>
      </div>
    </section>

    <UploadDropzone :compact="!isEmpty" />

    <!-- Quick actions -->
    <section>
      <div class="mb-3 flex items-center justify-between">
        <h2 class="section-title">{{ t('dashboard.quickActions') }}</h2>
        <RouterLink to="/tools" class="inline-flex items-center gap-1 text-[13px] font-medium text-primary-600 hover:text-primary-700">
          {{ t('nav.tools') }} <ArrowRight :size="14" />
        </RouterLink>
      </div>
      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <ToolCard v-for="tool in quickTools" :key="tool.slug" :tool="tool" />
        <template v-if="!quickTools.length">
          <div v-for="n in 6" :key="n" class="card h-[74px] animate-pulse" />
        </template>
      </div>
    </section>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
      <!-- Recent documents -->
      <section class="min-w-0">
        <div class="mb-3 flex items-center justify-between">
          <h2 class="section-title">{{ t('dashboard.recentDocuments') }}</h2>
          <RouterLink to="/recent" class="inline-flex items-center gap-1 text-[13px] font-medium text-primary-600 hover:text-primary-700">
            {{ t('common.viewAll') }} <ArrowRight :size="14" />
          </RouterLink>
        </div>
        <div class="card">
          <EmptyState v-if="data && !data.recent_documents.length" :icon="Inbox" :title="t('dashboard.emptyTitle')" :text="t('dashboard.emptyText')" />
          <table v-else class="w-full table-fixed">
            <thead class="border-b border-line bg-canvas/60 [&_th:first-child]:rounded-tl-lg [&_th:last-child]:rounded-tr-lg text-left text-xs font-medium text-ink-muted">
              <tr>
                <th class="py-2.5 pl-4 pr-3 font-medium">{{ t('documents.columns.name') }}</th>
                <th class="hidden w-24 px-3 font-medium md:table-cell">{{ t('documents.columns.size') }}</th>
                <th class="hidden w-16 px-3 font-medium md:table-cell">{{ t('documents.columns.pages') }}</th>
                <th class="hidden w-36 px-3 font-medium sm:table-cell">{{ t('documents.columns.modified') }}</th>
                <th class="hidden w-28 px-3 font-medium lg:table-cell">{{ t('documents.columns.status') }}</th>
                <th class="w-12" />
              </tr>
            </thead>
            <tbody>
              <DocumentRow v-for="doc in data?.recent_documents ?? []" :key="doc.id" :document="doc" />
              <template v-if="!data">
                <tr v-for="n in 4" :key="n" class="border-b border-line last:border-0">
                  <td class="py-3 pl-4" colspan="6"><div class="h-10 animate-pulse rounded bg-canvas" /></td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Activity -->
      <section>
        <h2 class="section-title mb-3">{{ t('dashboard.activity') }}</h2>
        <div class="card p-4">
          <p v-if="data && !data.recent_activity.length" class="py-6 text-center text-[13px] text-ink-subtle">{{ t('dashboard.noActivity') }}</p>
          <ol v-else class="space-y-4">
            <li v-for="entry in data?.recent_activity ?? []" :key="entry.id" class="flex gap-3">
              <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="entry.action.includes('trash') || entry.action.includes('deleted') ? 'bg-danger' : entry.action.includes('uploaded') ? 'bg-primary-500' : 'bg-accent-500'" />
              <div class="min-w-0 text-[13px]">
                <p class="text-ink-muted">
                  <span class="font-medium text-ink">{{ t('activity.you') }}</span>
                  {{ t(`activity.${entry.action}`) }}
                  <RouterLink v-if="entry.subject_id && entry.action !== 'document.deleted'" :to="`/documents/${entry.subject_id}`" class="break-words font-medium text-ink hover:text-primary-600">{{ activityName(entry) }}</RouterLink>
                  <span v-else class="font-medium text-ink">{{ activityName(entry) }}</span>
                </p>
                <p class="mt-0.5 text-xs text-ink-subtle">{{ relative(entry.created_at) }}</p>
              </div>
            </li>
          </ol>
        </div>
      </section>
    </div>
  </div>
</template>
