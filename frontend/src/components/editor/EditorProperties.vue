<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { AlignCenter, AlignLeft, AlignRight, Bold, BringToFront, Copy, Info, Italic, SendToBack, Trash2, Underline } from 'lucide-vue-next'
import type { Editor, FontFamily, SelectionInfo } from '@/editor/useEditor'

/**
 * Right panel: properties of the selection, or the default style for new objects.
 */
const props = defineProps<{ editor: Editor }>()
const { t } = useI18n()

const selection = computed(() => props.editor.state.selection)
const style = computed(() => props.editor.state.style)
const palette = ['#1F2937', '#2453F0', '#7C5CFF', '#E5484D', '#12B76A', '#F79009', '#FFFFFF']
const fonts: FontFamily[] = ['Helvetica', 'Times', 'Courier']

function set(patch: Partial<SelectionInfo>) {
  props.editor.applyProps(patch)
}

/** Updates the selection when there is one, and always the style used for new objects. */
function setStyle(patch: Partial<typeof style.value>) {
  Object.assign(props.editor.state.style, patch)
  if (selection.value) {
    set({
      ...(patch.color !== undefined && { color: patch.color }),
      ...(patch.fill !== undefined && { fill: patch.fill }),
      ...(patch.strokeWidth !== undefined && { strokeWidth: patch.strokeWidth }),
      ...(patch.opacity !== undefined && { opacity: patch.opacity }),
      ...(patch.fontSize !== undefined && { fontSize: patch.fontSize }),
      ...(patch.fontFamily !== undefined && { fontFamily: patch.fontFamily }),
    })
  }
}

const current = computed(() => ({
  color: selection.value?.color ?? style.value.color,
  fill: selection.value?.fill ?? style.value.fill,
  strokeWidth: selection.value?.strokeWidth ?? style.value.strokeWidth,
  opacity: selection.value?.opacity ?? style.value.opacity,
  fontSize: selection.value?.fontSize ?? style.value.fontSize,
  fontFamily: selection.value?.fontFamily ?? style.value.fontFamily,
}))

const showText = computed(() => (selection.value ? selection.value.isText : ['text', 'select'].includes(props.editor.state.tool)))
const showStroke = computed(() => (selection.value ? selection.value.hasStroke : ['rect', 'ellipse', 'line', 'arrow', 'draw', 'underline'].includes(props.editor.state.tool)))
const showColor = computed(() => (selection.value ? selection.value.isText || selection.value.hasStroke : true))
const showFill = computed(() => (selection.value ? selection.value.hasFill : ['rect', 'ellipse'].includes(props.editor.state.tool)))

function num(event: Event) {
  return Number((event.target as HTMLInputElement).value)
}
</script>

