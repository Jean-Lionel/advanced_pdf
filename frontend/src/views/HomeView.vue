<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { CircleAlert, CloudUpload, FileCheck, LoaderCircle, Search } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import { documentsApi } from '@/api'
import { toApiError } from '@/api/http'
import { useFormat } from '@/composables/useFormat'
import { useGuestLimits } from '@/composables/useGuestLimits'
import { CATEGORY_META, suggestedTools, TOOL_ICONS } from '@/data/tools'
import { useAuthStore } from '@/stores/auth'
import { useLibraryStore } from '@/stores/library'
import { ACCEPT_ATTRIBUTE } from '@/stores/uploads'
import type { DocumentItem } from '@/types'

/** Public home page: bring a file first, or pick a tool first. No account needed. */
const { t } = useI18n()
const { bytes } = useFormat()
const { retention } = useGuestLimits()
const auth = useAuthStore()
const library = useLibraryStore()

const input = ref<HTMLInputElement | null>(null)
const documents = ref<DocumentItem[]>([])
const uploading = ref<{ name: string; progress: number } | null>(null)
const error = ref('')
const dragging = ref(false)
const query = ref('')

async function upload(files: File[]) {
  if (!files.length || uploading.value) return
  error.value = ''
  documents.value = []
  const uploaded: DocumentItem[] = []
  for (const file of files) {
    uploading.value = { name: file.name, progress: 0 }
    try {
      await auth.ensureSession()
      uploaded.push(await documentsApi.upload(file, null, (event) => {
        if (uploading.value && event.total) uploading.value.progress = Math.round((event.loaded / event.total) * 100)
      }))
    } catch (e) {
      const apiError = toApiError(e, t('common.genericError'))
      error.value = `${file.name} : ${apiError.errors.file?.[0] ?? apiError.message}`
    }
  }
  uploading.value = null
  documents.value = uploaded
}

function onPicked(event: Event) {
  const target = event.target as HTMLInputElement
  const files = Array.from(target.files ?? [])
  target.value = ''
  void upload(files)
}

function onDrop(event: DragEvent) {
  dragging.value = false
  void upload(Array.from(event.dataTransfer?.files ?? []))
}

const available = computed(() => new Set(library.tools.filter((tool) => tool.status === 'available' && !tool.account_only).map((tool) => tool.slug)))
const suggestions = computed(() => suggestedTools(documents.value.map((doc) => doc.kind)).filter((slug) => available.value.has(slug)))
const documentIds = computed(() => documents.value.map((doc) => doc.id).join(','))

const normalized = (value: string) => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()
const groups = computed(() => {
  const q = normalized(query.value.trim())
  return library.categories
    .map((category) => ({
      category,
      tools: library.tools.filter((tool) => tool.category === category && tool.status === 'available'
        && (!q || normalized(`${t(`tools.${tool.slug}.name`)} ${t(`tools.${tool.slug}.desc`)}`).includes(q))),
    }))
    .filter((group) => group.tools.length)
})
</script>

