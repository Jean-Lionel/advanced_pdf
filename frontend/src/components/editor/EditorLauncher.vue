<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import DocumentPicker from '@/components/tools/runner/DocumentPicker.vue'
import PickPrompt from '@/components/tools/runner/PickPrompt.vue'
import type { DocumentItem } from '@/types'

/**
 * Entry point of the editing tools (Edit PDF, Annotate, Add text, Add images):
 * pick a PDF, then open it in the editor with the matching tool selected.
 */
const props = defineProps<{ slug: string; initialDocumentId?: string }>()
const router = useRouter()
const picking = ref(false)

const TOOL_FOR_SLUG: Record<string, string> = {
  'edit-pdf': 'select',
  'sign-pdf': 'signature',
  'annotate-pdf': 'highlight',
  'add-text': 'text',
  'add-images': 'image',
}

/** Forms and links use the forms editor; everything else opens the page editor. */
function open(id: string) {
  if (props.slug === 'fill-forms' || props.slug === 'add-links') {
    void router.replace({ path: `/forms/${id}`, query: { mode: props.slug === 'add-links' ? 'link' : 'fill' } })
    return
  }
  void router.replace({ path: `/edit/${id}`, query: { tool: TOOL_FOR_SLUG[props.slug] ?? 'select' } })
}

if (props.initialDocumentId) open(props.initialDocumentId)

function onSelect(documents: DocumentItem[]) {
  if (documents[0]) open(documents[0].id)
}
</script>

<template>
  <PickPrompt @pick="picking = true" />
  <DocumentPicker :open="picking" @close="picking = false" @select="onSelect" />
</template>
