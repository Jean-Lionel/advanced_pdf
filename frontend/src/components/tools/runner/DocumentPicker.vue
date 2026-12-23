<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Check, CloudUpload, Lock, Search } from 'lucide-vue-next'
import DocumentThumb from '@/components/documents/DocumentThumb.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppModal from '@/components/ui/AppModal.vue'
import { documentsApi } from '@/api'
import { toApiError } from '@/api/http'
import { useFormat } from '@/composables/useFormat'
import { useAuthStore } from '@/stores/auth'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import type { DocumentItem, DocumentKind } from '@/types'

/**
 * Pick documents from "My documents" or upload new ones from the computer.
 * Visitors without an account go straight to the file dialog, and may drop files anywhere on the page.
 */
const props = withDefaults(
  defineProps<{ open: boolean; multiple?: boolean; kinds?: DocumentKind[]; title?: string; allowLocked?: boolean; allowFailed?: boolean; drop?: boolean }>(),
  { multiple: false, kinds: () => ['pdf'], allowLocked: false, allowFailed: false, drop: true },
)
const emit = defineEmits<{ close: []; select: [documents: DocumentItem[]] }>()

const { t } = useI18n()
const { bytes, relative } = useFormat()
const auth = useAuthStore()
const library = useLibraryStore()
const ui = useUiStore()

const query = ref('')
const documents = ref<DocumentItem[]>([])
const selected = ref<Map<string, DocumentItem>>(new Map())
const loading = ref(false)
const uploading = ref<{ name: string; progress: number }[]>([])
const uploadError = ref('')
const input = ref<HTMLInputElement | null>(null)

const accept = computed(() => {
  const byKind: Record<DocumentKind, string> = {
    pdf: '.pdf', image: '.png,.jpg,.jpeg,.webp,.tif,.tiff', word: '.docx',
    excel: '.xlsx', powerpoint: '.pptx', other: '.html,.htm',
  }
  return props.kinds.map((kind) => byKind[kind]).join(',')
})

async function load() {
  if (!auth.isAuthenticated) return
  loading.value = true
  try {
    const result = await documentsApi.list({
      q: query.value,
      kind: props.kinds.length === 1 ? props.kinds[0] : undefined,
      per_page: 60,
      sort: 'updated_at',
    })
    documents.value = result.data.filter((d) => props.kinds.includes(d.kind))
  } finally {
    loading.value = false
  }
}

let timer: ReturnType<typeof setTimeout> | undefined
watch(query, () => {
  clearTimeout(timer)
  timer = setTimeout(load, 250)
})

watch(
  () => props.open,
  (open) => {
    if (!open) return
    selected.value = new Map()
    uploadError.value = ''
    void load()
    if (!auth.isMember && !documents.value.length) input.value?.click()
  },
)

/** Password-protected PDFs cannot be processed until they are unlocked. */
function isLocked(doc: DocumentItem) {
  return doc.kind === 'pdf' && doc.pdf.encrypted && !doc.page_count
}

function isUnavailable(doc: DocumentItem) {
  return (isLocked(doc) && !props.allowLocked) || (doc.status === 'failed' && !props.allowFailed)
}

function toggle(doc: DocumentItem) {
  if (isUnavailable(doc)) return
  const next = new Map(props.multiple ? selected.value : [])
  if (next.has(doc.id)) next.delete(doc.id)
  else next.set(doc.id, doc)
  selected.value = next
  if (!props.multiple && next.size) confirm()
}

function confirm() {
  emit('select', [...selected.value.values()])
  emit('close')
}

async function onFiles(e: Event) {
  const target = e.target as HTMLInputElement
  const files = Array.from(target.files ?? [])
  target.value = ''
  await upload(files)
}

/** Closing the file dialog without a choice leaves nothing to show to a new visitor. */
function onDialogCancelled() {
  if (!auth.isMember && !documents.value.length) emit('close')
}

async function upload(files: File[]) {
  uploadError.value = ''
  for (const file of files) {
    const row = reactive({ name: file.name, progress: 0 })
    uploading.value.push(row)
    try {
      await auth.ensureSession()
      const doc = await documentsApi.upload(file, null, (ev) => {
        row.progress = ev.total ? Math.round((ev.loaded / ev.total) * 100) : 0
      })
      documents.value = [doc, ...documents.value.filter((d) => d.id !== doc.id)]
      library.documentsChanged()
      if (props.multiple) selected.value = new Map([...selected.value, [doc.id, doc]])
      else {
        selected.value = new Map([[doc.id, doc]])
        confirm()
      }
    } catch (error) {
      const apiError = toApiError(error, t('common.genericError'))
      uploadError.value = `${file.name} : ${apiError.errors.file?.[0] ?? apiError.message}`
      if (!props.open) ui.toast(uploadError.value, 'error')
    } finally {
      uploading.value = uploading.value.filter((r) => r !== row)
    }
  }
}

