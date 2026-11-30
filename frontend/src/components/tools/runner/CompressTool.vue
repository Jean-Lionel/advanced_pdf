<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Info } from 'lucide-vue-next'
import { useFormat } from '@/composables/useFormat'
import { useToolDocument } from '@/composables/useToolDocument'
import DocumentPicker from './DocumentPicker.vue'
import PageThumb from './PageThumb.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import ToolLayout from './ToolLayout.vue'

type Level = 'low' | 'recommended' | 'strong' | 'custom'

const props = defineProps<{ initialDocumentId?: string; busy?: boolean }>()
const emit = defineEmits<{ run: [payload: Record<string, unknown>] }>()
const { t } = useI18n()
const { bytes } = useFormat()

const { document, pageCount } = useToolDocument(props.initialDocumentId)
const picking = ref(false)
const level = ref<Level>('recommended')
const dpi = ref(150)
const quality = ref(70)
const grayscale = ref(false)
const stripMetadata = ref(false)

const levels: { value: Level; dpi: string }[] = [
  { value: 'low', dpi: '300 dpi' },
  { value: 'recommended', dpi: '150 dpi' },
  { value: 'strong', dpi: '72 dpi' },
  { value: 'custom', dpi: '' },
]

const canRun = computed(() => !!document.value && pageCount.value > 0)

function run() {
  if (!document.value) return
  const payload: Record<string, unknown> = { document_id: document.value.id, level: level.value, grayscale: grayscale.value, strip_metadata: stripMetadata.value }
  if (level.value === 'custom') Object.assign(payload, { dpi: dpi.value, quality: quality.value })
  emit('run', payload)
}
</script>

<template>
  <ToolLayout :can-run="canRun" :busy="busy" :run-label="t('compress.run')" :hint="t('compress.lossy')" @run="run">
    <PickPrompt v-if="!document" @pick="picking = true" />
    <div v-else class="space-y-4">
      <SelectedDocument :document="document" @change="picking = true" />
      <div class="card flex flex-col items-center gap-4 p-6 sm:flex-row sm:items-start">
        <PageThumb :url="document.file_url" :page="1" :width="150" />
        <dl class="grid flex-1 grid-cols-2 gap-4 text-[13px]">
          <div><dt class="text-ink-muted">{{ t('compress.currentSize') }}</dt><dd class="mt-0.5 text-xl font-semibold tabular-nums">{{ bytes(document.size_bytes) }}</dd></div>
          <div><dt class="text-ink-muted">{{ t('documents.details.pages') }}</dt><dd class="mt-0.5 text-xl font-semibold tabular-nums">{{ pageCount || '—' }}</dd></div>
          <div class="col-span-2 flex gap-2 rounded-md bg-canvas p-3 text-ink-muted">
            <Info :size="16" class="mt-0.5 shrink-0 text-primary-500" />
            <p>{{ t('compress.explain') }}</p>
          </div>
        </dl>
      </div>
    </div>

    <template #options>
      <fieldset>
        <legend class="mb-2 text-[13px] font-medium">{{ t('compress.level') }}</legend>
        <div class="space-y-2">
          <label
            v-for="option in levels"
            :key="option.value"
            class="flex cursor-pointer items-start gap-3 rounded-md border p-3 transition"
            :class="level === option.value ? 'border-primary-500 bg-primary-50/60' : 'border-line hover:border-line-strong'"
          >
            <input v-model="level" type="radio" name="level" :value="option.value" class="mt-0.5 accent-primary-600" />
            <span class="flex-1">
              <span class="flex items-center justify-between text-[13px] font-semibold">
                {{ t(`compress.levels.${option.value}.name`) }}
                <span v-if="option.dpi" class="text-xs font-normal text-ink-subtle">{{ option.dpi }}</span>
              </span>
              <span class="block text-xs text-ink-muted">{{ t(`compress.levels.${option.value}.desc`) }}</span>
            </span>
          </label>
        </div>
      </fieldset>

      <div v-if="level === 'custom'" class="space-y-4">
        <label class="block text-[13px]">
          <span class="flex justify-between font-medium">{{ t('compress.resolution') }} <span class="tabular-nums text-ink-muted">{{ dpi }} dpi</span></span>
          <input v-model.number="dpi" type="range" min="50" max="300" step="10" class="mt-2 w-full accent-primary-600" />
        </label>
        <label class="block text-[13px]">
          <span class="flex justify-between font-medium">{{ t('compress.quality') }} <span class="tabular-nums text-ink-muted">{{ quality }} %</span></span>
          <input v-model.number="quality" type="range" min="10" max="95" step="5" class="mt-2 w-full accent-primary-600" />
        </label>
      </div>

      <div class="space-y-2.5 text-[13px]">
        <label class="flex items-center gap-2.5"><input v-model="grayscale" type="checkbox" class="size-4 accent-primary-600" />{{ t('compress.grayscale') }}</label>
        <label class="flex items-center gap-2.5"><input v-model="stripMetadata" type="checkbox" class="size-4 accent-primary-600" />{{ t('compress.stripMetadata') }}</label>
      </div>
    </template>
  </ToolLayout>

  <DocumentPicker :open="picking" @close="picking = false" @select="(docs) => (document = docs[0] ?? document)" />
</template>
