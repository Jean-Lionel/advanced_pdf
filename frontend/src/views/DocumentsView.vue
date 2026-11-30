<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  ArrowDownWideNarrow, ArrowUpNarrowWide, ChevronRight, Clock, Folder, FolderPlus, Home, Inbox,
  LayoutGrid, List, MoreVertical, Pencil, RotateCcw, SearchX, SlidersHorizontal, Star, Trash2, Upload,
} from 'lucide-vue-next'
import DocumentCard from '@/components/documents/DocumentCard.vue'
import DocumentRow from '@/components/documents/DocumentRow.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import AppMenu from '@/components/ui/AppMenu.vue'
import AppMenuItem from '@/components/ui/AppMenuItem.vue'
import AppModal from '@/components/ui/AppModal.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { documentsApi, foldersApi } from '@/api'
import { toApiError } from '@/api/http'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import type { DocumentFilters, DocumentItem, DocumentKind, Folder as FolderType } from '@/types'

type Mode = 'all' | 'recent' | 'favorites' | 'trash'

const props = defineProps<{ mode: Mode }>()
defineEmits<{ upload: [] }>()

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const library = useLibraryStore()
const ui = useUiStore()

const TRASH_DAYS = 30
const PER_PAGE = 24

// ---- View preference (per browser) ----
const view = ref<'grid' | 'list'>('grid')
try {
  if (localStorage.getItem('apdf.view') === 'list') view.value = 'list'
} catch { /* storage unavailable */ }
watch(view, (v) => { try { localStorage.setItem('apdf.view', v) } catch { /* ignore */ } })

// ---- Filters live in the URL so they survive reloads and can be shared ----
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const folderId = computed(() => (props.mode === 'all' && typeof route.query.folder === 'string' ? route.query.folder : null))
const kind = computed(() => (typeof route.query.kind === 'string' ? (route.query.kind as DocumentKind) : ''))
const tag = computed(() => (typeof route.query.tag === 'string' ? Number(route.query.tag) : null))
const sort = computed(() => (typeof route.query.sort === 'string' ? (route.query.sort as DocumentFilters['sort']) : 'updated_at'))
const direction = computed(() => (route.query.direction === 'asc' ? 'asc' : 'desc'))
const from = computed(() => (typeof route.query.from === 'string' ? route.query.from : ''))
const to = computed(() => (typeof route.query.to === 'string' ? route.query.to : ''))
const showFilters = ref(Boolean(kind.value || tag.value || from.value || to.value))
const hasFilters = computed(() => Boolean(q.value || kind.value || tag.value || from.value || to.value))

function setQuery(patch: Record<string, string | number | null | undefined>) {
  const next: Record<string, string> = {}
  for (const [key, value] of Object.entries({ ...route.query, ...patch })) {
    if (value !== null && value !== undefined && value !== '') next[key] = String(value)
  }
  void router.replace({ query: next })
}

function resetFilters() {
  void router.replace({ query: folderId.value ? { folder: folderId.value } : {} })
}

const filters = computed<DocumentFilters>(() => ({
  q: q.value,
  kind: kind.value,
  tag: tag.value,
  from: from.value,
  to: to.value,
  // A search looks everywhere; otherwise "My documents" shows the open folder.
  folder: props.mode === 'all' && !q.value ? (folderId.value ?? 'root') : null,
  favorites: props.mode === 'favorites',
  trashed: props.mode === 'trash',
  recent: props.mode === 'recent',
  sort: props.mode === 'recent' ? undefined : sort.value,
  direction: direction.value,
  per_page: PER_PAGE,
}))

// ---- Data ----
const documents = ref<DocumentItem[]>([])
const total = ref(0)
const page = ref(1)
const lastPage = ref(1)
const loading = ref(true)
const loadingMore = ref(false)
const failed = ref(false)
let pollTimer: ReturnType<typeof setTimeout> | undefined
let requestId = 0

async function load(reset = true) {
  const id = ++requestId
  if (reset) {
    loading.value = documents.value.length === 0
    page.value = 1
  } else {
    loadingMore.value = true
  }
  failed.value = false
  try {
    const result = await documentsApi.list({ ...filters.value, page: page.value })
    if (id !== requestId) return
    documents.value = reset ? result.data : [...documents.value, ...result.data]
    total.value = result.meta.total
    lastPage.value = result.meta.last_page
    schedulePoll()
  } catch {
    if (id === requestId) failed.value = true
  } finally {
    if (id === requestId) {
      loading.value = false
      loadingMore.value = false
    }
  }
}

/** While thumbnails are being generated, refresh quietly. */
function schedulePoll() {
  clearTimeout(pollTimer)
  if (documents.value.some((d) => d.status === 'processing')) pollTimer = setTimeout(() => void load(true), 2500)
}

