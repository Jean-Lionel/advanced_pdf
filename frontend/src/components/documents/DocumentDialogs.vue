<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Check, Folder, Home, X } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import AppModal from '@/components/ui/AppModal.vue'
import TagChip from '@/components/ui/TagChip.vue'
import { toApiError } from '@/api/http'
import { useDocumentActions } from '@/stores/documentActions'
import { useLibraryStore } from '@/stores/library'
import type { Folder as FolderType } from '@/types'

const { t } = useI18n()
const actions = useDocumentActions()
const library = useLibraryStore()

const name = ref('')
const folderId = ref<string | null>(null)
const tags = ref<string[]>([])
const tagInput = ref('')
const errors = ref<Record<string, string[]>>({})
const saving = ref(false)

watch(
  () => actions.dialog,
  (dialog) => {
    errors.value = {}
    const doc = actions.target
    if (!dialog || !doc) return
    name.value = doc.name
    folderId.value = doc.folder_id
    tags.value = doc.tags.map((tag) => tag.name)
    tagInput.value = ''
  },
)

/** Folders flattened in tree order with their depth, for the move picker. */
const folderTree = computed(() => {
  const rows: { folder: FolderType; depth: number }[] = []
  const walk = (parent: string | null, depth: number) => {
    for (const folder of library.childrenOf(parent)) {
      rows.push({ folder, depth })
      walk(folder.id, depth + 1)
    }
  }
  walk(null, 0)
  return rows
})

const suggestions = computed(() => {
  const q = tagInput.value.trim().toLowerCase()
  return library.tags
    .filter((tag) => !tags.value.some((n) => n.toLowerCase() === tag.name.toLowerCase()))
    .filter((tag) => !q || tag.name.toLowerCase().includes(q))
    .slice(0, 8)
})

function addTag(value = tagInput.value) {
  const clean = value.trim().slice(0, 50)
  if (clean && !tags.value.some((n) => n.toLowerCase() === clean.toLowerCase()) && tags.value.length < 20) {
    tags.value.push(clean)
  }
  tagInput.value = ''
}

async function run(fn: () => Promise<void>) {
  saving.value = true
  errors.value = {}
  try {
    await fn()
    actions.closeDialog()
  } catch (error) {
    const apiError = toApiError(error, t('common.genericError'))
    errors.value = Object.keys(apiError.errors).length ? apiError.errors : { _: [apiError.message] }
  } finally {
    saving.value = false
  }
}

function submitTags() {
  if (tagInput.value.trim()) addTag()
  void run(() => actions.saveTags(tags.value))
}
</script>

<template>
  <!-- Rename -->
  <AppModal :open="actions.dialog === 'rename'" :title="t('documents.renameTitle')" size="sm" @close="actions.closeDialog()">
    <form id="rename-form" @submit.prevent="run(() => actions.rename(name.trim()))">
      <AppInput v-model="name" :label="t('documents.columns.name')" required autofocus :error="errors.name ?? errors._" />
    </form>
    <template #footer>
      <AppButton variant="secondary" @click="actions.closeDialog()">{{ t('common.cancel') }}</AppButton>
      <AppButton type="submit" form="rename-form" :loading="saving" :disabled="!name.trim()">{{ t('common.save') }}</AppButton>
    </template>
  </AppModal>

  <!-- Move -->
  <AppModal :open="actions.dialog === 'move'" :title="t('documents.moveTitle')" size="sm" @close="actions.closeDialog()">
    <ul class="-mx-2 max-h-80 overflow-y-auto" role="listbox" :aria-label="t('documents.folders')">
      <li>
        <button type="button" role="option" :aria-selected="folderId === null" class="flex w-full items-center gap-2.5 rounded-md px-2 py-2 text-left text-[13px] hover:bg-canvas" :class="folderId === null && 'bg-primary-50 text-primary-700'" @click="folderId = null">
          <Home :size="16" class="text-ink-muted" />
          <span class="flex-1">{{ t('documents.rootFolder') }}</span>
          <Check v-if="folderId === null" :size="15" />
        </button>
      </li>
      <li v-for="{ folder, depth } in folderTree" :key="folder.id">
        <button
          type="button"
          role="option"
          :aria-selected="folderId === folder.id"
          class="flex w-full items-center gap-2.5 rounded-md px-2 py-2 text-left text-[13px] hover:bg-canvas"
          :class="folderId === folder.id && 'bg-primary-50 text-primary-700'"
          :style="{ paddingLeft: `${8 + (depth + 1) * 16}px` }"
          @click="folderId = folder.id"
        >
          <Folder :size="16" class="text-ink-muted" />
          <span class="flex-1 truncate">{{ folder.name }}</span>
          <Check v-if="folderId === folder.id" :size="15" />
        </button>
      </li>
    </ul>
    <p v-if="errors.folder_id || errors._" class="mt-2 text-[13px] text-danger">{{ (errors.folder_id ?? errors._)?.[0] }}</p>
    <template #footer>
      <AppButton variant="secondary" @click="actions.closeDialog()">{{ t('common.cancel') }}</AppButton>
      <AppButton :loading="saving" :disabled="folderId === actions.target?.folder_id" @click="run(() => actions.move(folderId))">{{ t('documents.actions.move') }}</AppButton>
    </template>
  </AppModal>

  <!-- Tags -->
  <AppModal :open="actions.dialog === 'tags'" :title="t('documents.tagsTitle')" size="sm" @close="actions.closeDialog()">
    <div class="space-y-3">
      <div class="flex min-h-10 flex-wrap items-center gap-1.5 rounded-md border border-line-strong px-2 py-1.5 focus-within:border-primary-500 focus-within:ring-4 focus-within:ring-primary-500/15">
        <TagChip v-for="(tag, i) in tags" :key="tag" :name="tag" color="blue">
          <button type="button" class="-mr-0.5 rounded-sm hover:bg-primary-100" :aria-label="`${t('common.delete')} ${tag}`" @click="tags.splice(i, 1)"><X :size="12" /></button>
        </TagChip>
        <input
          v-model="tagInput"
          class="h-7 min-w-24 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-subtle"
          :placeholder="tags.length ? '' : t('documents.tagsPlaceholder')"
          :aria-label="t('documents.tagsTitle')"
          maxlength="50"
          autofocus
          @keydown.enter.prevent="addTag()"
          @keydown.backspace="!tagInput && tags.pop()"
        />
      </div>
      <p class="text-xs text-ink-subtle">{{ t('documents.tagsHint') }}</p>
      <div v-if="suggestions.length" class="flex flex-wrap gap-1.5">
        <button v-for="tag in suggestions" :key="tag.id" type="button" class="rounded-sm" @click="addTag(tag.name)">
          <TagChip :name="`+ ${tag.name}`" :color="tag.color" />
        </button>
      </div>
      <p v-if="Object.keys(errors).length" class="text-[13px] text-danger">{{ Object.values(errors)[0]?.[0] }}</p>
    </div>
    <template #footer>
      <AppButton variant="secondary" @click="actions.closeDialog()">{{ t('common.cancel') }}</AppButton>
      <AppButton :loading="saving" @click="submitTags">{{ t('common.save') }}</AppButton>
    </template>
  </AppModal>
</template>
