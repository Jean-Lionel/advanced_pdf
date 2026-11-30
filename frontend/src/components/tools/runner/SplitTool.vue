<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Plus, Scissors, X } from 'lucide-vue-next'
import AppInput from '@/components/ui/AppInput.vue'
import { useToolDocument } from '@/composables/useToolDocument'
import { formatPageRange, parsePageRange } from '@/lib/pageRange'
import DocumentPicker from './DocumentPicker.vue'
import PageThumb from './PageThumb.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import ToolLayout from './ToolLayout.vue'

type Mode = 'every_page' | 'every_n' | 'ranges' | 'after' | 'size'

const props = defineProps<{ initialDocumentId?: string; busy?: boolean }>()
const emit = defineEmits<{ run: [payload: Record<string, unknown>] }>()
const { t } = useI18n()

const { document, pageCount } = useToolDocument(props.initialDocumentId)
const picking = ref(false)
const mode = ref<Mode>('after')
const n = ref(2)
const ranges = ref<string[]>(['1-3'])
const splitPoints = ref<number[]>([])
const maxSizeMb = ref(5)

watch(document, () => (splitPoints.value = []))

const afterText = computed(() => formatPageRange([...splitPoints.value].sort((a, b) => a - b)))

function toggleSplit(page: number) {
  splitPoints.value = splitPoints.value.includes(page) ? splitPoints.value.filter((p) => p !== page) : [...splitPoints.value, page]
}

function onAfterInput(value: string) {
  const pages = parsePageRange(value, pageCount.value)
  splitPoints.value = pages ? [...new Set(pages.filter((p) => p < pageCount.value))] : value.trim() ? splitPoints.value : []
}

const rangeErrors = computed(() => ranges.value.map((r) => (r.trim() && !parsePageRange(r, pageCount.value) ? t('pagesTool.invalidRange', { n: pageCount.value }) : '')))

/** Resulting files as page lists (null when not predictable, i.e. split by size). */
const groups = computed<number[][] | null>(() => {
  const count = pageCount.value
  if (!count) return []
  const all = Array.from({ length: count }, (_, i) => i + 1)
  switch (mode.value) {
    case 'every_page':
      return all.map((p) => [p])
    case 'every_n': {
      const size = Math.max(1, n.value || 1)
      const out: number[][] = []
      for (let i = 0; i < count; i += size) out.push(all.slice(i, i + size))
      return out
    }
    case 'ranges':
      return ranges.value.map((r) => parsePageRange(r, count)).filter((g): g is number[] => !!g)
    case 'after': {
      const points = [...new Set(splitPoints.value)].filter((p) => p < count).sort((a, b) => a - b)
      const out: number[][] = []
      let start = 1
      for (const end of [...points, count]) {
        out.push(all.slice(start - 1, end))
        start = end + 1
      }
      return out
    }
    default:
      return null
  }
})

/** Group index of each page, for colouring the page grid. */
const groupOf = computed(() => {
  const map = new Map<number, number>()
  groups.value?.forEach((group, i) => group.forEach((p) => map.has(p) || map.set(p, i)))
  return map
})
const tints = ['ring-primary-400 bg-primary-50', 'ring-accent-500 bg-accent-50', 'ring-emerald-400 bg-emerald-50', 'ring-amber-400 bg-amber-50']

const canRun = computed(() => {
  if (!document.value || !pageCount.value) return false
  if (mode.value === 'ranges') return ranges.value.some((r) => r.trim()) && rangeErrors.value.every((e) => !e)
  if (mode.value === 'after') return splitPoints.value.length > 0
  if (mode.value === 'size') return maxSizeMb.value >= 0.1
  return pageCount.value > 1
})

function run() {
  if (!document.value) return
  const payload: Record<string, unknown> = { document_id: document.value.id, mode: mode.value }
  if (mode.value === 'every_n') payload.n = n.value
  if (mode.value === 'ranges') payload.ranges = ranges.value.filter((r) => r.trim())
  if (mode.value === 'after') payload.after = afterText.value
  if (mode.value === 'size') payload.max_size_mb = maxSizeMb.value
  emit('run', payload)
}
</script>

