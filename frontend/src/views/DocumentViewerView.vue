<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRouter } from 'vue-router'
import { ArrowLeft, Download, PenLine, FileQuestion, Info, LoaderCircle, Lock, PanelRightClose, RotateCcw, Star } from 'lucide-vue-next'
import DocumentActionsMenu from '@/components/documents/DocumentActionsMenu.vue'
import PdfViewer from '@/components/viewer/PdfViewer.vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import TagChip from '@/components/ui/TagChip.vue'
import { documentsApi } from '@/api'
import { useFormat } from '@/composables/useFormat'
import { TOOL_ICONS } from '@/data/tools'
import { useAuthStore } from '@/stores/auth'
import { useDocumentActions } from '@/stores/documentActions'
import { useLibraryStore } from '@/stores/library'
import type { DocumentItem } from '@/types'

const props = defineProps<{ id: string }>()
const { t } = useI18n()
const router = useRouter()
const actions = useDocumentActions()
const auth = useAuthStore()
const library = useLibraryStore()
const { bytes, dateTime } = useFormat()

const document = ref<DocumentItem | null>(null)
const notFound = ref(false)
const showDetails = ref(window.matchMedia('(min-width: 1280px)').matches)

async function load() {
  notFound.value = false
  try {
    document.value = await documentsApi.get(props.id)
    if (!document.value.deleted_at) void documentsApi.markOpened(props.id)
  } catch {
    notFound.value = true
  }
}

watch(() => props.id, load, { immediate: true })

// Reflect renames, tags and trash done from the menu.
watch(() => library.revision, async () => {
  try {
    document.value = await documentsApi.get(props.id)
  } catch {
    await router.push('/documents')
  }
})

/** Implemented tools that work on a single PDF. */
const toolsForDocument = computed(() =>
  ['edit-pdf', 'sign-pdf', 'fill-forms', 'add-links', 'annotate-pdf', 'merge-pdf', 'split-pdf', 'organize-pages', 'rotate-pages', 'extract-pages', 'delete-pages', 'compress-pdf']
    .filter((slug) => library.tools.find((tool) => tool.slug === slug)?.status === 'available'),
)

const folderPath = computed(() => library.pathOf(document.value?.folder_id ?? null))
const backTo = computed(() => (document.value?.folder_id ? { path: '/documents', query: { folder: document.value.folder_id } } : '/documents'))
</script>

