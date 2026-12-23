<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { ArrowLeft, Clock, CircleAlert, UserPlus } from 'lucide-vue-next'
import EditorLauncher from '@/components/editor/EditorLauncher.vue'
import CompressTool from '@/components/tools/runner/CompressTool.vue'
import ConversionTool from '@/components/tools/runner/ConversionTool.vue'
import MergeTool from '@/components/tools/runner/MergeTool.vue'
import OrganizeTool from '@/components/tools/runner/OrganizeTool.vue'
import PasswordTool from '@/components/tools/runner/PasswordTool.vue'
import RedactTool from '@/components/tools/runner/RedactTool.vue'
import PageSelectTool from '@/components/tools/runner/PageSelectTool.vue'
import SplitTool from '@/components/tools/runner/SplitTool.vue'
import WatermarkTool from '@/components/tools/runner/WatermarkTool.vue'
import PdfDocumentTool from '@/components/tools/runner/PdfDocumentTool.vue'
import PdfProcessingTool from '@/components/tools/runner/PdfProcessingTool.vue'
import ComparePdfTool from '@/components/tools/runner/ComparePdfTool.vue'
import TaskPanel from '@/components/tools/runner/TaskPanel.vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { processingApi } from '@/api'
import { toApiError } from '@/api/http'
import { CATEGORY_META, TOOL_ICONS } from '@/data/tools'
import { useAuthStore } from '@/stores/auth'
import { useLibraryStore } from '@/stores/library'
import type { ProcessingTask } from '@/types'

/**
 * Hosts one tool: options first, then the running task and its result.
 * The task id lives in the URL (?task=…) so a reload keeps showing the result.
 */
const props = defineProps<{ slug: string }>()
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const library = useLibraryStore()

void library.loadTools()
const tool = computed(() => library.tools.find((item) => item.slug === props.slug))
const taskId = computed(() => (typeof route.query.task === 'string' ? route.query.task : null))
/** ?document=id, or several ids separated by commas for the tools that combine files. */
const initialDocumentId = computed(() => {
  const value = typeof route.query.document === 'string' ? route.query.document : undefined
  return ['merge-pdf', 'image-to-pdf'].includes(props.slug) ? value : value?.split(',')[0]
})
const starting = ref(false)
const error = ref('')
const formKey = ref(0)
const phaseFiveTools = ['pdf-to-word', 'pdf-to-excel', 'pdf-to-powerpoint', 'pdf-to-jpg', 'pdf-to-png', 'pdf-to-text', 'extract-text', 'word-to-pdf', 'excel-to-pdf', 'powerpoint-to-pdf', 'image-to-pdf', 'html-to-pdf', 'ocr-pdf']
const processingToolSlugs = ['optimize-pdf', 'repair-pdf', 'grayscale-pdf', 'extract-images'] as const
const processingTool = computed(() => processingToolSlugs.find((item) => item === props.slug))
const pdfDocumentMode = computed(() => {
  if (props.slug === 'remove-annotations') return 'remove-annotations'
  if (props.slug === 'edit-metadata') return 'edit-metadata'
  if (props.slug === 'add-page-numbers') return 'add-page-numbers'
  if (props.slug === 'header-footer') return 'header-footer'
  if (props.slug === 'crop-pdf') return 'crop-pdf'
  if (props.slug === 'resize-pages') return 'resize-pages'
  if (props.slug === 'n-up-pdf') return 'n-up-pdf'
  if (props.slug === 'bates-numbering') return 'bates-numbering'
  return 'create-bookmarks'
})

watch(() => props.slug, () => (error.value = ''))

async function start(payload: Record<string, unknown>) {
  starting.value = true
  error.value = ''
  try {
    const task = await processingApi.start(props.slug, payload)
    await router.push({ query: { ...route.query, task: task.id } })
  } catch (e) {
    const apiError = toApiError(e, t('common.genericError'))
    error.value = Object.values(apiError.errors)[0]?.[0] ?? apiError.message
  } finally {
    starting.value = false
  }
}

function restart() {
  const { task: _task, ...rest } = route.query
  void _task
  formKey.value++
  void router.push({ query: rest })
}

function onRetried(task: ProcessingTask) {
  void router.replace({ query: { ...route.query, task: task.id } })
}
</script>

