<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import type { PDFDocumentProxy } from 'pdfjs-dist'
import {
  ArrowLeft, Calendar, ChevronDown, CircleDot, Copy, FileJson, FileQuestion, Link2, List, LoaderCircle, Lock,
  MousePointer2, Save, SquareCheck, TextCursorInput, Type,
} from 'lucide-vue-next'
import FormPage from '@/components/forms/FormPage.vue'
import NewFieldPanel from '@/components/forms/NewFieldPanel.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppMenu from '@/components/ui/AppMenu.vue'
import AppMenuItem from '@/components/ui/AppMenuItem.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { documentsApi, formsApi, processingApi } from '@/api'
import { toApiError } from '@/api/http'
import {
  buildFormPdf, DEFAULT_SIZES, duplicateNames, readFields, type DisplayRect, type ExistingField, type FieldValue,
  type NewField, type NewFieldKind,
} from '@/lib/pdfForms'
import { loadPdf } from '@/lib/pdfjs'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import type { DocumentItem } from '@/types'

/**
 * Forms editor: fill existing PDF form fields, create new ones (text, multi-line, checkbox, radio,
 * dropdown, date), add links, optionally flatten. The PDF is rebuilt in the browser with pdf-lib and
 * validated / normalised by the server.
 */
const props = defineProps<{ id: string }>()
const { t, te } = useI18n()
const route = useRoute()
const router = useRouter()
const ui = useUiStore()
const library = useLibraryStore()

const document = ref<DocumentItem | null>(null)
const pdf = shallowRef<PDFDocumentProxy | null>(null)
let bytes: ArrayBuffer | null = null
const pages = ref<{ width: number; height: number }[]>([])
const scale = ref(1)
const state = ref<'loading' | 'ready' | 'locked' | 'error'>('loading')
const scroller = ref<HTMLElement | null>(null)

const fields = ref<ExistingField[]>([])
const values = reactive<Record<string, FieldValue>>({})
const initialValues = ref('')
const newFields = ref<NewField[]>([])
const selectedId = ref<number | null>(null)
const tool = ref<'fill' | NewFieldKind>(route.query.mode === 'link' ? 'link' : 'fill')
const flatten = ref(false)
const saving = ref<string | null>(null)
let nextId = 1

const selected = computed(() => newFields.value.find((f) => f.id === selectedId.value) ?? null)
const changed = computed(() => state.value === 'ready' && (newFields.value.length > 0 || flatten.value || JSON.stringify(values) !== initialValues.value))

// ---------------------------------------------------------------- loading
async function open() {
  state.value = 'loading'
  newFields.value = []
  selectedId.value = null
  try {
    const doc = await documentsApi.get(props.id)
    if (doc.deleted_at || doc.kind !== 'pdf') {
      state.value = 'error'
      return
    }
    if (doc.pdf.encrypted) {
      state.value = 'locked'
      return
    }
    document.value = doc
    const fileBytes = await fetch(doc.file_url, { credentials: 'include' }).then((r) => r.arrayBuffer())
    bytes = fileBytes
    pdf.value = await loadPdf(doc.file_url)
    const sizes = []
    for (let i = 1; i <= pdf.value.numPages; i++) {
      const viewport = (await pdf.value.getPage(i)).getViewport({ scale: 1 })
      sizes.push({ width: viewport.width, height: viewport.height })
    }
    pages.value = sizes
    const read = await readFields(fileBytes.slice(0), pdf.value)
    fields.value = read.fields
    for (const key of Object.keys(values)) delete values[key]
    Object.assign(values, read.values)
    initialValues.value = JSON.stringify(values)
    state.value = 'ready'
    await nextTick()
    fitWidth()
  } catch (error) {
    state.value = /encrypt/i.test(String((error as Error)?.message)) ? 'locked' : 'error'
  }
}

function fitWidth() {
  const el = scroller.value
  if (!el || !pages.value.length) return
  scale.value = Math.max(0.5, Math.min(1.75, (el.clientWidth - 48) / Math.max(...pages.value.map((p) => p.width))))
}

// ---------------------------------------------------------------- new fields
const PREFIX: Record<NewFieldKind, string> = { text: 'texte', multiline: 'zone', checkbox: 'case', radio: 'choix', dropdown: 'liste', date: 'date', link: 'lien' }

