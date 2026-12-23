<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { ArrowLeftToLine, ArrowRightToLine, Copy, FilePlus, FileStack, Redo2, RotateCcw, RotateCw, Trash2, Undo2 } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import { useToolDocument } from '@/composables/useToolDocument'
import { parsePageRange } from '@/lib/pageRange'
import { loadPdf } from '@/lib/pdfjs'
import type { DocumentItem, OrganizePage } from '@/types'
import DocumentPicker from './DocumentPicker.vue'
import PageThumb from './PageThumb.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import ToolLayout from './ToolLayout.vue'

/** One page of the result: a page of a source document, or a blank page. */
interface Item {
  key: number
  docId: string | null
  page: number
  blank: boolean
  rotate: number
}

const props = defineProps<{ initialDocumentId?: string; busy?: boolean }>()
const emit = defineEmits<{ run: [payload: Record<string, unknown>] }>()
const { t } = useI18n()

const { document, pageCount } = useToolDocument(props.initialDocumentId)
const sources = ref(new Map<string, DocumentItem>())
const items = ref<Item[]>([])
const selected = ref(new Set<number>())
const lastClicked = ref<number | null>(null)
const picking = ref<'main' | 'import' | null>(null)
const outputName = ref('')
const rangeText = ref('')
const thumbWidth = ref(112)
let nextKey = 1

// ---------- history (undo / redo) ----------
const past = ref<Item[][]>([])
const future = ref<Item[][]>([])
const clone = (list: Item[]) => list.map((i) => ({ ...i }))

function commit(mutator: (list: Item[]) => Item[]) {
  past.value.push(clone(items.value))
  if (past.value.length > 60) past.value.shift()
  future.value = []
  items.value = mutator(clone(items.value))
}
function undo() {
  const previous = past.value.pop()
  if (!previous) return
  future.value.push(clone(items.value))
  items.value = previous
  selected.value = new Set()
}
function redo() {
  const next = future.value.pop()
  if (!next) return
  past.value.push(clone(items.value))
  items.value = next
  selected.value = new Set()
}

// ---------- sources ----------
function pagesOf(docId: string, count: number): Item[] {
  return Array.from({ length: count }, (_, i) => ({ key: nextKey++, docId, page: i + 1, blank: false, rotate: 0 }))
}

watch([document, pageCount], ([doc, count]) => {
  if (!doc || !count) return
  sources.value = new Map([[doc.id, doc]])
  items.value = pagesOf(doc.id, count)
  past.value = []
  future.value = []
  selected.value = new Set()
})

async function importDocuments(docs: DocumentItem[]) {
  const added: Item[] = []
  for (const doc of docs) {
    try {
      const pdf = await loadPdf(doc.file_url)
      sources.value.set(doc.id, doc)
      added.push(...pagesOf(doc.id, pdf.numPages))
    } catch {
      /* unreadable file: skipped */
    }
  }
  if (added.length) commit((list) => [...list, ...added])
}

// ---------- selection ----------
function onTileClick(event: MouseEvent, index: number) {
  const key = items.value[index]!.key
  const next = new Set(selected.value)
  if (event.shiftKey && lastClicked.value !== null) {
    const [a, b] = [Math.min(lastClicked.value, index), Math.max(lastClicked.value, index)]
    items.value.slice(a, b + 1).forEach((i) => next.add(i.key))
  } else if (next.has(key)) next.delete(key)
  else next.add(key)
  selected.value = next
  lastClicked.value = index
}

function selectBy(kind: 'all' | 'none' | 'odd' | 'even') {
  selected.value = new Set(
    items.value.filter((_, i) => kind === 'all' || (kind === 'odd' && i % 2 === 0) || (kind === 'even' && i % 2 === 1)).map((i) => i.key),
  )
}

function selectRange() {
  const positions = parsePageRange(rangeText.value, items.value.length)
  if (positions) selected.value = new Set(positions.map((p) => items.value[p - 1]!.key))
}