<template>
  <div class="mx-auto max-w-[1280px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <RouterLink to="/tools" class="inline-flex items-center gap-1.5 text-[13px] font-medium text-ink-muted hover:text-ink">
      <ArrowLeft :size="15" /> {{ t('nav.tools') }}
    </RouterLink>

    <template v-if="tool">
      <header class="mb-6 mt-3 flex items-center gap-3">
        <span class="grid size-11 shrink-0 place-items-center rounded-lg" :class="CATEGORY_META[tool.category].chip">
          <component :is="TOOL_ICONS[tool.slug]" :size="22" />
        </span>
        <div class="min-w-0">
          <h1 class="page-title">{{ t(`tools.${tool.slug}.name`) }}</h1>
          <p class="text-ink-muted">{{ t(`tools.${tool.slug}.desc`) }}</p>
        </div>
      </header>

      <div v-if="tool.status !== 'available'" class="card">
        <EmptyState :icon="tool.status === 'coming_soon' ? Clock : CircleAlert" :title="t(`toolStatus.${tool.status}`)" :text="tool.status === 'coming_soon' ? t('toolStatus.phaseHint', { phase: tool.phase }) : t('toolStatus.unavailableHint')">
          <AppButton to="/tools" variant="secondary">{{ t('nav.tools') }}</AppButton>
        </EmptyState>
      </div>

      <div v-else-if="tool.account_only && !auth.isMember" class="card">
        <EmptyState :icon="UserPlus" :title="t('guest.accountOnlyTitle')" :text="t('guest.accountOnlyText')">
          <AppButton :to="{ path: '/register', query: { redirect: route.fullPath } }">{{ t('auth.signUp') }}</AppButton>
        </EmptyState>
      </div>

      <TaskPanel v-else-if="taskId" :task-id="taskId" @restart="restart" @retried="onRetried" />

      <template v-else>
        <p v-if="error" class="mb-4 flex items-start gap-2 rounded-md bg-danger-50 px-3 py-2.5 text-[13px] text-red-700" role="alert">
          <CircleAlert :size="16" class="mt-px shrink-0" />{{ error }}
        </p>
        <EditorLauncher v-if="['edit-pdf', 'annotate-pdf', 'add-text', 'add-images', 'sign-pdf', 'fill-forms', 'add-links'].includes(slug)" :slug="slug" :initial-document-id="initialDocumentId" />
        <PasswordTool
          v-else-if="slug === 'protect-pdf' || slug === 'unlock-pdf'"
          :key="`${slug}-${formKey}`"
          :tool="slug"
          :initial-document-id="initialDocumentId"
          :busy="starting"
          @run="start"
        />
        <WatermarkTool
          v-else-if="slug === 'add-watermark'"
          :key="`${slug}-${formKey}`"
          :initial-document-id="initialDocumentId"
          :busy="starting"
          @run="start"
        />
        <RedactTool
          v-else-if="slug === 'redact-pdf' || slug === 'flatten-pdf'"
          :mode="slug === 'redact-pdf' ? 'redact-pdf' : 'flatten-pdf'"
          :initial-document-id="initialDocumentId"
        />
        <PdfDocumentTool
          v-else-if="['remove-annotations', 'edit-metadata', 'create-bookmarks', 'add-page-numbers', 'header-footer', 'crop-pdf', 'resize-pages', 'n-up-pdf', 'bates-numbering'].includes(slug)"
          :key="slug"
          :mode="pdfDocumentMode"
          :initial-document-id="initialDocumentId"
        />
        <PdfProcessingTool
          v-else-if="processingTool"
          :key="slug"
          :tool="processingTool"
          :initial-document-id="initialDocumentId"
          :busy="starting"
          @run="start"
        />
        <ComparePdfTool v-else-if="slug === 'compare-pdf'" :initial-document-id="initialDocumentId" />
        <MergeTool v-else-if="slug === 'merge-pdf'" :key="formKey" :initial-document-id="initialDocumentId" :busy="starting" @run="start" />
        <SplitTool v-else-if="slug === 'split-pdf'" :key="formKey" :initial-document-id="initialDocumentId" :busy="starting" @run="start" />
        <OrganizeTool v-else-if="slug === 'organize-pages'" :key="formKey" :initial-document-id="initialDocumentId" :busy="starting" @run="start" />
        <CompressTool v-else-if="slug === 'compress-pdf'" :key="formKey" :initial-document-id="initialDocumentId" :busy="starting" @run="start" />
        <PageSelectTool
          v-else-if="slug === 'rotate-pages' || slug === 'delete-pages' || slug === 'extract-pages'"
          :key="`${slug}-${formKey}`"
          :tool="slug"
          :initial-document-id="initialDocumentId"
          :busy="starting"
          @run="start"
        />
        <ConversionTool
          v-else-if="phaseFiveTools.includes(slug)"
          :key="`${slug}-${formKey}`"
          :tool="slug"
          :initial-document-id="initialDocumentId"
          :busy="starting"
          @run="start"
        />
      </template>
    </template>

    <div v-else-if="library.toolsLoaded" class="card mt-6">
      <EmptyState :icon="CircleAlert" :title="t('notFound.title')" :text="t('notFound.text')">
        <AppButton to="/tools" variant="secondary">{{ t('nav.tools') }}</AppButton>
      </EmptyState>
    </div>
  </div>
</template>