<template>
  <div>
    <section class="bg-navy-900 px-4 pb-16 pt-10 text-white sm:px-6 sm:pb-20 sm:pt-14 lg:px-8">
      <div class="mx-auto max-w-3xl text-center">
        <h1 class="text-balance text-[32px] font-semibold leading-[1.12] tracking-tight sm:text-[44px]">{{ t('home.title') }}</h1>
        <p class="mx-auto mt-4 max-w-xl text-pretty text-base text-navy-200">{{ t('home.subtitle') }}</p>
      </div>

      <!-- The drop zone is a sheet of paper with a folded corner, like the logo -->
      <div class="relative mx-auto mt-9 max-w-3xl">
        <div
          class="sheet bg-surface px-5 py-9 text-center text-ink transition-colors sm:px-10 sm:py-12"
          :class="dragging && 'bg-primary-50'"
          @dragover.prevent="dragging = true"
          @dragleave="dragging = false"
          @drop.prevent="onDrop"
        >
          <div v-if="uploading" role="status">
            <LoaderCircle :size="32" class="mx-auto animate-spin text-primary-600" />
            <p class="mt-4 truncate text-[15px] font-semibold">{{ t('home.uploading', { name: uploading.name }) }}</p>
            <div class="mx-auto mt-4 h-2 max-w-sm overflow-hidden rounded-full bg-line"><div class="h-full rounded-full bg-primary-600 transition-[width]" :style="{ width: `${uploading.progress}%` }" /></div>
          </div>

          <div v-else-if="documents.length">
            <p class="flex items-center justify-center gap-2 text-[13px] text-ink-muted">
              <FileCheck :size="17" class="shrink-0 text-success" /><span class="truncate">{{ documents.map((doc) => doc.name).join(', ') }}</span>
            </p>
            <h2 class="mt-3 text-xl font-semibold">{{ t('home.whatNext') }}</h2>
            <div v-if="suggestions.length" class="mt-5 grid grid-cols-2 gap-2 sm:grid-cols-4">
              <RouterLink
                v-for="slug in suggestions"
                :key="slug"
                :to="{ path: `/tools/${slug}`, query: { document: documentIds } }"
                class="flex flex-col items-center gap-2 rounded-md border border-line px-2 py-4 text-[13px] font-medium transition hover:border-primary-500 hover:bg-primary-50"
              >
                <component :is="TOOL_ICONS[slug]" :size="22" class="text-primary-600" aria-hidden="true" />{{ t(`tools.${slug}.name`) }}
              </RouterLink>
            </div>
            <p v-else class="mt-3 text-ink-muted">{{ t('home.noTool') }}</p>
            <AppButton class="mt-5" variant="ghost" @click="input?.click()">{{ t('home.otherFiles') }}</AppButton>
          </div>

          <div v-else>
            <CloudUpload :size="36" class="mx-auto text-primary-600" aria-hidden="true" />
            <p class="mt-3 text-xl font-semibold">{{ t('home.drop') }}</p>
            <AppButton class="mt-5" size="lg" @click="input?.click()">{{ t('home.choose') }}</AppButton>
            <p v-if="library.guestLimits" class="mt-4 text-[13px] text-ink-muted">{{ t('home.formats', { size: bytes(library.guestLimits.max_file_size_bytes) }) }}</p>
          </div>

          <p v-if="error" class="mx-auto mt-5 flex max-w-lg items-start gap-2 rounded-md bg-danger-50 px-3 py-2.5 text-left text-[13px] text-red-700" role="alert"><CircleAlert :size="16" class="mt-px shrink-0" />{{ error }}</p>
        </div>
        <span class="fold" aria-hidden="true" />
        <input ref="input" type="file" class="hidden" multiple :accept="ACCEPT_ATTRIBUTE" @change="onPicked" />
      </div>
    </section>

    <section class="mx-auto max-w-[1280px] px-4 py-12 sm:px-6 lg:px-8" aria-labelledby="home-tools">
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <h2 id="home-tools" class="text-2xl font-semibold tracking-tight">{{ t('home.allTools') }}</h2>
        <div class="relative sm:w-96">
          <Search :size="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-subtle" aria-hidden="true" />
          <input v-model="query" type="search" class="field pl-9" :placeholder="t('home.search')" :aria-label="t('common.search')" />
        </div>
      </div>

      <div class="mt-8 gap-x-10 sm:columns-2 lg:columns-3">
        <section v-for="group in groups" :key="group.category" class="mb-10 break-inside-avoid" :aria-labelledby="`home-${group.category}`">
          <h3 :id="`home-${group.category}`" class="border-b border-line-strong pb-2 text-[15px] font-semibold">{{ t(`categories.${group.category}`) }}</h3>
          <ul class="mt-1.5">
            <li v-for="tool in group.tools" :key="tool.slug">
              <RouterLink :to="`/tools/${tool.slug}`" class="-mx-2 flex items-center gap-3 rounded-md px-2 py-2 transition hover:bg-primary-50">
                <span class="grid size-9 shrink-0 place-items-center rounded-md" :class="CATEGORY_META[tool.category].chip"><component :is="TOOL_ICONS[tool.slug]" :size="18" aria-hidden="true" /></span>
                <span class="min-w-0"><span class="block text-sm font-medium">{{ t(`tools.${tool.slug}.name`) }}</span><span class="block text-[13px] text-ink-muted">{{ t(`tools.${tool.slug}.desc`) }}</span></span>
              </RouterLink>
            </li>
          </ul>
        </section>
      </div>
      <p v-if="library.toolsLoaded && !groups.length" class="text-ink-muted">{{ t('home.noResult', { q: query }) }}</p>
    </section>

    <section v-if="library.guestLimits && library.freeLimits" class="border-t border-line bg-surface px-4 py-12 sm:px-6 lg:px-8" aria-labelledby="home-account">
      <div class="mx-auto max-w-3xl">
        <h2 id="home-account" class="text-2xl font-semibold tracking-tight">{{ t('home.accountTitle') }}</h2>
        <div class="mt-6 overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead><tr class="border-b border-line-strong"><td /><th scope="col" class="py-2.5 pr-4 font-semibold">{{ t('home.without') }}</th><th scope="col" class="py-2.5 font-semibold text-primary-700">{{ t('home.with') }}</th></tr></thead>
            <tbody class="[&_td]:py-3 [&_td]:pr-4 [&_th]:py-3 [&_th]:pr-4 [&_th]:font-normal [&_th]:text-ink-muted [&_tr]:border-b [&_tr]:border-line">
              <tr><th scope="row">{{ t('home.rows.files') }}</th><td>{{ t('home.rows.filesGuest', { time: retention }) }}</td><td>{{ t('home.rows.filesFree') }}</td></tr>
              <tr><th scope="row">{{ t('home.rows.storage') }}</th><td>{{ bytes(library.guestLimits.storage_quota_bytes) }}</td><td>{{ bytes(library.freeLimits.storage_quota_bytes) }}</td></tr>
              <tr><th scope="row">{{ t('home.rows.tasks') }}</th><td>{{ library.guestLimits.daily_task_limit }}</td><td>{{ library.freeLimits.daily_task_limit }}</td></tr>
              <tr><th scope="row">{{ t('home.rows.extra') }}</th><td>{{ t('home.rows.no') }}</td><td>{{ t('home.rows.yes') }}</td></tr>
            </tbody>
          </table>
        </div>
        <AppButton class="mt-7" size="lg" to="/register">{{ t('auth.signUp') }}</AppButton>
      </div>
    </section>
  </div>
</template>

<style scoped>
.sheet {
  border-radius: 14px;
  clip-path: polygon(0 0, calc(100% - 44px) 0, 100% 44px, 100% 100%, 0 100%);
}
.fold {
  position: absolute;
  top: 0;
  right: 0;
  width: 44px;
  height: 44px;
  border-bottom-left-radius: 8px;
  background: linear-gradient(to top right, var(--color-primary-200) 50%, transparent 50%);
  pointer-events: none;
}
</style>