async function onPageDrop(event: DragEvent) {
  const files = Array.from(event.dataTransfer?.files ?? [])
  if (auth.isMember || !props.drop || !files.length) return
  event.preventDefault()
  const extensions = accept.value.split(',')
  const usable = files.filter((file) => extensions.some((extension) => file.name.toLowerCase().endsWith(extension)))
  if (!usable.length) {
    ui.toast(t('guest.wrongType', { types: extensions.join(', ') }), 'error')
    return
  }
  selected.value = new Map()
  await upload(props.multiple ? usable : usable.slice(0, 1))
  if (props.multiple && selected.value.size) confirm()
}

onMounted(() => window.addEventListener('drop', onPageDrop))
onBeforeUnmount(() => window.removeEventListener('drop', onPageDrop))
</script>

<template>
  <input ref="input" type="file" class="hidden" :accept="accept" :multiple="multiple" @change="onFiles" @cancel="onDialogCancelled" />

  <!-- Progress of files dropped on the page while the dialog is closed -->
  <Teleport to="body">
    <div v-if="!open && uploading.length" class="fixed inset-x-4 bottom-4 z-50 mx-auto max-w-sm rounded-lg border border-line bg-surface p-4 shadow-pop" role="status">
      <p v-for="row in uploading" :key="row.name" class="flex justify-between gap-3 text-[13px]"><span class="truncate font-medium">{{ row.name }}</span><span class="tabular-nums text-ink-muted">{{ row.progress }}%</span></p>
    </div>
  </Teleport>

  <AppModal :open="open" :title="title ?? (multiple ? t('runner.pickDocuments') : t('runner.pickDocument'))" size="lg" @close="emit('close')">
    <div class="flex flex-col gap-3 sm:flex-row">
      <div class="relative flex-1">
        <Search :size="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-subtle" />
        <input v-model="query" type="search" class="field pl-9" :placeholder="t('common.search')" :aria-label="t('common.search')" />
      </div>
      <AppButton variant="secondary" :icon="CloudUpload" @click="input?.click()">{{ t('runner.uploadNew') }}</AppButton>
    </div>

    <ul v-if="uploading.length" class="mt-3 space-y-2">
      <li v-for="row in uploading" :key="row.name" class="rounded-md bg-canvas px-3 py-2 text-[13px]">
        <div class="flex justify-between"><span class="truncate">{{ row.name }}</span><span class="tabular-nums text-ink-muted">{{ row.progress }}%</span></div>
        <div class="mt-1.5 h-1 rounded-full bg-line"><div class="h-full rounded-full bg-primary-500 transition-[width]" :style="{ width: `${row.progress}%` }" /></div>
      </li>
    </ul>
    <p v-if="uploadError" class="mt-3 rounded-md bg-danger-50 px-3 py-2 text-[13px] text-red-700" role="alert">{{ uploadError }}</p>

    <div class="-mx-2 mt-3 max-h-[55vh] min-h-48 overflow-y-auto">
      <p v-if="loading && !documents.length" class="py-10 text-center text-ink-subtle">{{ t('common.loading') }}</p>
      <p v-else-if="!documents.length" class="py-10 text-center text-ink-subtle">{{ t('runner.noDocuments') }}</p>
      <ul v-else class="grid grid-cols-1 gap-1 sm:grid-cols-2">
        <li v-for="doc in documents" :key="doc.id">
          <button
            type="button"
            class="flex w-full items-center gap-3 rounded-md px-2 py-2 text-left transition hover:bg-canvas disabled:cursor-not-allowed disabled:opacity-50"
            :class="selected.has(doc.id) && 'bg-primary-50 ring-1 ring-primary-200 hover:bg-primary-50'"
            :disabled="isUnavailable(doc)"
            :aria-pressed="selected.has(doc.id)"
            @click="toggle(doc)"
          >
            <DocumentThumb :document="doc" size="sm" />
            <span class="min-w-0 flex-1">
              <span class="block truncate text-[13px] font-medium">{{ doc.name }}</span>
              <span class="block text-xs text-ink-subtle">
                <template v-if="isLocked(doc)"><Lock :size="11" class="mr-0.5 inline" />{{ t('runner.locked') }}</template>
                <template v-else>{{ bytes(doc.size_bytes) }}<template v-if="doc.page_count"> · {{ t('common.pages', { n: doc.page_count }, doc.page_count) }}</template> · {{ relative(doc.updated_at) }}</template>
              </span>
            </span>
            <span v-if="multiple" class="grid size-5 shrink-0 place-items-center rounded border" :class="selected.has(doc.id) ? 'border-primary-600 bg-primary-600 text-white' : 'border-line-strong'">
              <Check v-if="selected.has(doc.id)" :size="13" />
            </span>
          </button>
        </li>
      </ul>
    </div>

    <template v-if="multiple" #footer>
      <AppButton variant="secondary" @click="emit('close')">{{ t('common.cancel') }}</AppButton>
      <AppButton :disabled="!selected.size" @click="confirm">{{ t('runner.addSelected', { n: selected.size }, selected.size) }}</AppButton>
    </template>
  </AppModal>
</template>
