<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterView, useRoute } from 'vue-router'
import { CloudUpload } from 'lucide-vue-next'
import AppSidebar from '@/components/layout/AppSidebar.vue'
import AppTopbar from '@/components/layout/AppTopbar.vue'
import UploadPanel from '@/components/layout/UploadPanel.vue'
import DocumentDialogs from '@/components/documents/DocumentDialogs.vue'
import { useAuthStore } from '@/stores/auth'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import { ACCEPT_ATTRIBUTE, useUploadsStore } from '@/stores/uploads'

const { t } = useI18n()
const route = useRoute()
const ui = useUiStore()
const auth = useAuthStore()
const library = useLibraryStore()
const uploads = useUploadsStore()
const fileInput = ref<HTMLInputElement | null>(null)
const dragging = ref(false)
let dragDepth = 0

/** Uploads go into the folder currently open in "My documents". */
function currentFolder(): string | null {
  const folder = route.query.folder
  return route.path === '/documents' && typeof folder === 'string' && folder !== 'root' ? folder : null
}

function openPicker() {
  fileInput.value?.click()
}

function onPicked(e: Event) {
  const input = e.target as HTMLInputElement
  if (input.files?.length) uploads.add(input.files, currentFolder())
  input.value = ''
}

const hasFiles = (e: DragEvent) => Array.from(e.dataTransfer?.types ?? []).includes('Files')

function onDragEnter(e: DragEvent) {
  if (!hasFiles(e)) return
  dragDepth++
  dragging.value = true
}
function onDragLeave(e: DragEvent) {
  if (!hasFiles(e)) return
  dragDepth = Math.max(0, dragDepth - 1)
  if (dragDepth === 0) dragging.value = false
}
function onDragOver(e: DragEvent) {
  if (hasFiles(e)) e.preventDefault()
}
function onDrop(e: DragEvent) {
  if (!hasFiles(e)) return
  e.preventDefault()
  dragDepth = 0
  dragging.value = false
  // Drop zones inside pages handle their own drops.
  if ((e.target as HTMLElement).closest('[data-dropzone]')) return
  if (e.dataTransfer?.files.length) uploads.add(e.dataTransfer.files, currentFolder())
}

// Keep the storage meter current after uploads and deletions.
let refreshTimer: ReturnType<typeof setTimeout> | undefined
watch(() => library.revision, () => {
  clearTimeout(refreshTimer)
  refreshTimer = setTimeout(() => void auth.fetchUser(), 800)
})

watch(() => route.fullPath, () => (ui.drawerOpen = false))

onMounted(() => {
  window.addEventListener('dragenter', onDragEnter)
  window.addEventListener('dragleave', onDragLeave)
  window.addEventListener('dragover', onDragOver)
  window.addEventListener('drop', onDrop)
  void library.loadFolders()
  void library.loadTags()
  void library.loadTools(true) // the visitor catalogue has no favourites
})

onBeforeUnmount(() => {
  window.removeEventListener('dragenter', onDragEnter)
  window.removeEventListener('dragleave', onDragLeave)
  window.removeEventListener('dragover', onDragOver)
  window.removeEventListener('drop', onDrop)
})

defineExpose({ openPicker })
</script>

<template>
  <div class="min-h-dvh transition-[padding] duration-200 ease-out" :class="ui.sidebarCollapsed ? 'lg:pl-[72px]' : 'lg:pl-[264px]'">
    <!-- Desktop sidebar -->
    <div class="fixed inset-y-0 left-0 z-40 hidden lg:block">
      <AppSidebar collapsible />
    </div>

    <!-- Mobile drawer -->
    <Transition enter-active-class="transition-opacity duration-200" enter-from-class="opacity-0" leave-active-class="transition-opacity duration-150" leave-to-class="opacity-0">
      <div v-if="ui.drawerOpen" class="fixed inset-0 z-50 bg-navy-950/50 lg:hidden" @click="ui.drawerOpen = false" />
    </Transition>
    <Transition enter-active-class="transition-transform duration-200 ease-out" enter-from-class="-translate-x-full" leave-active-class="transition-transform duration-150 ease-in" leave-to-class="-translate-x-full">
      <div v-if="ui.drawerOpen" class="fixed inset-y-0 left-0 z-50 lg:hidden" role="dialog" aria-modal="true" :aria-label="t('nav.workspace')">
        <AppSidebar />
      </div>
    </Transition>

    <div class="flex min-h-dvh min-w-0 flex-col">
      <AppTopbar @upload="openPicker" />
      <main class="min-w-0 flex-1">
        <RouterView v-slot="{ Component }">
          <component :is="Component" @upload="openPicker" />
        </RouterView>
      </main>
    </div>

    <input ref="fileInput" type="file" class="hidden" multiple :accept="ACCEPT_ATTRIBUTE" @change="onPicked" />
    <UploadPanel />
    <DocumentDialogs />

    <Transition enter-active-class="transition-opacity duration-100" enter-from-class="opacity-0" leave-active-class="transition-opacity duration-100" leave-to-class="opacity-0">
      <div v-if="dragging" class="pointer-events-none fixed inset-0 z-[70] grid place-items-center bg-primary-600/10 p-6 backdrop-blur-[1px]">
        <div class="flex flex-col items-center gap-3 rounded-xl border-2 border-dashed border-primary-500 bg-surface/95 px-12 py-10 shadow-pop">
          <CloudUpload :size="36" class="text-primary-600" />
          <p class="text-base font-semibold">{{ t('upload.dropOverlay') }}</p>
        </div>
      </div>
    </Transition>
  </div>
</template>
