<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { CloudUpload } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import { useFormat } from '@/composables/useFormat'
import { useAuthStore } from '@/stores/auth'
import { ACCEPT_ATTRIBUTE, useUploadsStore } from '@/stores/uploads'

const props = defineProps<{ folderId?: string | null; compact?: boolean }>()
const { t } = useI18n()
const { bytes } = useFormat()
const uploads = useUploadsStore()
const auth = useAuthStore()
const input = ref<HTMLInputElement | null>(null)
const over = ref(false)

const maxSize = computed(() => bytes(auth.user?.plan.max_file_size_bytes ?? 0))

function onDrop(e: DragEvent) {
  over.value = false
  if (e.dataTransfer?.files.length) uploads.add(e.dataTransfer.files, props.folderId ?? null)
}

function onPick(e: Event) {
  const target = e.target as HTMLInputElement
  if (target.files?.length) uploads.add(target.files, props.folderId ?? null)
  target.value = ''
}
</script>

<template>
  <div
    data-dropzone
    class="relative flex flex-col items-center justify-center rounded-lg border-2 border-dashed text-center transition"
    :class="[over ? 'border-primary-500 bg-primary-50' : 'border-line-strong bg-surface hover:border-primary-400', compact ? 'gap-3 px-5 py-6 sm:flex-row sm:text-left' : 'px-6 py-9']"
    @dragover.prevent="over = true"
    @dragleave="over = false"
    @drop.prevent="onDrop"
  >
    <div class="grid size-11 shrink-0 place-items-center rounded-lg bg-gradient-to-br from-primary-500 to-accent-500 text-white shadow-md shadow-primary-600/20" :class="!compact && 'mb-3'">
      <CloudUpload :size="22" />
    </div>
    <div :class="compact && 'flex-1'">
      <p class="text-[15px] font-semibold">{{ t('upload.dropTitle') }}</p>
      <p class="mt-0.5 text-[13px] text-ink-muted">{{ t('upload.dropHint', { size: maxSize }) }}</p>
    </div>
    <AppButton :class="!compact && 'mt-4'" variant="secondary" @click="input?.click()">{{ t('upload.browse') }}</AppButton>
    <input ref="input" type="file" class="hidden" multiple :accept="ACCEPT_ATTRIBUTE" @change="onPick" />
  </div>
</template>
