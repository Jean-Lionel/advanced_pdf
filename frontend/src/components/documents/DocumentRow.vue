<script setup lang="ts">
import { RouterLink } from 'vue-router'
import { Star } from 'lucide-vue-next'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import TagChip from '@/components/ui/TagChip.vue'
import { useFormat } from '@/composables/useFormat'
import type { DocumentItem } from '@/types'
import DocumentActionsMenu from './DocumentActionsMenu.vue'
import DocumentThumb from './DocumentThumb.vue'

defineProps<{ document: DocumentItem }>()
const { bytes, relative, dateTime } = useFormat()
</script>

<template>
  <tr class="group border-b border-line last:border-0 hover:bg-canvas/70">
    <td class="py-2.5 pl-4 pr-3">
      <div class="flex min-w-0 items-center gap-3">
        <DocumentThumb :document="document" size="sm" />
        <div class="min-w-0">
          <component
            :is="document.deleted_at ? 'span' : RouterLink"
            :to="document.deleted_at ? undefined : `/documents/${document.id}`"
            class="flex items-center gap-1.5 truncate text-[13px] font-medium"
            :class="!document.deleted_at && 'hover:text-primary-600'"
            :title="document.name"
          >
            <span class="truncate">{{ document.name }}</span>
            <Star v-if="document.is_favorite" :size="13" class="shrink-0 fill-amber-400 text-amber-400" />
          </component>
          <div v-if="document.tags.length" class="mt-1 flex gap-1">
            <TagChip v-for="tag in document.tags.slice(0, 3)" :key="tag.id" :name="tag.name" :color="tag.color" />
          </div>
        </div>
      </div>
    </td>
    <td class="hidden px-3 text-[13px] tabular-nums text-ink-muted md:table-cell">{{ bytes(document.size_bytes) }}</td>
    <td class="hidden px-3 text-[13px] tabular-nums text-ink-muted md:table-cell">{{ document.page_count ?? '—' }}</td>
    <td class="hidden px-3 text-[13px] text-ink-muted sm:table-cell" :title="dateTime(document.deleted_at ?? document.updated_at)">{{ relative(document.deleted_at ?? document.updated_at) }}</td>
    <td class="hidden px-3 lg:table-cell"><StatusBadge :status="document.status" /></td>
    <td class="w-12 py-2.5 pr-3 text-right">
      <DocumentActionsMenu :document="document" />
    </td>
  </tr>
</template>
