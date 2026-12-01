<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import type { PDFDocumentProxy } from 'pdfjs-dist'
import {
  ArrowLeft, Check, ChevronDown, CloudUpload, Copy, Download, FileQuestion, LoaderCircle, Lock, Maximize, Redo2, Save, Undo2, ZoomIn, ZoomOut,
} from 'lucide-vue-next'
import EditorPage from '@/components/editor/EditorPage.vue'
import EditorProperties from '@/components/editor/EditorProperties.vue'
import EditorToolbar from '@/components/editor/EditorToolbar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppMenu from '@/components/ui/AppMenu.vue'
import AppMenuItem from '@/components/ui/AppMenuItem.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { documentsApi, editorApi, processingApi, signaturesApi } from '@/api'
import { toApiError } from '@/api/http'
import { createEditor, type EditorState, type ToolId } from '@/editor/useEditor'
import { buildOverlay } from '@/lib/overlayExport'
import { loadPdf } from '@/lib/pdfjs'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import type { DocumentItem, SavedSignature } from '@/types'

const props = defineProps<{ id: string }>()
const { t, te, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const ui = useUiStore()
const library = useLibraryStore()

const editor = createEditor()
const document = ref<DocumentItem | null>(null)
const pdf = shallowRef<PDFDocumentProxy | null>(null)
const pages = ref<{ width: number; height: number }[]>([])
const state = ref<'loading' | 'ready' | 'locked' | 'error'>('loading')
const scroller = ref<HTMLElement | null>(null)
const toolbar = ref<InstanceType<typeof EditorToolbar> | null>(null)
const signatures = ref<SavedSignature[]>([])
const signaturePickerOpen = ref(false)
const signaturePickerLoading = ref(false)

const saving = ref<null | { stage: 'building' | 'uploading' | 'processing'; progress: number }>(null)
const savedRevision = ref(0)
const draftStatus = ref<'idle' | 'saving' | 'saved' | 'error'>('idle')
const dirty = computed(() => editor.state.revision !== savedRevision.value && editor.state.objectCount > 0)

// ---------------------------------------------------------------- loading
async function open(resumeDraft = true) {
  state.value = 'loading'
  try {
    const doc = await documentsApi.get(props.id)
    if (doc.deleted_at || doc.kind !== 'pdf') {
      state.value = 'error'
      return
    }
    document.value = doc
    pdf.value = await loadPdf(doc.file_url)
    const sizes: { width: number; height: number }[] = []
    for (let i = 1; i <= pdf.value.numPages; i++) {
      const viewport = (await pdf.value.getPage(i)).getViewport({ scale: 1 })
      sizes.push({ width: viewport.width, height: viewport.height })
    }
    pages.value = sizes
    state.value = 'ready'
    await nextTick()
    fitWidth()
    await nextTick()
    autosave = false
    editor.resetHistory()
    savedRevision.value = editor.state.revision
    if (resumeDraft) await offerDraft()
    // Autosave only once the user has decided about a previous draft (otherwise it would erase it).
    autosave = true
    const tool = route.query.tool
    if (typeof tool === 'string') {
      if (tool === 'image') toolbar.value?.pickImage()
      else if (tool === 'signature') void showSignaturePicker()
      else editor.setTool(tool as ToolId)
    }
  } catch (error) {
    state.value = (error as { name?: string }).name === 'PasswordException' ? 'locked' : 'error'
  }
}

async function offerDraft() {
  try {
    const draft = await editorApi.getDraft(props.id)
    const objects = (draft?.state as EditorState | undefined)?.pages?.reduce((n, p) => n + (p.objects?.length ?? 0), 0) ?? 0
    if (!draft || !objects) return
    const resume = await ui.confirm({
      title: t('editor.draftTitle'),
      message: t('editor.draftMessage', { n: objects, date: new Date(draft.updated_at).toLocaleString(locale.value, { dateStyle: 'medium', timeStyle: 'short' }) }, objects),
      confirmLabel: t('editor.draftResume'),
    })
    if (resume) {
      await editor.load(draft.state as EditorState)
      savedRevision.value = -1
    } else {
      await editorApi.deleteDraft(props.id)
    }
  } catch {
    /* no draft */
  }
}

// ---------------------------------------------------------------- autosave
let draftTimer: ReturnType<typeof setTimeout> | undefined
let autosave = false
editor.listeners.onChange = () => {
  if (!autosave) return
  clearTimeout(draftTimer)
  draftTimer = setTimeout(saveDraft, 1500)
}

async function saveDraft() {
  if (state.value !== 'ready' || saving.value) return
  draftStatus.value = 'saving'
  try {
    if (editor.state.objectCount > 0) await editorApi.saveDraft(props.id, editor.serialize())
    else await editorApi.deleteDraft(props.id)
    draftStatus.value = 'saved'
  } catch {
    draftStatus.value = 'error'
  }
}

// ---------------------------------------------------------------- saving
async function save(mode: 'replace' | 'copy') {
  if (!document.value || saving.value || !editor.state.objectCount) return
  editor.deselect()
  saving.value = { stage: 'building', progress: 0 }
  try {
    const overlay = await buildOverlay(editor.overlayPages())
    if (overlay.unsupportedCharacters.length) {
      ui.toast(t('editor.unsupportedChars', { chars: overlay.unsupportedCharacters.join(' ') }), 'info')
    }
    saving.value = { stage: 'uploading', progress: 0 }
    let task = await editorApi.save(document.value.id, overlay.bytes, mode, overlay.objectCount, (p) => {
      if (saving.value) saving.value.progress = p
    })
    saving.value = { stage: 'processing', progress: 100 }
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
      await editorApi.deleteDraft(props.id).catch(() => undefined)
      editor.clear()
      saving.value = null
      await open(false)
      ui.toast(t('editor.savedReplace'))
    } else {
      savedRevision.value = editor.state.revision
      const copy = task.outputs[0]
      ui.toast(t('editor.savedCopy'), 'success', copy ? { label: t('editor.openCopy'), run: () => void router.push(`/documents/${copy.id}`) } : undefined)
    }
  } catch (error) {
    ui.toast(error instanceof Error && !('isAxiosError' in error) ? error.message : toApiError(error, t('common.genericError')).message, 'error')
  } finally {
    saving.value = null
  }
}

