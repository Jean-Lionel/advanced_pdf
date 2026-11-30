<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { Star } from 'lucide-vue-next'
import TagChip from '@/components/ui/TagChip.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import { useFormat } from '@/composables/useFormat'
import type { DocumentItem } from '@/types'
import DocumentActionsMenu from './DocumentActionsMenu.vue'
import DocumentThumb from './DocumentThumb.vue'

defineProps<{ document: DocumentItem }>()
const { t } = useI18n()
const { bytes, relative } = useFormat()
</script>

<template>
  <article class="card group relative flex flex-col transition hover:-translate-y-px hover:border-line-strong hover:shadow-pop">
    <RouterLink
      :to="document.deleted_at ? '' : `/documents/${document.id}`"
      class="absolute inset-0 z-[1]"
      :class="document.deleted_at && 'pointer-events-none'"
      :aria-label="document.name"
    />
    <DocumentThumb :document="document" />
    <div class="relative flex flex-1 flex-col gap-1.5 border-t border-line p-3">
      <div class="flex items-start gap-1">
        <h3 class="line-clamp-2 flex-1 break-words text-[13px] font-semibold leading-snug" :title="document.name">{{ document.name }}</h3>
        <div class="relative z-10 -mr-1.5 -mt-1">
          <DocumentActionsMenu :document="document" />
        </div>
      </div>
      <p class="flex flex-wrap items-center gap-x-1.5 text-xs tabular-nums text-ink-subtle">
        <span>{{ bytes(document.size_bytes) }}</span>
        <template v-if="document.page_count"><span aria-hidden="true">·</span><span>{{ t('common.pages', { n: document.page_count }, document.page_count) }}</span></template>
        <span aria-hidden="true">·</span>
        <span>{{ relative(document.deleted_at ?? document.updated_at) }}</span>
      </p>
      <div v-if="document.tags.length || document.status !== 'uploaded'" class="mt-auto flex flex-wrap items-center gap-1 pt-1">
        <StatusBadge v-if="document.status !== 'uploaded'" :status="document.status" />
        <TagChip v-for="tag in document.tags.slice(0, 3)" :key="tag.id" :name="tag.name" :color="tag.color" />
      </div>
    </div>
    <Star v-if="document.is_favorite" :size="15" class="absolute left-2.5 top-2.5 fill-amber-400 text-amber-400" :aria-label="t('nav.favorites')" />
  </article>
</template>
