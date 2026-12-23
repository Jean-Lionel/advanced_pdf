<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ArrowDown, ArrowUp, GripVertical, Plus, RotateCw, X } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import { documentsApi } from '@/api'
import { useFormat } from '@/composables/useFormat'
import { parsePageRange } from '@/lib/pageRange'
import { loadPdf } from '@/lib/pdfjs'
import type { DocumentItem } from '@/types'
import DocumentPicker from './DocumentPicker.vue'
import PageThumb from './PageThumb.vue'
import PickPrompt from './PickPrompt.vue'
import ToolLayout from './ToolLayout.vue'

interface Entry {
  key: number
  document: DocumentItem
  pages: string
  rotate: number
}

const props = defineProps<{ initialDocumentId?: string; busy?: boolean }>()
const emit = defineEmits<{ run: [payload: Record<string, unknown>] }>()
const { t } = useI18n()
const { bytes } = useFormat()

let nextKey = 1
const entries = ref<Entry[]>([])
const picking = ref(false)
const withCover = ref(false)
const coverTitle = ref('')
const outputName = ref('')
const dragIndex = ref<number | null>(null)
const overIndex = ref<number | null>(null)

function add(documents: DocumentItem[]) {
  for (const document of documents) {
    const entry = { key: nextKey++, document: { ...document }, pages: '', rotate: 0 }
    entries.value.push(entry)
    // Fresh uploads may not be analysed yet: read the page count in the browser.
    if (document.kind === 'pdf' && !document.page_count) {
      loadPdf(document.file_url).then((pdf) => {
        const target = entries.value.find((e) => e.key === entry.key)
        if (target) target.document.page_count = pdf.numPages
      }, () => undefined)
    }
  }
}

if (props.initialDocumentId) {
  Promise.all(props.initialDocumentId.split(',').map((id) => documentsApi.get(id))).then((docs) => add(docs.filter((doc) => !doc.deleted_at)), () => undefined)
}

function pageCount(entry: Entry) {
  return entry.document.kind === 'image' ? 1 : (entry.document.page_count ?? 0)
}

function pagesError(entry: Entry) {
  if (!entry.pages.trim() || !pageCount(entry)) return ''
  return parsePageRange(entry.pages, pageCount(entry)) ? '' : t('pagesTool.invalidRange', { n: pageCount(entry) })
}

function move(from: number, to: number) {
  if (to < 0 || to >= entries.value.length || from === to) return
  const [item] = entries.value.splice(from, 1)
  entries.value.splice(to, 0, item!)
}

function onDrop(index: number) {
  if (dragIndex.value !== null) move(dragIndex.value, index)
  dragIndex.value = overIndex.value = null
}

const totalPages = computed(() =>
  entries.value.reduce((sum, e) => sum + (e.pages.trim() ? (parsePageRange(e.pages, pageCount(e))?.length ?? 0) : pageCount(e)), 0) + (withCover.value && coverTitle.value.trim() ? 1 : 0),
)
const canRun = computed(() => entries.value.length >= 2 && entries.value.every((e) => !pagesError(e)))

function run() {
  emit('run', {
    files: entries.value.map((e) => ({ document_id: e.document.id, pages: e.pages.trim() || null, rotate: e.rotate })),
    cover_title: withCover.value && coverTitle.value.trim() ? coverTitle.value.trim() : null,
    output_name: outputName.value.trim() || null,
  })
}
</script>

<template>
  <ToolLayout
    :can-run="canRun"
    :busy="busy"
    :run-label="t('merge.run')"
    :hint="entries.length < 2 ? t('merge.needTwo') : t('merge.summary', { files: entries.length, pages: totalPages })"
    @run="run"
  >
    <PickPrompt v-if="!entries.length" multiple :text="t('merge.pickHint')" @pick="picking = true" />
    <div v-else class="space-y-3">
      <ol class="space-y-2" :aria-label="t('merge.order')">
        <li
          v-for="(entry, index) in entries"
          :key="entry.key"
          class="card flex flex-col gap-3 p-3 transition sm:flex-row sm:items-center"
          :class="[overIndex === index && dragIndex !== index && 'ring-2 ring-primary-400', dragIndex === index && 'opacity-50']"
          draggable="true"
          @dragstart="dragIndex = index"
          @dragover.prevent="overIndex = index"
          @dragleave="overIndex = null"
          @drop.prevent="onDrop(index)"
          @dragend="dragIndex = overIndex = null"
        >
          <div class="flex items-center gap-3">
            <GripVertical :size="16" class="hidden shrink-0 cursor-grab text-ink-subtle sm:block" aria-hidden="true" />
            <span class="grid size-6 shrink-0 place-items-center rounded-full bg-navy-900 text-[11px] font-bold text-white">{{ index + 1 }}</span>
            <PageThumb v-if="entry.document.kind === 'pdf'" :url="entry.document.file_url" :page="1" :rotation="entry.rotate" :width="44" />
            <img v-else :src="entry.document.thumbnail_url ?? entry.document.file_url" alt="" class="h-14 w-11 rounded-sm object-cover shadow-sm transition" :style="{ transform: `rotate(${entry.rotate}deg)` }" />
          </div>
          <div class="min-w-0 flex-1">
            <p class="truncate text-[13px] font-semibold" :title="entry.document.name">{{ entry.document.name }}</p>
            <p class="text-xs text-ink-subtle">{{ bytes(entry.document.size_bytes) }} · {{ t('common.pages', { n: pageCount(entry) }, pageCount(entry)) }}</p>
          </div>
          <div class="w-full sm:w-36">
            <AppInput v-model="entry.pages" :placeholder="t('merge.allPages')" :error="pagesError(entry)" :aria-label="t('pagesTool.range')" />
          </div>
          <div class="flex items-center gap-0.5 self-end sm:self-auto">
            <AppButton variant="ghost" size="sm" icon-only :icon="RotateCw" :label="`${t('pagesTool.right')} (${entry.rotate}°)`" @click="entry.rotate = (entry.rotate + 90) % 360" />
            <AppButton variant="ghost" size="sm" icon-only :icon="ArrowUp" :label="t('merge.up')" :disabled="index === 0" @click="move(index, index - 1)" />
            <AppButton variant="ghost" size="sm" icon-only :icon="ArrowDown" :label="t('merge.down')" :disabled="index === entries.length - 1" @click="move(index, index + 1)" />
            <AppButton variant="ghost" size="sm" icon-only :icon="X" :label="t('common.delete')" @click="entries.splice(index, 1)" />
          </div>
        </li>
      </ol>
      <AppButton variant="secondary" :icon="Plus" @click="picking = true">{{ t('merge.addFiles') }}</AppButton>
    </div>

    <template #options>
      <div class="space-y-3">
        <label class="flex items-center gap-2.5 text-[13px] font-medium">
          <input v-model="withCover" type="checkbox" class="size-4 accent-primary-600" />
          {{ t('merge.cover') }}
        </label>
        <AppInput v-if="withCover" v-model="coverTitle" :label="t('merge.coverTitle')" :placeholder="t('merge.coverPlaceholder')" />
      </div>
      <AppInput v-model="outputName" :label="`${t('runner.outputName')} (${t('common.optional')})`" :placeholder="entries[0] ? t('merge.defaultName', { name: entries[0].document.name.replace(/\.[^.]+$/, '') }) : ''" />
      <p class="text-xs text-ink-subtle">{{ t('merge.tip') }}</p>
    </template>
  </ToolLayout>

  <DocumentPicker :open="picking" multiple :kinds="['pdf', 'image']" @close="picking = false" @select="add" />
</template>