/** Actions apply to the selection, or to the given tile when nothing is selected. */
function targets(key?: number): Set<number> {
  return key !== undefined && !selected.value.has(key) ? new Set([key]) : selected.value
}

// ---------- actions ----------
function rotate(delta: number, key?: number) {
  const keys = targets(key)
  commit((list) => list.map((i) => (keys.has(i.key) ? { ...i, rotate: (i.rotate + delta + 360) % 360 } : i)))
}

function remove(key?: number) {
  const keys = targets(key)
  if (keys.size >= items.value.length) return
  commit((list) => list.filter((i) => !keys.has(i.key)))
  selected.value = new Set([...selected.value].filter((k) => !keys.has(k)))
}

function duplicate(key?: number) {
  const keys = targets(key)
  commit((list) => list.flatMap((i) => (keys.has(i.key) ? [i, { ...i, key: nextKey++ }] : [i])))
}

function insertBlank() {
  const lastIndex = items.value.reduce((last, item, i) => (selected.value.has(item.key) ? i : last), items.value.length - 1)
  commit((list) => [...list.slice(0, lastIndex + 1), { key: nextKey++, docId: null, page: 0, blank: true, rotate: 0 }, ...list.slice(lastIndex + 1)])
}

function moveSelection(to: 'start' | 'end') {
  commit((list) => {
    const moving = list.filter((i) => selected.value.has(i.key))
    const rest = list.filter((i) => !selected.value.has(i.key))
    return to === 'start' ? [...moving, ...rest] : [...rest, ...moving]
  })
}

function reset() {
  if (!document.value || !pageCount.value) return
  commit(() => pagesOf(document.value!.id, pageCount.value))
  selected.value = new Set()
}

// ---------- drag and drop ----------
const dragKey = ref<number | null>(null)
const dropIndex = ref<number | null>(null)

function onDragOver(event: DragEvent, index: number) {
  event.preventDefault()
  const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()
  dropIndex.value = event.clientX > rect.left + rect.width / 2 ? index + 1 : index
}

function onDrop() {
  if (dragKey.value === null || dropIndex.value === null) return
  const moving = selected.value.has(dragKey.value) ? selected.value : new Set([dragKey.value])
  const target = dropIndex.value
  commit((list) => {
    const before = list.slice(0, target).filter((i) => !moving.has(i.key))
    const after = list.slice(target).filter((i) => !moving.has(i.key))
    return [...before, ...list.filter((i) => moving.has(i.key)), ...after]
  })
  dragKey.value = dropIndex.value = null
}

// ---------- keyboard ----------
function onKey(event: KeyboardEvent) {
  if ((event.target as HTMLElement).closest('input, textarea, select, [role="dialog"]')) return
  const mod = event.ctrlKey || event.metaKey
  if (mod && event.key.toLowerCase() === 'z' && !event.shiftKey) { event.preventDefault(); undo() }
  else if (mod && (event.key.toLowerCase() === 'y' || (event.key.toLowerCase() === 'z' && event.shiftKey))) { event.preventDefault(); redo() }
  else if (mod && event.key.toLowerCase() === 'a' && items.value.length) { event.preventDefault(); selectBy('all') }
  else if ((event.key === 'Delete' || event.key === 'Backspace') && selected.value.size) { event.preventDefault(); remove() }
  else if (event.key === 'Escape') selected.value = new Set()
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))

// ---------- run ----------
const changed = computed(() => {
  if (!document.value) return false
  return past.value.length > 0 && !(items.value.length === pageCount.value && items.value.every((i, idx) => i.docId === document.value!.id && i.page === idx + 1 && !i.rotate))
})

function run() {
  if (!document.value) return
  const mainId = document.value.id
  const pages: OrganizePage[] = items.value.map((i) =>
    i.blank ? { blank: true, rotate: i.rotate } : { ...(i.docId !== mainId ? { document_id: i.docId! } : {}), page: i.page, rotate: i.rotate },
  )
  emit('run', { document_id: mainId, pages, output_name: outputName.value.trim() || null })
}

const sourceLabel = (docId: string | null) => {
  if (!docId || docId === document.value?.id) return ''
  return sources.value.get(docId)?.name ?? ''
}
</script>

