<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RotateCcw, RotateCw, Trash2 } from 'lucide-vue-next'
import { useToolDocument } from '@/composables/useToolDocument'
import { formatPageRange, parsePageRange } from '@/lib/pageRange'
import AppInput from '@/components/ui/AppInput.vue'
import DocumentPicker from './DocumentPicker.vue'
import PageThumb from './PageThumb.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import ToolLayout from './ToolLayout.vue'

/**
 * Rotate, delete or extract pages: pick a document, select pages visually or by typing a range.
 */
const props = defineProps<{ tool: 'rotate-pages' | 'delete-pages' | 'extract-pages'; initialDocumentId?: string; busy?: boolean }>()
const emit = defineEmits<{ run: [payload: Record<string, unknown>] }>()
const { t } = useI18n()

const { document, pageCount, loadError } = useToolDocument(props.initialDocumentId)
const picking = ref(false)
const selected = ref<number[]>([]) // in selection order for "extract", sorted otherwise
const rangeText = ref('')
const angle = ref<90 | 180 | 270>(90)
const outputName = ref('')

watch(document, () => {
  selected.value = []
  rangeText.value = ''
})

const ordered = computed(() => (props.tool === 'extract-pages' ? selected.value : [...selected.value].sort((a, b) => a - b)))

// Keep the text field and the visual selection in sync.
let typing = false
watch(ordered, (pages) => {
  if (!typing) rangeText.value = formatPageRange(pages)
})
const rangeError = computed(() => {
  if (!rangeText.value.trim() || !pageCount.value) return ''
  return parsePageRange(rangeText.value, pageCount.value) ? '' : t('pagesTool.invalidRange', { n: pageCount.value })
})
function onRangeInput(value: string) {
  rangeText.value = value
  const pages = parsePageRange(value, pageCount.value)
  if (pages) {
    typing = true
    selected.value = [...new Set(pages)]
    void Promise.resolve().then(() => (typing = false))
  } else if (!value.trim()) selected.value = []
}

function toggle(page: number) {
  selected.value = selected.value.includes(page) ? selected.value.filter((p) => p !== page) : [...selected.value, page]
}

function select(kind: 'all' | 'none' | 'odd' | 'even' | 'invert') {
  const all = Array.from({ length: pageCount.value }, (_, i) => i + 1)
  selected.value = {
    all,
    none: [],
    odd: all.filter((p) => p % 2 === 1),
    even: all.filter((p) => p % 2 === 0),
    invert: all.filter((p) => !selected.value.includes(p)),
  }[kind]
}

/** Rotation applies to the selection, or to every page when nothing is selected. */
function previewRotation(page: number) {
  if (props.tool !== 'rotate-pages') return 0
  return !selected.value.length || selected.value.includes(page) ? angle.value : 0
}

const canRun = computed(() => {
  if (!document.value || !pageCount.value || rangeError.value) return false
  if (props.tool === 'rotate-pages') return true
  if (!selected.value.length) return false
  return props.tool !== 'delete-pages' || selected.value.length < pageCount.value
})

const hint = computed(() => {
  if (!document.value) return ''
  if (props.tool === 'rotate-pages') return selected.value.length ? t('pagesTool.rotateSelected', { n: selected.value.length }, selected.value.length) : t('pagesTool.rotateAll')
  if (props.tool === 'delete-pages') {
    if (selected.value.length && selected.value.length >= pageCount.value) return t('pagesTool.cannotDeleteAll')
    return t('pagesTool.deleteSummary', { n: selected.value.length, left: pageCount.value - selected.value.length })
  }
  return t('pagesTool.extractSummary', { n: selected.value.length }, selected.value.length)
})

function run() {
  if (!document.value) return
  const payload: Record<string, unknown> = { document_id: document.value.id }
  if (props.tool === 'rotate-pages') {
    payload.angle = angle.value
    if (selected.value.length) payload.pages = formatPageRange(ordered.value)
  } else {
    payload.pages = formatPageRange(ordered.value)
  }
  if (props.tool === 'extract-pages' && outputName.value.trim()) payload.output_name = outputName.value.trim()
  emit('run', payload)
}
</script>

