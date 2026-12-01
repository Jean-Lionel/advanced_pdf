<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  ArrowUpRight, Circle, Eraser, Highlighter, ImagePlus, Minus, MousePointer2, PenLine, Signature as SignatureIcon, Square, StickyNote,
  Strikethrough, TextCursorInput, Type, Underline,
} from 'lucide-vue-next'
import type { Editor, ToolId } from '@/editor/useEditor'

/** Vertical tool rail (horizontal strip on small screens). */
const props = defineProps<{ editor: Editor }>()
const emit = defineEmits<{ image: [file: File]; signature: [] }>()
const { t } = useI18n()
const fileInput = ref<HTMLInputElement | null>(null)

const groups = computed(() => [
  [
    { id: 'select', icon: MousePointer2, key: 'V' },
    { id: 'edit-text', icon: TextCursorInput, key: 'E' },
  ],
  [
    { id: 'text', icon: Type, key: 'T' },
    { id: 'note', icon: StickyNote, key: 'N' },
    { id: 'image', icon: ImagePlus, key: 'I' },
  ],
  [
    { id: 'highlight', icon: Highlighter, key: 'H' },
    { id: 'underline', icon: Underline, key: 'U' },
    { id: 'strike', icon: Strikethrough, key: 'S' },
    { id: 'whiteout', icon: Eraser, key: 'W' },
  ],
  [
    { id: 'rect', icon: Square, key: 'R' },
    { id: 'ellipse', icon: Circle, key: 'O' },
    { id: 'line', icon: Minus, key: 'L' },
    { id: 'arrow', icon: ArrowUpRight, key: 'A' },
    { id: 'draw', icon: PenLine, key: 'D' },
  ],
] as { id: ToolId; icon: unknown; key: string }[][])

function choose(id: ToolId) {
  if (id === 'image') {
    fileInput.value?.click()
    return
  }
  props.editor.setTool(id)
}

function onFile(e: Event) {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file) emit('image', file)
}

defineExpose({ pickImage: () => fileInput.value?.click() })
</script>

<template>
  <nav class="flex shrink-0 gap-1 overflow-x-auto border-b border-line bg-surface p-1.5 lg:flex-col lg:overflow-visible lg:border-b-0 lg:border-r" :aria-label="t('editor.tools')">
    <template v-for="(group, g) in groups" :key="g">
      <div v-if="g > 0" class="mx-0.5 w-px shrink-0 bg-line lg:mx-1.5 lg:my-1 lg:h-px lg:w-auto" />
      <button
        v-for="tool in group"
        :key="tool.id"
        type="button"
        class="group relative grid size-9 shrink-0 place-items-center rounded-md transition"
        :class="editor.state.tool === tool.id ? 'bg-primary-600 text-white shadow-sm' : 'text-ink-muted hover:bg-canvas hover:text-ink'"
        :aria-pressed="editor.state.tool === tool.id"
        :aria-label="`${t(`editor.tool.${tool.id}`)} (${tool.key})`"
        :title="`${t(`editor.tool.${tool.id}`)} (${tool.key})`"
        @click="choose(tool.id)"
      >
        <component :is="tool.icon" :size="17" />
      </button>
    </template>
    <button
      type="button"
      class="group relative grid size-9 shrink-0 place-items-center rounded-md text-ink-muted transition hover:bg-canvas hover:text-ink"
      :aria-label="t('editor.insertSignature')"
      :title="t('editor.insertSignature')"
      @click="emit('signature')"
    >
      <SignatureIcon :size="17" />
    </button>
    <input ref="fileInput" type="file" class="hidden" accept="image/png,image/jpeg,image/webp" @change="onFile" />
  </nav>
</template>