<template>
  <aside class="w-full shrink-0 space-y-5 overflow-y-auto border-l border-line bg-surface p-4 text-[13px] lg:w-64">
    <div>
      <p class="text-xs font-semibold uppercase tracking-[0.08em] text-ink-subtle">
        {{ selection ? t('editor.selection', { n: selection.count }, selection.count) : t('editor.defaults') }}
      </p>
      <p v-if="selection" class="mt-0.5 font-medium">{{ t(`editor.kind.${selection.kind}`, selection.kind) }}</p>
    </div>

    <!-- Colour (not for images and signatures) -->
    <div v-if="showColor">
      <p class="mb-1.5 font-medium">{{ showText && !showStroke ? t('editor.textColor') : t('editor.color') }}</p>
      <div class="flex flex-wrap items-center gap-1.5">
        <button
          v-for="c in palette"
          :key="c"
          type="button"
          class="size-6 rounded-full ring-1 ring-line transition hover:scale-110"
          :class="current.color.toLowerCase() === c.toLowerCase() && 'ring-2 ring-primary-500 ring-offset-1'"
          :style="{ background: c }"
          :aria-label="c"
          @click="setStyle({ color: c })"
        />
        <input type="color" class="size-7 cursor-pointer rounded border border-line bg-transparent p-0.5" :value="current.color.startsWith('#') ? current.color.slice(0, 7) : '#1f2937'" :aria-label="t('editor.color')" @input="setStyle({ color: ($event.target as HTMLInputElement).value })" />
      </div>
    </div>

    <div v-if="showFill">
      <p class="mb-1.5 font-medium">{{ t('editor.fill') }}</p>
      <div class="flex flex-wrap items-center gap-1.5">
        <button type="button" class="relative size-6 overflow-hidden rounded-full bg-white ring-1 ring-line" :class="current.fill === 'transparent' && 'ring-2 ring-primary-500 ring-offset-1'" :aria-label="t('editor.noFill')" @click="setStyle({ fill: 'transparent' })">
          <span class="absolute left-1/2 top-0 h-full w-px -translate-x-1/2 rotate-45 bg-danger" />
        </button>
        <button v-for="c in palette" :key="c" type="button" class="size-6 rounded-full ring-1 ring-line" :class="current.fill.toLowerCase() === c.toLowerCase() && 'ring-2 ring-primary-500 ring-offset-1'" :style="{ background: c }" :aria-label="c" @click="setStyle({ fill: c })" />
      </div>
    </div>

    <label v-if="showStroke" class="block">
      <span class="flex justify-between font-medium">{{ t('editor.thickness') }} <span class="tabular-nums text-ink-muted">{{ current.strokeWidth }} pt</span></span>
      <input type="range" min="0.5" max="12" step="0.5" class="mt-1.5 w-full accent-primary-600" :value="current.strokeWidth" @input="setStyle({ strokeWidth: num($event) })" />
    </label>

    <!-- Text -->
    <div v-if="showText" class="space-y-2.5">
      <div class="grid grid-cols-[1fr_72px] gap-2">
        <select class="field h-8 text-[13px]" :value="current.fontFamily" :aria-label="t('editor.font')" @change="setStyle({ fontFamily: ($event.target as HTMLSelectElement).value as FontFamily })">
          <option v-for="f in fonts" :key="f" :value="f">{{ f }}</option>
        </select>
        <input type="number" min="4" max="200" step="1" class="field h-8 text-[13px]" :value="current.fontSize" :aria-label="t('editor.fontSize')" @change="setStyle({ fontSize: num($event) })" />
      </div>
      <div v-if="selection?.isText" class="flex gap-1">
        <button type="button" class="grid size-8 place-items-center rounded-md ring-1 ring-line" :class="selection.bold && 'bg-primary-50 text-primary-700 ring-primary-300'" :aria-pressed="selection.bold" :aria-label="t('editor.bold')" @click="set({ bold: !selection.bold })"><Bold :size="15" /></button>
        <button type="button" class="grid size-8 place-items-center rounded-md ring-1 ring-line" :class="selection.italic && 'bg-primary-50 text-primary-700 ring-primary-300'" :aria-pressed="selection.italic" :aria-label="t('editor.italic')" @click="set({ italic: !selection.italic })"><Italic :size="15" /></button>
        <button type="button" class="grid size-8 place-items-center rounded-md ring-1 ring-line" :class="selection.underline && 'bg-primary-50 text-primary-700 ring-primary-300'" :aria-pressed="selection.underline" :aria-label="t('editor.tool.underline')" @click="set({ underline: !selection.underline })"><Underline :size="15" /></button>
        <span class="mx-1 w-px bg-line" />
        <button v-for="a in [{ v: 'left', i: AlignLeft }, { v: 'center', i: AlignCenter }, { v: 'right', i: AlignRight }]" :key="a.v" type="button" class="grid size-8 place-items-center rounded-md ring-1 ring-line" :class="selection.align === a.v && 'bg-primary-50 text-primary-700 ring-primary-300'" :aria-label="t(`editor.align.${a.v}`)" @click="set({ align: a.v })"><component :is="a.i" :size="15" /></button>
      </div>
    </div>

    <label class="block">
      <span class="flex justify-between font-medium">{{ t('editor.opacity') }} <span class="tabular-nums text-ink-muted">{{ Math.round(current.opacity * 100) }} %</span></span>
      <input type="range" min="0.1" max="1" step="0.05" class="mt-1.5 w-full accent-primary-600" :value="current.opacity" @input="setStyle({ opacity: num($event) })" />
    </label>

    <!-- Geometry -->
    <div v-if="selection" class="space-y-2">
      <p class="font-medium">{{ t('editor.position') }}</p>
      <div class="grid grid-cols-2 gap-2">
        <label class="flex items-center gap-1.5 text-xs text-ink-muted">X <input type="number" class="field h-8 text-[13px]" :value="selection.left" @change="set({ left: num($event) })" /></label>
        <label class="flex items-center gap-1.5 text-xs text-ink-muted">Y <input type="number" class="field h-8 text-[13px]" :value="selection.top" @change="set({ top: num($event) })" /></label>
        <label class="flex items-center gap-1.5 text-xs text-ink-muted">L <input type="number" class="field h-8 text-[13px]" :value="selection.width" disabled /></label>
        <label class="flex items-center gap-1.5 text-xs text-ink-muted">H <input type="number" class="field h-8 text-[13px]" :value="selection.height" disabled /></label>
        <label class="col-span-2 flex items-center gap-1.5 text-xs text-ink-muted">{{ t('editor.rotation') }} <input type="number" min="-360" max="360" class="field h-8 text-[13px]" :value="selection.angle" @change="set({ angle: num($event) })" /> °</label>
      </div>
      <p class="text-[11px] text-ink-subtle">{{ t('editor.units') }}</p>
    </div>

    <div v-if="selection" class="flex flex-wrap gap-1.5 border-t border-line pt-4">
      <button type="button" class="inline-flex h-8 items-center gap-1.5 rounded-md px-2.5 ring-1 ring-line hover:bg-canvas" @click="editor.duplicate()"><Copy :size="14" />{{ t('editor.duplicate') }}</button>
      <button type="button" class="grid size-8 place-items-center rounded-md ring-1 ring-line hover:bg-canvas" :aria-label="t('editor.front')" :title="t('editor.front')" @click="editor.arrange('front')"><BringToFront :size="15" /></button>
      <button type="button" class="grid size-8 place-items-center rounded-md ring-1 ring-line hover:bg-canvas" :aria-label="t('editor.back')" :title="t('editor.back')" @click="editor.arrange('back')"><SendToBack :size="15" /></button>
      <button type="button" class="inline-flex h-8 items-center gap-1.5 rounded-md px-2.5 text-danger ring-1 ring-line hover:bg-danger-50" @click="editor.deleteSelection()"><Trash2 :size="14" />{{ t('common.delete') }}</button>
    </div>

    <p v-if="!selection" class="flex gap-2 rounded-md bg-canvas p-3 text-xs text-ink-muted">
      <Info :size="14" class="mt-0.5 shrink-0 text-primary-500" />
      <span>{{ t(`editor.hint.${editor.state.tool}`) }}</span>
    </p>
  </aside>
</template>