// ---------------------------------------------------------------- images
async function addImage(file: File) {
  if (!/^image\/(png|jpeg|webp)$/.test(file.type)) {
    ui.toast(t('upload.unsupported'), 'error')
    return
  }
  try {
    const bitmap = await createImageBitmap(file)
    const max = 2000
    const ratio = Math.min(1, max / Math.max(bitmap.width, bitmap.height))
    const canvas = window.document.createElement('canvas')
    canvas.width = Math.round(bitmap.width * ratio)
    canvas.height = Math.round(bitmap.height * ratio)
    canvas.getContext('2d')!.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
    // PNG keeps transparency (logos, signatures); photos are stored as JPEG.
    const dataUrl = file.type === 'image/jpeg' ? canvas.toDataURL('image/jpeg', 0.9) : canvas.toDataURL('image/png')
    await editor.addImage(dataUrl)
  } catch {
    ui.toast(t('upload.unsupported'), 'error')
  }
}

async function showSignaturePicker() {
  signaturePickerOpen.value = true
  signaturePickerLoading.value = true
  try {
    signatures.value = await signaturesApi.list()
  } catch (error) {
    signaturePickerOpen.value = false
    ui.toast(toApiError(error, t('common.genericError')).message, 'error')
  } finally {
    signaturePickerLoading.value = false
  }
}

async function insertSignature(signature: SavedSignature) {
  try {
    const image = await signaturesApi.image(signature.id)
    const extension = image.type === 'image/jpeg' ? 'jpg' : image.type === 'image/webp' ? 'webp' : 'png'
    await addImage(new File([image], `${signature.name}.${extension}`, { type: image.type }))
    signaturePickerOpen.value = false
  } catch (error) {
    ui.toast(toApiError(error, t('common.genericError')).message, 'error')
  }
}

