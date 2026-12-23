<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { ClipboardList, Download, Eye, PenLine, Signature, FolderInput, Link2, MoreVertical, Pencil, RotateCcw, Star, StarOff, Tag, Trash2 } from 'lucide-vue-next'
import AppMenu from '@/components/ui/AppMenu.vue'
import AppMenuItem from '@/components/ui/AppMenuItem.vue'
import MenuDivider from '@/components/ui/MenuDivider.vue'
import { useAuthStore } from '@/stores/auth'
import { useDocumentActions } from '@/stores/documentActions'
import type { DocumentItem } from '@/types'

defineProps<{ document: DocumentItem; hideOpen?: boolean }>()
const { t } = useI18n()
const router = useRouter()
const actions = useDocumentActions()
const auth = useAuthStore()
</script>

<template>
  <AppMenu :label="t('documents.actions.menu')">
    <template #trigger="{ toggle, open }">
      <button
        type="button"
        class="grid size-8 place-items-center rounded-md text-ink-subtle transition hover:bg-ink/5 hover:text-ink"
        :aria-label="`${t('documents.actions.menu')} — ${document.name}`"
        aria-haspopup="menu"
        :aria-expanded="open"
        @click.stop.prevent="toggle"
      >
        <MoreVertical :size="17" />
      </button>
    </template>

    <template v-if="document.deleted_at">
      <AppMenuItem :icon="RotateCcw" @select="actions.restore(document)">{{ t('documents.actions.restore') }}</AppMenuItem>
      <MenuDivider />
      <AppMenuItem :icon="Trash2" danger @select="actions.destroy(document)">{{ t('documents.actions.deleteForever') }}</AppMenuItem>
    </template>
    <template v-else>
      <AppMenuItem v-if="!hideOpen" :icon="Eye" @select="router.push(`/documents/${document.id}`)">{{ t('documents.actions.open') }}</AppMenuItem>
      <AppMenuItem v-if="document.kind === 'pdf'" :icon="PenLine" @select="router.push(`/edit/${document.id}`)">{{ t('editor.edit') }}</AppMenuItem>
      <AppMenuItem v-if="document.kind === 'pdf'" :icon="Signature" @select="router.push({ path: `/edit/${document.id}`, query: { tool: 'signature' } })">{{ t('sign.sign') }}</AppMenuItem>
      <AppMenuItem v-if="document.kind === 'pdf'" :icon="ClipboardList" @select="router.push(`/forms/${document.id}`)">{{ t('forms.fill') }}</AppMenuItem>
      <AppMenuItem :icon="Download" @select="actions.download(document)">{{ t('documents.actions.download') }}</AppMenuItem>
      <AppMenuItem :icon="Link2" @select="actions.copyLink(document)">{{ t('documents.actions.copyLink') }}</AppMenuItem>
      <MenuDivider />
      <AppMenuItem :icon="Pencil" @select="actions.openDialog('rename', document)">{{ t('documents.actions.rename') }}</AppMenuItem>
      <template v-if="auth.isMember">
      <AppMenuItem :icon="FolderInput" @select="actions.openDialog('move', document)">{{ t('documents.actions.move') }}</AppMenuItem>
      <AppMenuItem :icon="Tag" @select="actions.openDialog('tags', document)">{{ t('documents.actions.tags') }}</AppMenuItem>
      <AppMenuItem :icon="document.is_favorite ? StarOff : Star" @select="actions.toggleFavorite(document)">
        {{ document.is_favorite ? t('documents.actions.unfavorite') : t('documents.actions.favorite') }}
      </AppMenuItem>
      </template>
      <MenuDivider />
      <AppMenuItem :icon="Trash2" danger @select="actions.trash(document)">{{ t('documents.actions.trash') }}</AppMenuItem>
    </template>
  </AppMenu>
</template>