<template>
  <ToolLayout
    :can-run="canRun"
    :busy="busy"
    :run-label="t('split.run')"
    :hint="groups ? t('split.result', { n: groups.length }, groups.length) : t('split.sizeHint')"
    @run="run"
  >
    <PickPrompt v-if="!document" @pick="picking = true" />
    <div v-else class="space-y-4">
      <SelectedDocument :document="document" @change="picking = true" />

      <div v-if="groups && groups.length" class="flex flex-wrap gap-1.5">
        <span v-for="(group, i) in groups.slice(0, 30)" :key="i" class="rounded-full px-2.5 py-1 text-xs font-medium ring-1" :class="tints[i % tints.length]">
          {{ t('split.file', { n: i + 1 }) }} · {{ formatPageRange(group) }}
        </span>
        <span v-if="groups.length > 30" class="px-1 py-1 text-xs text-ink-subtle">+{{ groups.length - 30 }}</span>
      </div>

      <div class="card p-4">
        <p v-if="mode === 'after'" class="mb-3 flex items-center gap-1.5 text-[13px] text-ink-muted"><Scissors :size="14" />{{ t('split.clickToSplit') }}</p>
        <ul class="flex flex-wrap items-start gap-y-4">
          <li v-for="page in pageCount" :key="page" class="flex items-start">
            <div class="flex flex-col items-center">
              <div class="rounded-md p-1.5 ring-2" :class="groupOf.has(page) ? tints[groupOf.get(page)! % tints.length] : 'ring-transparent opacity-50'">
                <PageThumb :url="document.file_url" :page="page" :width="96" />
              </div>
              <span class="mt-1 text-xs tabular-nums text-ink-subtle">{{ page }}</span>
            </div>
            <button
              v-if="mode === 'after' && page < pageCount"
              type="button"
              class="mx-1 mt-10 grid size-7 place-items-center rounded-full transition"
              :class="splitPoints.includes(page) ? 'bg-primary-600 text-white' : 'text-ink-subtle hover:bg-primary-50 hover:text-primary-600'"
              :aria-pressed="splitPoints.includes(page)"
              :aria-label="t('split.splitAfter', { n: page })"
              @click="toggleSplit(page)"
            >
              <Scissors :size="14" />
            </button>
            <span v-else class="w-3" />
          </li>
        </ul>
      </div>
    </div>

    <template #options>
      <fieldset>
        <legend class="mb-2 text-[13px] font-medium">{{ t('split.mode') }}</legend>
        <div class="space-y-1.5">
          <label
            v-for="value in ['after', 'ranges', 'every_page', 'every_n', 'size'] as const"
            :key="value"
            class="flex cursor-pointer items-start gap-2.5 rounded-md border px-3 py-2.5 transition"
            :class="mode === value ? 'border-primary-500 bg-primary-50/60' : 'border-line hover:border-line-strong'"
          >
            <input v-model="mode" type="radio" name="split-mode" :value="value" class="mt-0.5 accent-primary-600" />
            <span>
              <span class="block text-[13px] font-semibold">{{ t(`split.modes.${value}.name`) }}</span>
              <span class="block text-xs text-ink-muted">{{ t(`split.modes.${value}.desc`) }}</span>
            </span>
          </label>
        </div>
      </fieldset>

      <AppInput v-if="mode === 'after'" :model-value="afterText" :label="t('split.afterPages')" :placeholder="'3, 7'" :disabled="!document" @update:model-value="onAfterInput" />

      <label v-if="mode === 'every_n'" class="block space-y-1.5 text-[13px] font-medium">
        <span>{{ t('split.pagesPerFile') }}</span>
        <input v-model.number="n" type="number" min="1" :max="pageCount || undefined" class="field" />
      </label>

      <div v-if="mode === 'ranges'" class="space-y-2">
        <p class="text-[13px] font-medium">{{ t('split.ranges') }}</p>
        <div v-for="(_, i) in ranges" :key="i" class="flex items-start gap-2">
          <div class="flex-1"><AppInput v-model="ranges[i]" :placeholder="'1-5'" :error="rangeErrors[i]" :disabled="!document" /></div>
          <button v-if="ranges.length > 1" type="button" class="mt-2 grid size-7 place-items-center rounded-md text-ink-subtle hover:bg-ink/5 hover:text-ink" :aria-label="t('common.delete')" @click="ranges.splice(i, 1)"><X :size="15" /></button>
        </div>
        <button type="button" class="inline-flex items-center gap-1.5 text-[13px] font-medium text-primary-600 hover:text-primary-700" @click="ranges.push('')"><Plus :size="14" />{{ t('split.addRange') }}</button>
      </div>

      <label v-if="mode === 'size'" class="block space-y-1.5 text-[13px] font-medium">
        <span>{{ t('split.maxSize') }}</span>
        <input v-model.number="maxSizeMb" type="number" min="0.1" step="0.5" class="field" />
        <span class="block text-xs font-normal text-ink-subtle">{{ t('split.sizeHint') }}</span>
      </label>
    </template>
  </ToolLayout>

  <DocumentPicker :open="picking" @close="picking = false" @select="(docs) => (document = docs[0] ?? document)" />
</template>