function loadMore() {
  page.value++
  void load(false)
}

watch(filters, () => void load(true), { immediate: true, deep: true })
watch(() => library.revision, () => void load(true))
watch(() => props.mode, () => { documents.value = [] })
onBeforeUnmount(() => clearTimeout(pollTimer))

// ---- Folders ----
const subfolders = computed(() => (props.mode === 'all' && !q.value ? library.childrenOf(folderId.value) : []))
const breadcrumb = computed(() => library.pathOf(folderId.value))

const folderDialog = ref<{ mode: 'create' | 'rename'; folder?: FolderType } | null>(null)
const folderName = ref('')
const folderErrors = ref<Record<string, string[]>>({})
const folderSaving = ref(false)

function openFolderDialog(mode: 'create' | 'rename', folder?: FolderType) {
  folderDialog.value = { mode, folder }
  folderName.value = folder?.name ?? ''
  folderErrors.value = {}
}

async function saveFolder() {
  if (!folderDialog.value) return
  folderSaving.value = true
  folderErrors.value = {}
  try {
    if (folderDialog.value.mode === 'create') {
      await foldersApi.create(folderName.value.trim(), folderId.value)
      ui.toast(t('documents.toasts.folderCreated'))
    } else if (folderDialog.value.folder) {
      await foldersApi.update(folderDialog.value.folder.id, { name: folderName.value.trim() })
    }
    folderDialog.value = null
    await library.loadFolders()
  } catch (error) {
    const apiError = toApiError(error, t('common.genericError'))
    folderErrors.value = Object.keys(apiError.errors).length ? apiError.errors : { name: [apiError.message] }
  } finally {
    folderSaving.value = false
  }
}

async function deleteFolder(folder: FolderType) {
  const ok = await ui.confirm({
    title: t('documents.deleteFolder'),
    message: t('documents.deleteFolderConfirm', { name: folder.name }),
    confirmLabel: t('common.delete'),
    danger: true,
  })
  if (!ok) return
  try {
    await foldersApi.destroy(folder.id)
    ui.toast(t('documents.toasts.folderDeleted'))
    library.documentsChanged()
  } catch (error) {
    ui.toast(toApiError(error, t('common.genericError')).message, 'error')
  }
}

// ---- Trash ----
async function emptyTrash() {
  const ok = await ui.confirm({
    title: t('documents.actions.emptyTrash'),
    message: t('documents.emptyTrashConfirm'),
    confirmLabel: t('documents.actions.emptyTrash'),
    danger: true,
  })
  if (!ok) return
  try {
    await documentsApi.emptyTrash()
    ui.toast(t('documents.toasts.trashEmptied'))
    library.documentsChanged()
  } catch (error) {
    ui.toast(toApiError(error, t('common.genericError')).message, 'error')
  }
}

// ---- Presentation ----
const titleIcon = computed(() => ({ all: Folder, recent: Clock, favorites: Star, trash: Trash2 })[props.mode])
const empty = computed(() => {
  if (hasFilters.value) return { icon: SearchX, title: t('documents.empty.search'), text: t('documents.empty.searchText') }
  if (props.mode === 'favorites') return { icon: Star, title: t('documents.empty.favorites'), text: t('documents.empty.favoritesText') }
  if (props.mode === 'trash') return { icon: Trash2, title: t('documents.empty.trash'), text: t('documents.empty.trashText') }
  return { icon: Inbox, title: t('documents.empty.all'), text: t('documents.empty.allText') }
})
const sortOptions = ['updated_at', 'created_at', 'name', 'size_bytes'] as const
const kinds: DocumentKind[] = ['pdf', 'image', 'word', 'excel', 'powerpoint']
</script>