<template>
  <ToolLayout
    :can-run="changed && items.length > 0"
    :busy="busy"
    :run-label="t('organize.run')"
    :hint="changed ? t('organize.summary', { n: items.length }, items.length) : t('organize.noChange')"
    @run="run"
  >
    <PickPrompt v-if="!document" @pick="picking = 'main'" />
    <div v-else class="space-y-3">
      <SelectedDocument :document="document" @change="picking = 'main'" />

      <!-- Toolbar -->
      <div class="card sticky top-[4.5rem] z-10 flex flex-wrap items-center gap-1 p-2">
        <AppButton variant="ghost" size="sm" icon-only :icon="Undo2" :label="`${t('organize.undo')} (Ctrl+Z)`" :disabled="!past.length" @click="undo" />
        <AppButton variant="ghost" size="sm" icon-only :icon="Redo2" :label="`${t('organize.redo')} (Ctrl+Y)`" :disabled="!future.length" @click="redo" />
        <span class="mx-1 h-5 w-px bg-line" />
        <AppButton variant="ghost" size="sm" icon-only :icon="RotateCcw" :label="t('pagesTool.left')" :disabled="!selected.size" @click="rotate(-90)" />
        <AppButton variant="ghost" size="sm" icon-only :icon="RotateCw" :label="t('pagesTool.right')" :disabled="!selected.size" @click="rotate(90)" />
        <AppButton variant="ghost" size="sm" icon-only :icon="Copy" :label="t('organize.duplicate')" :disabled="!selected.size" @click="duplicate()" />
        <AppButton variant="ghost" size="sm" icon-only :icon="Trash2" :label="`${t('common.delete')} (Suppr)`" :disabled="!selected.size || selected.size >= items.length" @click="remove()" />
        <AppButton variant="ghost" size="sm" icon-only :icon="ArrowLeftToLine" :label="t('organize.toStart')" :disabled="!selected.size" @click="moveSelection('start')" />
        <AppButton variant="ghost" size="sm" icon-only :icon="ArrowRightToLine" :label="t('organize.toEnd')" :disabled="!selected.size" @click="moveSelection('end')" />
        <span class="mx-1 h-5 w-px bg-line" />
        <AppButton variant="ghost" size="sm" :icon="FilePlus" @click="insertBlank">{{ t('organize.blank') }}</AppButton>
        <AppButton variant="ghost" size="sm" :icon="FileStack" @click="picking = 'import'">{{ t('organize.import') }}</AppButton>
        <div class="ml-auto flex items-center gap-2 text-xs text-ink-muted">
          <span v-if="selected.size" class="font-medium text-primary-700">{{ t('organize.selected', { n: selected.size }, selected.size) }}</span>
          <input v-model.number="thumbWidth" type="range" min="80" max="200" step="8" class="w-20 accent-primary-600" :aria-label="t('organize.zoom')" />
        </div>
      </div>

      <!-- Pages -->
      <div class="card p-4" @dragover.prevent @drop.prevent="onDrop">
        <ol class="flex flex-wrap gap-x-2 gap-y-4" :aria-label="t('pagesTool.pages')">
          <li
            v-for="(item, index) in items"
            :key="item.key"
            class="group relative flex flex-col items-center px-1.5"
            draggable="true"
            @dragstart="dragKey = item.key"
            @dragover="onDragOver($event, index)"
            @dragend="dragKey = dropIndex = null"
          >
            <span v-if="dropIndex === index && dragKey !== null" class="absolute -left-1 top-0 h-full w-1 rounded-full bg-primary-500" />
            <span v-if="dropIndex === index + 1 && index === items.length - 1 && dragKey !== null" class="absolute -right-1 top-0 h-full w-1 rounded-full bg-primary-500" />
            <button
              type="button"
              class="relative rounded-md p-1.5 transition"
              :class="[selected.has(item.key) ? 'bg-primary-50 ring-2 ring-primary-500' : 'hover:bg-canvas', dragKey === item.key && 'opacity-40']"
              :aria-pressed="selected.has(item.key)"
              :aria-label="`${t('viewer.page')} ${index + 1}`"
              @click="onTileClick($event, index)"
            >
              <div v-if="item.blank" class="grid place-items-center rounded-sm border border-dashed border-line-strong bg-white text-[11px] text-ink-subtle transition" :style="{ width: `${thumbWidth}px`, height: `${Math.round(thumbWidth * (item.rotate % 180 ? 0.707 : 1.414))}px` }">
                {{ t('organize.blankPage') }}
              </div>
              <PageThumb v-else :url="sources.get(item.docId!)!.file_url" :page="item.page" :rotation="item.rotate" :width="thumbWidth" />
              <span v-if="sourceLabel(item.docId)" class="absolute bottom-2.5 left-2.5 right-2.5 truncate rounded-sm bg-accent-500/90 px-1 py-0.5 text-[10px] font-medium text-white" :title="sourceLabel(item.docId)">{{ sourceLabel(item.docId) }}</span>
            </button>
            <!-- Tile actions -->
            <div class="absolute right-2.5 top-2.5 flex gap-0.5 opacity-0 transition group-focus-within:opacity-100 group-hover:opacity-100">
              <button type="button" class="grid size-6 place-items-center rounded bg-navy-900/80 text-white hover:bg-navy-900" :aria-label="t('pagesTool.right')" @click.stop="rotate(90, item.key)"><RotateCw :size="12" /></button>
              <button type="button" class="grid size-6 place-items-center rounded bg-navy-900/80 text-white hover:bg-navy-900" :aria-label="t('organize.duplicate')" @click.stop="duplicate(item.key)"><Copy :size="12" /></button>
              <button v-if="items.length > 1" type="button" class="grid size-6 place-items-center rounded bg-navy-900/80 text-white hover:bg-danger" :aria-label="t('common.delete')" @click.stop="remove(item.key)"><Trash2 :size="12" /></button>
            </div>
            <span class="mt-1 text-xs tabular-nums text-ink-subtle">
              {{ index + 1 }}<template v-if="!item.blank && (item.page !== index + 1 || sourceLabel(item.docId))"> <span class="text-ink-subtle/70">({{ t('organize.was', { n: item.page }) }})</span></template>
            </span>
          </li>
        </ol>
      </div>
      <p class="text-xs text-ink-subtle">{{ t('organize.tips') }}</p>
    </div>

    <template #options>
      <div>
        <p class="mb-2 text-[13px] font-medium">{{ t('pagesTool.select') }}</p>
        <div class="flex flex-wrap gap-1.5 text-[13px]">
          <button v-for="kind in ['all', 'odd', 'even', 'none'] as const" :key="kind" type="button" class="h-7 rounded-full bg-surface px-3 font-medium ring-1 ring-line hover:ring-primary-300 disabled:opacity-50" :disabled="!items.length" @click="selectBy(kind)">
            {{ t(`pagesTool.selection.${kind}`) }}
          </button>
        </div>
        <form class="mt-3 flex items-end gap-2" @submit.prevent="selectRange">
          <div class="flex-1"><AppInput v-model="rangeText" :label="t('organize.selectRange')" placeholder="1-3, 8" :disabled="!items.length" /></div>
          <AppButton type="submit" variant="secondary" :disabled="!rangeText.trim()">OK</AppButton>
        </form>
      </div>
      <AppButton variant="ghost" size="sm" :icon="RotateCcw" :disabled="!past.length" @click="reset">{{ t('organize.reset') }}</AppButton>
      <AppInput v-model="outputName" :label="`${t('runner.outputName')} (${t('common.optional')})`" :disabled="!document" />
    </template>
  </ToolLayout>

  <DocumentPicker :open="picking === 'main'" :drop="!document" @close="picking = null" @select="(docs) => (document = docs[0] ?? document)" />
  <DocumentPicker :open="picking === 'import'" :drop="!!document" multiple :title="t('organize.import')" @close="picking = null" @select="importDocuments" />
</template>