<template>
  <ToolLayout :can-run="canRun" :busy="busy" :hint="hint" :run-label="t(`pagesTool.run.${tool}`)" @run="run">
    <PickPrompt v-if="!document" @pick="picking = true" />
    <div v-else class="space-y-4">
      <SelectedDocument :document="document" @change="picking = true" />
      <p v-if="loadError" class="rounded-md bg-danger-50 px-3 py-2 text-[13px] text-red-700">{{ t('viewer.failed') }}</p>

      <div class="flex flex-wrap items-center gap-1.5 text-[13px]">
        <span class="mr-1 text-ink-muted">{{ t('pagesTool.select') }}</span>
        <button v-for="kind in ['all', 'odd', 'even', 'invert', 'none'] as const" :key="kind" type="button" class="h-7 rounded-full bg-surface px-3 font-medium ring-1 ring-line hover:ring-primary-300" @click="select(kind)">
          {{ t(`pagesTool.selection.${kind}`) }}
        </button>
      </div>

      <div class="card p-4">
        <ul class="grid grid-cols-[repeat(auto-fill,minmax(124px,1fr))] gap-4" :aria-label="t('pagesTool.pages')">
          <li v-for="page in pageCount" :key="page" class="flex flex-col items-center">
            <button
              type="button"
              class="group relative rounded-md p-1.5 transition"
              :class="selected.includes(page) ? (tool === 'delete-pages' ? 'bg-danger-50 ring-2 ring-danger' : 'bg-primary-50 ring-2 ring-primary-500') : 'hover:bg-canvas'"
              :aria-pressed="selected.includes(page)"
              :aria-label="`${t('viewer.page')} ${page}`"
              @click="toggle(page)"
            >
              <PageThumb :url="document.file_url" :page="page" :rotation="previewRotation(page)" :width="104" :class="tool === 'delete-pages' && selected.includes(page) && 'opacity-40'" />
              <span v-if="tool === 'delete-pages' && selected.includes(page)" class="absolute inset-0 grid place-items-center text-danger"><Trash2 :size="26" /></span>
              <span v-if="tool === 'extract-pages' && selected.includes(page)" class="absolute right-0 top-0 grid size-6 place-items-center rounded-full bg-primary-600 text-[11px] font-bold text-white">{{ selected.indexOf(page) + 1 }}</span>
            </button>
            <span class="mt-1 text-xs tabular-nums text-ink-subtle">{{ page }}</span>
          </li>
        </ul>
      </div>
    </div>

    <template #options>
      <div v-if="tool === 'rotate-pages'">
        <p class="mb-2 text-[13px] font-medium">{{ t('pagesTool.angle') }}</p>
        <div class="grid grid-cols-3 gap-2">
          <button
            v-for="option in [{ value: 270, icon: RotateCcw, label: t('pagesTool.left') }, { value: 180, icon: RotateCw, label: '180°' }, { value: 90, icon: RotateCw, label: t('pagesTool.right') }] as const"
            :key="option.value"
            type="button"
            class="flex flex-col items-center gap-1 rounded-md border px-2 py-2.5 text-xs font-medium transition"
            :class="angle === option.value ? 'border-primary-500 bg-primary-50 text-primary-700' : 'border-line hover:border-line-strong'"
            :aria-pressed="angle === option.value"
            @click="angle = option.value"
          >
            <component :is="option.icon" :size="18" />
            {{ option.label }}
          </button>
        </div>
      </div>
      <AppInput
        :model-value="rangeText"
        :label="t('pagesTool.range')"
        :placeholder="t('pagesTool.rangePlaceholder')"
        :hint="tool === 'rotate-pages' ? t('pagesTool.rangeHintRotate') : t('pagesTool.rangeHint')"
        :error="rangeError"
        :disabled="!document"
        @update:model-value="onRangeInput"
      />
      <AppInput v-if="tool === 'extract-pages'" v-model="outputName" :label="`${t('runner.outputName')} (${t('common.optional')})`" :disabled="!document" />
    </template>
  </ToolLayout>

  <DocumentPicker :open="picking" @close="picking = false" @select="(docs) => (document = docs[0] ?? document)" />
</template>