function uniqueName(kind: NewFieldKind) {
  const taken = new Set([...fields.value.map((f) => f.name), ...newFields.value.map((f) => f.name)])
  let i = 1
  while (taken.has(`${PREFIX[kind]}_${i}`)) i++
  return `${PREFIX[kind]}_${i}`
}

function onDraw(page: number, rect: DisplayRect) {
  if (tool.value === 'fill') return
  const kind = tool.value
  const size = DEFAULT_SIZES[kind]
  const raw = rect.w < 6 && rect.h < 6 ? { x: rect.x, y: rect.y, w: size.w, h: size.h } : rect
  const r = { x: Math.round(raw.x), y: Math.round(raw.y), w: Math.round(raw.w), h: Math.round(raw.h) }
  // Radio options keep the group of the previously selected radio, so several clicks build one group.
  const group = kind === 'radio' && selected.value?.kind === 'radio' ? selected.value.name : null
  const field: NewField = {
    id: nextId++,
    kind,
    page,
    rect: r,
    name: group ?? uniqueName(kind),
    required: false,
    fontSize: 11,
    options: kind === 'dropdown' ? t('forms.defaultOptions') : '',
    defaultValue: '',
    radioValue: kind === 'radio' ? `option${newFields.value.filter((f) => f.kind === 'radio' && f.name === (group ?? '')).length + 1}` : '',
    url: kind === 'link' ? 'https://' : '',
    targetPage: null,
  }
  newFields.value.push(field)
  selectedId.value = field.id
}

function removeSelected() {
  if (!selected.value) return
  newFields.value = newFields.value.filter((f) => f.id !== selectedId.value)
  selectedId.value = null
}

// Move a new field by dragging it.
let dragging: { id: number; startX: number; startY: number; rect: DisplayRect } | null = null
function startDrag(e: PointerEvent, field: NewField) {
  if (tool.value !== 'fill' && tool.value !== field.kind) return
  e.stopPropagation()
  selectedId.value = field.id
  dragging = { id: field.id, startX: e.clientX, startY: e.clientY, rect: { ...field.rect } }
  ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)
}
function onDrag(e: PointerEvent) {
  if (!dragging) return
  const field = newFields.value.find((f) => f.id === dragging!.id)
  if (!field) return
  field.rect = { ...dragging.rect, x: dragging.rect.x + (e.clientX - dragging.startX) / scale.value, y: dragging.rect.y + (e.clientY - dragging.startY) / scale.value }
}
function endDrag() {
  dragging = null
}

// ---------------------------------------------------------------- saving & export
async function save(mode: 'replace' | 'copy') {
  if (!bytes || !pdf.value || !document.value) return
  const duplicates = duplicateNames(fields.value, newFields.value)
  if (duplicates.length) {
    ui.toast(t('forms.duplicateNames', { names: duplicates.join(', ') }), 'error')
    return
  }
  const badLink = newFields.value.find((f) => f.kind === 'link' && f.targetPage === null && !/^(https?:\/\/|mailto:)\S+\.\S+/.test(f.url))
  if (badLink) {
    selectedId.value = badLink.id
    ui.toast(t('forms.invalidUrl'), 'error')
    return
  }

  saving.value = t('editor.building')
  try {
    let built
    try {
      built = await buildFormPdf(bytes.slice(0), pdf.value, values, newFields.value, flatten.value)
    } catch (error) {
      throw new Error(/WinAnsi|cannot encode/i.test(String((error as Error).message)) ? t('forms.unsupportedChars') : t('forms.buildFailed'))
    }
    saving.value = t('upload.uploading')
    let task = await formsApi.save(document.value.id, built.bytes, mode, { fields: built.fields, links: built.links, flattened: flatten.value }, (p) => (saving.value = `${t('upload.uploading')} ${p}%`))
    saving.value = t('runner.stages.processing')
    while (task.status === 'pending' || task.status === 'processing') {
      await new Promise((r) => setTimeout(r, 900))
      task = await processingApi.get(task.id)
    }
    if (task.status !== 'completed') {
      const code = task.error_code
      throw new Error(code && te(`processingErrors.${code}`) ? t(`processingErrors.${code}`) : (task.error_message ?? t('common.genericError')))
    }
    library.documentsChanged()
    if (mode === 'replace') {
      flatten.value = false
      await open()
      ui.toast(t('editor.savedReplace'))
    } else {
      const copy = task.outputs[0]
      ui.toast(t('editor.savedCopy'), 'success', copy ? { label: t('editor.openCopy'), run: () => void router.push(`/forms/${copy.id}`) } : undefined)
    }
  } catch (error) {
    ui.toast(error instanceof Error && !('isAxiosError' in error) ? error.message : toApiError(error, t('common.genericError')).message, 'error')
  } finally {
    saving.value = null
  }
}