<template>
  <div class="flex h-[calc(100dvh-4rem)] min-h-0 flex-col">
    <div v-if="notFound" class="grid flex-1 place-items-center p-6">
      <EmptyState :icon="FileQuestion" :title="t('notFound.title')" :text="t('notFound.text')">
        <AppButton to="/documents" variant="secondary" :icon="ArrowLeft">{{ t('nav.documents') }}</AppButton>
      </EmptyState>
    </div>

    <div v-else-if="!document" class="grid flex-1 place-items-center">
      <LoaderCircle :size="28" class="animate-spin text-primary-500" />
    </div>

    <template v-else>
      <!-- Document header -->
      <div class="flex h-14 shrink-0 items-center gap-2 border-b border-line bg-surface px-3 sm:px-4">
        <AppButton :to="backTo" variant="ghost" size="sm" icon-only :icon="ArrowLeft" :label="t('common.back')" />
        <div class="min-w-0 flex-1">
          <h1 class="truncate text-[14px] font-semibold" :title="document.name">{{ document.name }}</h1>
          <p class="truncate text-xs text-ink-subtle">
            <template v-if="folderPath.length">{{ folderPath.map((f) => f.name).join(' / ') }} · </template>
            {{ bytes(document.size_bytes) }}<template v-if="document.page_count"> · {{ t('common.pages', { n: document.page_count }, document.page_count) }}</template>
          </p>
        </div>
        <template v-if="document.deleted_at">
          <AppButton variant="secondary" size="sm" :icon="RotateCcw" @click="actions.restore(document)">{{ t('documents.actions.restore') }}</AppButton>
        </template>
        <template v-else>
          <AppButton
            v-if="auth.isMember"
            variant="ghost"
            size="sm"
            icon-only
            :icon="Star"
            :class="document.is_favorite && '[&_svg]:fill-amber-400 text-amber-400'"
            :label="document.is_favorite ? t('documents.actions.unfavorite') : t('documents.actions.favorite')"
            :aria-pressed="document.is_favorite"
            @click="actions.toggleFavorite(document)"
          />
          <AppButton v-if="document.kind === 'pdf' && !document.pdf.encrypted" :to="`/edit/${document.id}`" size="sm" :icon="PenLine">{{ t('editor.edit') }}</AppButton>
          <AppButton class="hidden sm:inline-flex" variant="secondary" size="sm" :icon="Download" @click="actions.download(document)">{{ t('documents.actions.download') }}</AppButton>
          <AppButton class="sm:hidden" variant="ghost" size="sm" icon-only :icon="Download" :label="t('documents.actions.download')" @click="actions.download(document)" />
        </template>
        <AppButton variant="ghost" size="sm" icon-only :icon="showDetails ? PanelRightClose : Info" :label="t('documents.details.title')" :aria-pressed="showDetails" @click="showDetails = !showDetails" />
        <DocumentActionsMenu :document="document" hide-open />
      </div>

      <div class="flex min-h-0 flex-1">
        <div class="min-w-0 flex-1">
          <PdfViewer v-if="document.kind === 'pdf'" :url="document.file_url">
            <template #failed>
              <AppButton class="mt-4" variant="secondary" :icon="Download" @click="actions.download(document)">{{ t('documents.actions.download') }}</AppButton>
            </template>
          </PdfViewer>
          <div v-else-if="document.kind === 'image'" class="grid h-full place-items-center overflow-auto bg-[#e9edf4] p-6">
            <img :src="document.file_url" :alt="document.name" class="max-h-full max-w-full rounded-sm bg-white object-contain shadow-[0_4px_16px_rgb(15_23_42/0.1)]" />
          </div>
          <div v-else class="grid h-full place-items-center bg-[#e9edf4] p-6">
            <div class="card max-w-md">
              <EmptyState :icon="FileQuestion" :title="t('viewer.notPdf')" :text="t('viewer.notPdfHint')">
                <AppButton :icon="Download" @click="actions.download(document)">{{ t('documents.actions.download') }}</AppButton>
              </EmptyState>
            </div>
          </div>
        </div>

        <!-- Details panel -->
        <aside v-if="showDetails" class="w-72 shrink-0 overflow-y-auto border-l border-line bg-surface p-5 max-lg:absolute max-lg:inset-y-0 max-lg:right-0 max-lg:z-20 max-lg:mt-[7.5rem] max-lg:shadow-pop">
          <h2 class="text-[13px] font-semibold uppercase tracking-[0.08em] text-ink-subtle">{{ t('documents.details.title') }}</h2>
          <dl class="mt-4 space-y-3 text-[13px]">
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">{{ t('documents.columns.status') }}</dt><dd><StatusBadge :status="document.status" /></dd></div>
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">{{ t('documents.details.type') }}</dt><dd class="font-medium uppercase">{{ document.extension }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">{{ t('documents.details.size') }}</dt><dd class="font-medium tabular-nums">{{ bytes(document.size_bytes) }}</dd></div>
            <div v-if="document.page_count" class="flex justify-between gap-4"><dt class="text-ink-muted">{{ t('documents.details.pages') }}</dt><dd class="font-medium tabular-nums">{{ document.page_count }}</dd></div>
            <div v-if="document.pdf.version" class="flex justify-between gap-4"><dt class="text-ink-muted">{{ t('documents.details.pdfVersion') }}</dt><dd class="font-medium">{{ document.pdf.version }}</dd></div>
            <div v-if="document.pdf.page_size" class="flex justify-between gap-4"><dt class="shrink-0 text-ink-muted">{{ t('documents.details.pageSize') }}</dt><dd class="text-right font-medium">{{ document.pdf.page_size }}</dd></div>
            <div v-if="document.pdf.author" class="flex justify-between gap-4"><dt class="text-ink-muted">{{ t('documents.details.author') }}</dt><dd class="truncate font-medium">{{ document.pdf.author }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">{{ t('documents.details.created') }}</dt><dd class="text-right font-medium">{{ dateTime(document.created_at) }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">{{ t('documents.details.modified') }}</dt><dd class="text-right font-medium">{{ dateTime(document.updated_at) }}</dd></div>
          </dl>
          <p v-if="document.pdf.encrypted" class="mt-4 flex items-center gap-2 rounded-md bg-warning-50 px-3 py-2 text-[13px] text-amber-800">
            <Lock :size="14" /> {{ t('documents.details.encrypted') }}
          </p>

          <div class="mt-6">
            <div class="flex items-center justify-between">
              <h3 class="text-[13px] font-semibold">{{ t('documents.tagsTitle') }}</h3>
              <button v-if="!document.deleted_at" type="button" class="text-[13px] font-medium text-primary-600 hover:text-primary-700" @click="actions.openDialog('tags', document)">{{ t('common.edit') }}</button>
            </div>
            <div class="mt-2 flex flex-wrap gap-1.5">
              <TagChip v-for="tag in document.tags" :key="tag.id" :name="tag.name" :color="tag.color" />
              <span v-if="!document.tags.length" class="text-[13px] text-ink-subtle">—</span>
            </div>
          </div>

          <div v-if="!document.deleted_at && document.kind === 'pdf'" class="mt-6">
            <h3 class="text-[13px] font-semibold">{{ t('viewer.openWith') }}</h3>
            <ul class="mt-2 space-y-0.5">
              <li v-for="slug in toolsForDocument" :key="slug">
                <RouterLink :to="{ path: `/tools/${slug}`, query: { document: document.id } }" class="flex items-center gap-2.5 rounded-md px-2 py-1.5 text-[13px] hover:bg-canvas">
                  <component :is="TOOL_ICONS[slug]" :size="15" class="text-primary-600" />
                  {{ t(`tools.${slug}.name`) }}
                </RouterLink>
              </li>
            </ul>
            <p class="mt-2 text-xs text-ink-subtle">{{ t('viewer.editorSoon') }}</p>
          </div>
        </aside>
      </div>
    </template>
  </div>
</template>