// ---------------------------------------------------------------- zoom & navigation
function fitWidth() {
  const el = scroller.value
  if (!el || !pages.value.length) return
  const widest = Math.max(...pages.value.map((p) => p.width))
  editor.setScale(Math.max(0.4, Math.min(2, (el.clientWidth - 48) / widest)))
}

function zoom(delta: number) {
  editor.setScale(Math.max(0.4, Math.min(3, Math.round((editor.state.scale + delta) * 10) / 10)))
}

function onScroll() {
  const el = scroller.value
  if (!el) return
  const middle = el.getBoundingClientRect().top + el.clientHeight / 3
  const nodes = el.querySelectorAll<HTMLElement>('[data-page]')
  for (const node of nodes) {
    const rect = node.getBoundingClientRect()
    if (rect.bottom > middle) {
      editor.state.currentPage = Number(node.dataset.page)
      break
    }
  }
}

function goTo(page: number) {
  scroller.value?.querySelector(`[data-page="${page}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

// ---------------------------------------------------------------- keyboard
const TOOL_KEYS: Record<string, ToolId> = {
  v: 'select', e: 'edit-text', t: 'text', n: 'note', h: 'highlight', u: 'underline', s: 'strike', w: 'whiteout',
  r: 'rect', o: 'ellipse', l: 'line', a: 'arrow', d: 'draw',
}

async function onKey(event: KeyboardEvent) {
  const target = event.target as HTMLElement
  if (target.closest('input, textarea, select, [role="dialog"]') || editor.isEditingText()) return
  const mod = event.ctrlKey || event.metaKey
  const key = event.key.toLowerCase()

  if (mod && key === 'z' && !event.shiftKey) { event.preventDefault(); await editor.undo() }
  else if (mod && (key === 'y' || (key === 'z' && event.shiftKey))) { event.preventDefault(); await editor.redo() }
  else if (mod && key === 'c') { await editor.copy() }
  else if (mod && key === 'v') { event.preventDefault(); await editor.paste() }
  else if (mod && key === 'd') { event.preventDefault(); await editor.duplicate() }
  else if (mod && key === 's') { event.preventDefault(); await save('replace') }
  else if (key === 'delete' || key === 'backspace') { event.preventDefault(); editor.deleteSelection() }
  else if (key === 'escape') { editor.deselect(); editor.setTool('select') }
  else if (key.startsWith('arrow') && editor.state.selection) {
    const step = event.shiftKey ? 10 : 1
    const moved = editor.nudge(key === 'arrowleft' ? -step : key === 'arrowright' ? step : 0, key === 'arrowup' ? -step : key === 'arrowdown' ? step : 0)
    if (moved) event.preventDefault()
  } else if (!mod && !event.altKey && key === 'i') { toolbar.value?.pickImage() }
  else if (!mod && !event.altKey && TOOL_KEYS[key]) { editor.setTool(TOOL_KEYS[key]!) }
}

function onBeforeUnload(event: BeforeUnloadEvent) {
  if (saving.value) event.preventDefault()
  if (dirty.value) void saveDraft()
}

onMounted(() => {
  void open()
  window.addEventListener('keydown', onKey)
  window.addEventListener('beforeunload', onBeforeUnload)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey)
  window.removeEventListener('beforeunload', onBeforeUnload)
  clearTimeout(draftTimer)
  if (dirty.value) void saveDraft()
  editor.dispose()
})

watch(() => props.id, () => void open())

const saveLabel = computed(() => {
  if (!saving.value) return t('editor.save')
  return { building: t('editor.building'), uploading: `${t('upload.uploading')} ${saving.value.progress}%`, processing: t('runner.stages.processing') }[saving.value.stage]
})
</script>

<template>
  <div class="flex h-[calc(100dvh-4rem)] min-h-0 flex-col">
    <div v-if="state === 'error' || state === 'locked'" class="grid flex-1 place-items-center p-6">
      <EmptyState :icon="state === 'locked' ? Lock : FileQuestion" :title="state === 'locked' ? t('viewer.encrypted') : t('editor.cannotOpen')" :text="state === 'locked' ? t('editor.lockedHint') : t('editor.cannotOpenHint')">
        <AppButton :to="`/documents/${id}`" variant="secondary" :icon="ArrowLeft">{{ t('common.back') }}</AppButton>
      </EmptyState>
    </div>

    <template v-else>
      <!-- Header -->
      <header class="flex h-14 shrink-0 items-center gap-2 border-b border-line bg-surface px-2 sm:px-3">
        <AppButton :to="`/documents/${id}`" variant="ghost" size="sm" icon-only :icon="ArrowLeft" :label="t('common.back')" />
        <div class="min-w-0 flex-1">
          <h1 class="truncate text-[14px] font-semibold">{{ document?.name ?? t('common.loading') }}</h1>
          <p class="flex items-center gap-1 truncate text-xs text-ink-subtle">
            <template v-if="draftStatus === 'saving'"><CloudUpload :size="12" />{{ t('editor.draftSaving') }}</template>
            <template v-else-if="dirty && draftStatus === 'saved'"><Check :size="12" />{{ t('editor.draftSaved') }}</template>
            <template v-else-if="dirty">{{ t('editor.unsaved') }}</template>
            <template v-else>{{ t('editor.objects', { n: editor.state.objectCount }, editor.state.objectCount) }}</template>
          </p>
        </div>

        <div class="hidden items-center gap-0.5 sm:flex">
          <AppButton variant="ghost" size="sm" icon-only :icon="Undo2" :label="`${t('organize.undo')} (Ctrl+Z)`" :disabled="!editor.state.canUndo" @click="editor.undo()" />
          <AppButton variant="ghost" size="sm" icon-only :icon="Redo2" :label="`${t('organize.redo')} (Ctrl+Y)`" :disabled="!editor.state.canRedo" @click="editor.redo()" />
          <span class="mx-1 h-5 w-px bg-line" />
          <AppButton variant="ghost" size="sm" icon-only :icon="ZoomOut" :label="t('viewer.zoomOut')" @click="zoom(-0.1)" />
          <span class="w-11 text-center text-xs tabular-nums text-ink-muted">{{ Math.round(editor.state.scale * 100) }}%</span>
          <AppButton variant="ghost" size="sm" icon-only :icon="ZoomIn" :label="t('viewer.zoomIn')" @click="zoom(0.1)" />
          <AppButton variant="ghost" size="sm" icon-only :icon="Maximize" :label="t('viewer.fitWidth')" @click="fitWidth" />
          <span class="mx-1 h-5 w-px bg-line" />
        </div>

        <AppButton v-if="document" :href="document.download_url" variant="ghost" size="sm" icon-only :icon="Download" :label="t('documents.actions.download')" />
        <div class="flex">
          <AppButton class="rounded-r-none" size="sm" :icon="saving ? LoaderCircle : Save" :class="saving && '[&_svg]:animate-spin'" :disabled="!editor.state.objectCount || !!saving" @click="save('replace')">
            <span class="hidden sm:inline">{{ saveLabel }}</span>
          </AppButton>
          <AppMenu :label="t('editor.saveOptions')" width="w-64">
            <template #trigger="{ toggle, open: menuOpen }">
              <AppButton class="rounded-l-none border-l border-primary-700 px-2" size="sm" icon-only :icon="ChevronDown" :label="t('editor.saveOptions')" :disabled="!editor.state.objectCount || !!saving" aria-haspopup="menu" :aria-expanded="menuOpen" @click="toggle" />
            </template>
            <AppMenuItem :icon="Save" @select="save('replace')">
              <span><span class="block font-medium">{{ t('editor.save') }}</span><span class="block text-xs text-ink-muted">{{ t('editor.saveReplaceHint') }}</span></span>
            </AppMenuItem>
            <AppMenuItem :icon="Copy" @select="save('copy')">
              <span><span class="block font-medium">{{ t('editor.saveCopy') }}</span><span class="block text-xs text-ink-muted">{{ t('editor.saveCopyHint') }}</span></span>
            </AppMenuItem>
          </AppMenu>
        </div>
      </header>

      <div class="flex min-h-0 flex-1 flex-col lg:flex-row">
        <EditorToolbar ref="toolbar" :editor="editor" @image="addImage" @signature="showSignaturePicker" />

        <div ref="scroller" class="relative min-h-0 min-w-0 flex-1 overflow-auto bg-[#e9edf4]" @scroll.passive="onScroll">
          <div v-if="state === 'loading'" class="absolute inset-0 grid place-items-center"><LoaderCircle :size="28" class="animate-spin text-primary-500" /></div>
          <div v-else-if="pdf" class="flex min-w-max flex-col items-center gap-6 p-6">
            <EditorPage
              v-for="(page, index) in pages"
              :key="`${document?.file_url}-${index}`"
              :pdf="pdf"
              :index="index"
              :width="page.width"
              :height="page.height"
              :scale="editor.state.scale"
              :editor="editor"
            />
          </div>
          <div v-if="pages.length > 1" class="sticky bottom-4 left-0 flex justify-center">
            <div class="flex items-center gap-1 rounded-full bg-navy-900/90 px-2 py-1 text-xs text-white shadow-pop">
              <button type="button" class="rounded-full px-2 py-1 hover:bg-white/10 disabled:opacity-40" :disabled="editor.state.currentPage === 0" @click="goTo(editor.state.currentPage - 1)">‹</button>
              <span class="tabular-nums">{{ t('viewer.page') }} {{ editor.state.currentPage + 1 }} / {{ pages.length }}</span>
              <button type="button" class="rounded-full px-2 py-1 hover:bg-white/10 disabled:opacity-40" :disabled="editor.state.currentPage >= pages.length - 1" @click="goTo(editor.state.currentPage + 1)">›</button>
            </div>
          </div>
        </div>

        <EditorProperties :editor="editor" class="max-lg:max-h-64 max-lg:border-l-0 max-lg:border-t" />
      </div>
    </template>

    <div v-if="signaturePickerOpen" class="fixed inset-0 z-[70] grid place-items-center bg-navy-950/55 p-4" @click.self="signaturePickerOpen = false">
      <section
        role="dialog"
        aria-modal="true"
        :aria-label="t('editor.chooseSignature')"
        class="w-full max-w-lg overflow-hidden rounded-xl border border-line bg-surface shadow-pop"
      >
        <header class="flex items-center justify-between border-b border-line px-5 py-4">
          <h2 class="section-title">{{ t('editor.chooseSignature') }}</h2>
          <button type="button" class="grid size-8 place-items-center rounded-md text-ink-muted hover:bg-canvas" :aria-label="t('common.close')" @click="signaturePickerOpen = false">×</button>
        </header>
        <div class="max-h-[60vh] overflow-y-auto p-4">
          <div v-if="signaturePickerLoading" class="py-8 text-center text-sm text-ink-muted">{{ t('common.loading') }}</div>
          <div v-else-if="!signatures.length" class="space-y-4 py-6 text-center">
            <p class="text-sm text-ink-muted">{{ t('editor.noSignatures') }}</p>
            <AppButton to="/settings" variant="secondary">{{ t('nav.settings') }}</AppButton>
          </div>
          <div v-else class="grid gap-2 sm:grid-cols-2">
            <button
              v-for="signature in signatures"
              :key="signature.id"
              type="button"
              class="flex min-h-24 flex-col items-center justify-center gap-2 rounded-lg border border-line p-3 text-center transition hover:border-primary-300 hover:bg-primary-50"
              @click="insertSignature(signature)"
            >
              <img :src="signature.image_url" :alt="signature.name" class="h-12 max-w-full object-contain" />
              <span class="max-w-full truncate text-xs font-medium text-ink">{{ signature.name }}</span>
            </button>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>