/** Downloads the form data (existing values + defaults of new fields) as JSON. */
function exportData() {
  const data: Record<string, FieldValue> = { ...values }
  for (const field of newFields.value) {
    if (field.kind !== 'link') data[field.name] = field.kind === 'checkbox' ? field.defaultValue === 'true' : field.defaultValue
  }
  const blob = new Blob([JSON.stringify({ document: document.value?.name, exported_at: new Date().toISOString(), fields: data }, null, 2)], { type: 'application/json' })
  const link = window.document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = `${(document.value?.name ?? 'form').replace(/\.pdf$/i, '')}.json`
  link.click()
  URL.revokeObjectURL(link.href)
}

function onKey(e: KeyboardEvent) {
  if ((e.target as HTMLElement).closest('input, textarea, select, [role="dialog"]')) return
  if ((e.key === 'Delete' || e.key === 'Backspace') && selected.value) {
    e.preventDefault()
    removeSelected()
  } else if (e.key === 'Escape') {
    tool.value = 'fill'
    selectedId.value = null
  }
}

onMounted(() => {
  void open()
  window.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))

const tools = [
  { id: 'fill' as const, icon: MousePointer2 },
  { id: 'text' as const, icon: Type },
  { id: 'multiline' as const, icon: TextCursorInput },
  { id: 'checkbox' as const, icon: SquareCheck },
  { id: 'radio' as const, icon: CircleDot },
  { id: 'dropdown' as const, icon: List },
  { id: 'date' as const, icon: Calendar },
  { id: 'link' as const, icon: Link2 },
]
const COLORS: Record<NewFieldKind, string> = {
  text: 'border-primary-500 bg-primary-500/10', multiline: 'border-primary-500 bg-primary-500/10', date: 'border-primary-500 bg-primary-500/10',
  checkbox: 'border-accent-500 bg-accent-500/10', radio: 'border-accent-500 bg-accent-500/10', dropdown: 'border-emerald-500 bg-emerald-500/10',
  link: 'border-orange-500 bg-orange-500/10',
}
const fieldsOnPage = (page: number) => fields.value.flatMap((f) => f.widgets.filter((w) => w.page === page).map((w) => ({ field: f, widget: w })))
const fontPx = (h: number) => `${Math.max(8, Math.min(14, h * scale.value * 0.6))}px`
</script>