<template>
  <div class="mx-auto max-w-[1280px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <!-- Header -->
    <header class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
      <div class="min-w-0">
        <h1 class="page-title flex items-center gap-2.5">
          <component :is="titleIcon" :size="22" class="text-primary-600" />
          {{ t(`documents.titles.${mode}`) }}
        </h1>
        <p class="mt-1 text-ink-muted">
          {{ t(`documents.subtitles.${mode}`, { days: TRASH_DAYS }) }}
          <span v-if="!loading" class="text-ink-subtle">· {{ t('documents.count', { n: total }, total) }}</span>
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <AppButton v-if="mode === 'all'" variant="secondary" :icon="FolderPlus" @click="openFolderDialog('create')">{{ t('documents.newFolder') }}</AppButton>
        <AppButton v-if="mode === 'trash' && total > 0" variant="secondary" :icon="Trash2" class="text-danger" @click="emptyTrash">{{ t('documents.actions.emptyTrash') }}</AppButton>
      </div>
    </header>

    <!-- Breadcrumb -->
    <nav v-if="mode === 'all' && !q" class="mt-5 flex min-w-0 flex-wrap items-center gap-1 text-[13px]" aria-label="breadcrumb">
      <RouterLink :to="{ query: {} }" class="inline-flex items-center gap-1.5 rounded-sm px-1.5 py-1 font-medium" :class="folderId ? 'text-ink-muted hover:text-ink' : 'text-ink'">
        <Home :size="14" /> {{ t('documents.allFolders') }}
      </RouterLink>
      <template v-for="(crumb, i) in breadcrumb" :key="crumb.id">
        <ChevronRight :size="14" class="text-ink-subtle" />
        <RouterLink :to="{ query: { folder: crumb.id } }" class="truncate rounded-sm px-1.5 py-1 font-medium" :class="i === breadcrumb.length - 1 ? 'text-ink' : 'text-ink-muted hover:text-ink'">
          {{ crumb.name }}
        </RouterLink>
      </template>
    </nav>

    <!-- Toolbar -->
    <div class="mt-4 flex flex-wrap items-center gap-2">
      <AppButton variant="secondary" size="sm" :icon="SlidersHorizontal" :aria-expanded="showFilters" @click="showFilters = !showFilters">
        {{ t('documents.filters') }}
      </AppButton>
      <div v-if="mode !== 'recent'" class="flex items-center gap-1">
        <label class="sr-only" for="sort">{{ t('documents.sort') }}</label>
        <select id="sort" class="field h-8 w-auto py-0 pr-8 text-[13px]" :value="sort" @change="setQuery({ sort: ($event.target as HTMLSelectElement).value })">
          <option v-for="option in sortOptions" :key="option" :value="option">{{ t(`documents.sorts.${option}`) }}</option>
        </select>
        <AppButton
          variant="ghost"
          size="sm"
          icon-only
          :icon="direction === 'asc' ? ArrowUpNarrowWide : ArrowDownWideNarrow"
          :label="direction === 'asc' ? t('documents.asc') : t('documents.desc')"
          @click="setQuery({ direction: direction === 'asc' ? 'desc' : 'asc' })"
        />
      </div>
      <p v-if="q" class="text-[13px] text-ink-muted">« {{ q }} »</p>
      <AppButton v-if="hasFilters" variant="ghost" size="sm" :icon="RotateCcw" @click="resetFilters">{{ t('documents.resetFilters') }}</AppButton>
      <div class="ml-auto flex rounded-md border border-line bg-surface p-0.5" role="group">
        <button type="button" class="grid size-7 place-items-center rounded-sm" :class="view === 'grid' ? 'bg-canvas text-ink' : 'text-ink-subtle hover:text-ink'" :aria-pressed="view === 'grid'" :aria-label="t('documents.grid')" @click="view = 'grid'"><LayoutGrid :size="15" /></button>
        <button type="button" class="grid size-7 place-items-center rounded-sm" :class="view === 'list' ? 'bg-canvas text-ink' : 'text-ink-subtle hover:text-ink'" :aria-pressed="view === 'list'" :aria-label="t('documents.list')" @click="view = 'list'"><List :size="15" /></button>
      </div>
    </div>

    <div v-if="showFilters" class="card mt-3 grid gap-3 p-3 sm:grid-cols-2 lg:grid-cols-4">
      <label class="space-y-1 text-[13px] font-medium">
        <span>{{ t('documents.kind') }}</span>
        <select class="field" :value="kind" @change="setQuery({ kind: ($event.target as HTMLSelectElement).value })">
          <option value="">{{ t('kinds.all') }}</option>
          <option v-for="k in kinds" :key="k" :value="k">{{ t(`kinds.${k}`) }}</option>
        </select>
      </label>
      <label class="space-y-1 text-[13px] font-medium">
        <span>{{ t('documents.tag') }}</span>
        <select class="field" :value="tag ?? ''" @change="setQuery({ tag: ($event.target as HTMLSelectElement).value })">
          <option value="">{{ t('documents.allTags') }}</option>
          <option v-for="item in library.tags" :key="item.id" :value="item.id">{{ item.name }}</option>
        </select>
      </label>
      <label class="space-y-1 text-[13px] font-medium">
        <span>{{ t('documents.dateFrom') }}</span>
        <input type="date" class="field" :value="from" @change="setQuery({ from: ($event.target as HTMLInputElement).value })" />
      </label>
      <label class="space-y-1 text-[13px] font-medium">
        <span>{{ t('documents.dateTo') }}</span>
        <input type="date" class="field" :value="to" :min="from || undefined" @change="setQuery({ to: ($event.target as HTMLInputElement).value })" />
      </label>
    </div>

    <!-- Sub-folders -->
    <section v-if="subfolders.length" class="mt-6" :aria-label="t('documents.folders')">
      <h2 class="mb-2.5 text-xs font-semibold uppercase tracking-[0.08em] text-ink-subtle">{{ t('documents.folders') }}</h2>
      <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        <div v-for="folder in subfolders" :key="folder.id" class="card group relative flex items-center gap-3 p-3 transition hover:border-line-strong hover:shadow-pop">
          <RouterLink :to="{ query: { folder: folder.id } }" class="absolute inset-0" :aria-label="folder.name" />
          <span class="grid size-9 place-items-center rounded-md bg-amber-50 text-amber-500"><Folder :size="18" class="fill-amber-200" /></span>
          <div class="min-w-0 flex-1">
            <p class="truncate text-[13px] font-semibold">{{ folder.name }}</p>
            <p class="text-xs text-ink-subtle">{{ t('documents.count', { n: folder.documents_count ?? 0 }, folder.documents_count ?? 0) }}</p>
          </div>
          <AppMenu :label="t('documents.actions.menu')" class="relative z-10">
            <template #trigger="{ toggle, open }">
              <button type="button" class="grid size-8 place-items-center rounded-md text-ink-subtle hover:bg-ink/5 hover:text-ink" aria-haspopup="menu" :aria-expanded="open" :aria-label="`${t('documents.actions.menu')} — ${folder.name}`" @click="toggle">
                <MoreVertical :size="16" />
              </button>
            </template>
            <AppMenuItem :icon="Pencil" @select="openFolderDialog('rename', folder)">{{ t('documents.renameFolder') }}</AppMenuItem>
            <AppMenuItem :icon="Trash2" danger @select="deleteFolder(folder)">{{ t('documents.deleteFolder') }}</AppMenuItem>
          </AppMenu>
        </div>
      </div>
    </section>

    <!-- Documents -->
    <section class="mt-6">
      <div v-if="failed" class="card flex items-center justify-between gap-4 p-4" role="alert">
        <p class="text-ink-muted">{{ t('common.genericError') }}</p>
        <AppButton variant="secondary" size="sm" :icon="RotateCcw" @click="load(true)">{{ t('common.retry') }}</AppButton>
      </div>

      <div v-else-if="loading" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
        <div v-for="n in 10" :key="n" class="card overflow-hidden">
          <div class="aspect-[4/3] animate-pulse bg-canvas" />
          <div class="space-y-2 p-3"><div class="h-3 w-3/4 animate-pulse rounded bg-canvas" /><div class="h-2.5 w-1/2 animate-pulse rounded bg-canvas" /></div>
        </div>
      </div>

      <div v-else-if="!documents.length" class="card">
        <EmptyState :icon="empty.icon" :title="empty.title" :text="empty.text">
          <AppButton v-if="hasFilters" variant="secondary" :icon="RotateCcw" @click="resetFilters">{{ t('documents.resetFilters') }}</AppButton>
          <AppButton v-else-if="mode === 'all'" :icon="Upload" @click="$emit('upload')">{{ t('nav.upload') }}</AppButton>
        </EmptyState>
      </div>

      <div v-else-if="view === 'grid'" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
        <DocumentCard v-for="doc in documents" :key="doc.id" :document="doc" />
      </div>

      <div v-else class="card">
        <table class="w-full table-fixed">
          <thead class="border-b border-line bg-canvas/60 [&_th:first-child]:rounded-tl-lg [&_th:last-child]:rounded-tr-lg text-left text-xs text-ink-muted">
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
            <DocumentRow v-for="doc in documents" :key="doc.id" :document="doc" />
          </tbody>
        </table>
      </div>

      <div v-if="page < lastPage && !loading" class="mt-6 flex justify-center">
        <AppButton variant="secondary" :loading="loadingMore" @click="loadMore">{{ t('documents.loadMore') }}</AppButton>
      </div>
    </section>

    <!-- Folder dialog -->
    <AppModal :open="folderDialog !== null" :title="folderDialog?.mode === 'rename' ? t('documents.renameFolder') : t('documents.newFolder')" size="sm" @close="folderDialog = null">
      <form id="folder-form" @submit.prevent="saveFolder">
        <AppInput v-model="folderName" :label="t('documents.folderName')" required autofocus :error="folderErrors.name" />
      </form>
      <template #footer>
        <AppButton variant="secondary" @click="folderDialog = null">{{ t('common.cancel') }}</AppButton>
        <AppButton type="submit" form="folder-form" :loading="folderSaving" :disabled="!folderName.trim()">
          {{ folderDialog?.mode === 'rename' ? t('common.save') : t('common.create') }}
        </AppButton>
      </template>
    </AppModal>
  </div>
</template>