<template>
  <div class="flex h-[calc(100dvh-4rem)] min-h-0 flex-col">
    <div v-if="state === 'error' || state === 'locked'" class="grid flex-1 place-items-center p-6">
      <EmptyState :icon="state === 'locked' ? Lock : FileQuestion" :title="state === 'locked' ? t('viewer.encrypted') : t('editor.cannotOpen')" :text="state === 'locked' ? t('editor.lockedHint') : t('editor.cannotOpenHint')">
        <AppButton :to="`/documents/${id}`" variant="secondary" :icon="ArrowLeft">{{ t('common.back') }}</AppButton>
      </EmptyState>
    </div>

    <template v-else>
      <header class="flex h-14 shrink-0 items-center gap-2 border-b border-line bg-surface px-2 sm:px-3">
        <AppButton :to="`/documents/${id}`" variant="ghost" size="sm" icon-only :icon="ArrowLeft" :label="t('common.back')" />
        <div class="min-w-0 flex-1">
          <h1 class="truncate text-[14px] font-semibold">{{ document?.name ?? t('common.loading') }}</h1>
          <p class="truncate text-xs text-ink-subtle">{{ t('forms.summary', { existing: fields.length, added: newFields.length }) }}</p>
        </div>
        <AppButton variant="ghost" size="sm" icon-only :icon="FileJson" :label="t('forms.exportData')" :disabled="state !== 'ready'" @click="exportData" />
        <div class="flex">
          <AppButton class="rounded-r-none" size="sm" :icon="saving ? LoaderCircle : Save" :class="saving && '[&_svg]:animate-spin'" :disabled="!changed || !!saving" @click="save('replace')">
            <span class="hidden sm:inline">{{ saving ?? t('editor.save') }}</span>
          </AppButton>
          <AppMenu :label="t('editor.saveOptions')" width="w-64">
            <template #trigger="{ toggle, open: menuOpen }">
              <AppButton class="rounded-l-none border-l border-primary-700 px-2" size="sm" icon-only :icon="ChevronDown" :label="t('editor.saveOptions')" :disabled="!changed || !!saving" aria-haspopup="menu" :aria-expanded="menuOpen" @click="toggle" />
            </template>
            <AppMenuItem :icon="Save" @select="save('replace')"><span><span class="block font-medium">{{ t('editor.save') }}</span><span class="block text-xs text-ink-muted">{{ t('editor.saveReplaceHint') }}</span></span></AppMenuItem>
            <AppMenuItem :icon="Copy" @select="save('copy')"><span><span class="block font-medium">{{ t('editor.saveCopy') }}</span><span class="block text-xs text-ink-muted">{{ t('editor.saveCopyHint') }}</span></span></AppMenuItem>
          </AppMenu>
        </div>
      </header>

      <div class="flex min-h-0 flex-1 flex-col lg:flex-row">
        <nav class="flex shrink-0 gap-1 overflow-x-auto border-b border-line bg-surface p-1.5 lg:flex-col lg:border-b-0 lg:border-r" :aria-label="t('forms.tools')">
          <button
            v-for="item in tools"
            :key="item.id"
            type="button"
            class="grid size-9 shrink-0 place-items-center rounded-md transition"
            :class="tool === item.id ? 'bg-primary-600 text-white shadow-sm' : 'text-ink-muted hover:bg-canvas hover:text-ink'"
            :aria-pressed="tool === item.id"
            :aria-label="t(`forms.tool.${item.id}`)"
            :title="t(`forms.tool.${item.id}`)"
            @click="tool = item.id"
          >
            <component :is="item.icon" :size="17" />
          </button>
        </nav>

        <div ref="scroller" class="relative min-h-0 min-w-0 flex-1 overflow-auto bg-[#e9edf4]" @pointermove="onDrag" @pointerup="endDrag">
          <div v-if="state === 'loading'" class="absolute inset-0 grid place-items-center"><LoaderCircle :size="28" class="animate-spin text-primary-500" /></div>
          <div v-else-if="pdf" class="flex min-w-max flex-col items-center gap-6 p-6">
            <FormPage v-for="(page, index) in pages" :key="`${document?.file_url}-${index}`" :pdf="pdf" :index="index" :width="page.width" :height="page.height" :scale="scale" :drawing="tool !== 'fill'" @draw="onDraw(index, $event)">
              <!-- Existing fields -->
              <template v-for="{ field, widget } in fieldsOnPage(index)" :key="`${field.name}-${widget.rect.x}-${widget.rect.y}`">
                <div class="absolute" :class="tool !== 'fill' && 'pointer-events-none opacity-60'" :style="{ left: `${widget.rect.x * scale}px`, top: `${widget.rect.y * scale}px`, width: `${widget.rect.w * scale}px`, height: `${widget.rect.h * scale}px` }">
                  <textarea v-if="field.kind === 'multiline'" v-model="values[field.name] as string" class="size-full resize-none rounded-[2px] border border-primary-300 bg-primary-50/50 px-1 text-ink outline-none focus:border-primary-500 focus:bg-white" :style="{ fontSize: fontPx(14) }" :readonly="field.readOnly" :required="field.required" :aria-label="field.name" />
                  <input v-else-if="field.kind === 'text'" v-model="values[field.name] as string" class="size-full rounded-[2px] border border-primary-300 bg-primary-50/50 px-1 text-ink outline-none focus:border-primary-500 focus:bg-white" :style="{ fontSize: fontPx(widget.rect.h) }" :readonly="field.readOnly" :required="field.required" :aria-label="field.name" />
                  <input v-else-if="field.kind === 'checkbox'" v-model="values[field.name] as boolean" type="checkbox" class="size-full accent-primary-600" :disabled="field.readOnly" :aria-label="field.name" />
                  <input v-else-if="field.kind === 'radio'" v-model="values[field.name] as string" type="radio" :name="field.name" :value="widget.option" class="size-full accent-primary-600" :disabled="field.readOnly" :aria-label="`${field.name} ${widget.option}`" />
                  <select v-else-if="field.kind === 'dropdown'" v-model="values[field.name] as string" class="size-full rounded-[2px] border border-primary-300 bg-primary-50/50 px-1 outline-none" :style="{ fontSize: fontPx(widget.rect.h) }" :disabled="field.readOnly" :aria-label="field.name">
                    <option value="">—</option>
                    <option v-for="o in field.options" :key="o" :value="o">{{ o }}</option>
                  </select>
                  <select v-else-if="field.kind === 'list'" v-model="values[field.name] as string[]" multiple class="size-full rounded-[2px] border border-primary-300 bg-primary-50/50 outline-none" :disabled="field.readOnly" :aria-label="field.name">
                    <option v-for="o in field.options" :key="o" :value="o">{{ o }}</option>
                  </select>
                  <div v-else class="size-full rounded-[2px] border border-dashed border-ink-subtle/50" :title="t('forms.unsupportedField')" />
                </div>
              </template>
              <!-- New fields -->
              <button
                v-for="field in newFields.filter((f) => f.page === index)"
                :key="field.id"
                type="button"
                class="absolute flex items-start overflow-hidden border-2 border-dashed text-left"
                :class="[COLORS[field.kind], selectedId === field.id && 'border-solid ring-2 ring-primary-300']"
                :style="{ left: `${field.rect.x * scale}px`, top: `${field.rect.y * scale}px`, width: `${field.rect.w * scale}px`, height: `${field.rect.h * scale}px`, cursor: 'move' }"
                :aria-label="field.name"
                @pointerdown="startDrag($event, field)"
              >
                <span v-if="field.rect.w * scale > 40" class="truncate bg-white/80 px-0.5 text-[10px] font-medium text-ink-muted">{{ field.kind === 'link' ? (field.targetPage !== null ? `→ p. ${field.targetPage + 1}` : field.url) : field.name }}</span>
              </button>
            </FormPage>
          </div>
        </div>

        <!-- Side panel -->
        <aside class="w-full shrink-0 space-y-4 overflow-y-auto border-l border-line bg-surface p-4 text-[13px] max-lg:max-h-72 max-lg:border-l-0 max-lg:border-t lg:w-72">
          <NewFieldPanel v-if="selected" :key="selected.id" :field="selected" :page-count="pages.length" @remove="removeSelected" />

          <template v-if="!selected">
            <p class="text-xs font-semibold uppercase tracking-[0.08em] text-ink-subtle">{{ t('forms.title') }}</p>
            <p class="text-ink-muted">{{ t(`forms.hint.${tool}`) }}</p>
            <div v-if="fields.length" class="space-y-1">
              <p class="font-medium">{{ t('forms.existingFields', { n: fields.length }, fields.length) }}</p>
              <ul class="max-h-48 space-y-0.5 overflow-y-auto text-xs text-ink-muted">
                <li v-for="field in fields" :key="field.name" class="flex justify-between gap-2"><span class="truncate">{{ field.name }}<span v-if="field.required" class="text-danger"> *</span></span><span class="shrink-0">{{ t(`forms.kind.${field.kind}`) }}</span></li>
              </ul>
            </div>
            <p v-else class="rounded-md bg-canvas p-3 text-xs text-ink-muted">{{ t('forms.noFields') }}</p>
          </template>

          <label class="flex items-start gap-2 border-t border-line pt-4">
            <input v-model="flatten" type="checkbox" class="mt-0.5 size-4 accent-primary-600" />
            <span><span class="block font-medium">{{ t('forms.flatten') }}</span><span class="block text-xs text-ink-muted">{{ t('forms.flattenHint') }}</span></span>
          </label>
        </aside>
      </div>
    </template>
  </div>
</template>
