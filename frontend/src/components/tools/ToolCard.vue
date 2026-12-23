<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { Star } from 'lucide-vue-next'
import { CATEGORY_META, TOOL_ICONS } from '@/data/tools'
import { useAuthStore } from '@/stores/auth'
import { useLibraryStore } from '@/stores/library'
import type { Tool } from '@/types'

const props = withDefaults(defineProps<{ tool: Tool; compact?: boolean }>(), {})
const { t } = useI18n()
const auth = useAuthStore()
const library = useLibraryStore()

const available = computed(() => props.tool.status === 'available')
const favorite = computed(() => library.favoriteTools.includes(props.tool.slug))
const hint = computed(() =>
  props.tool.status === 'coming_soon'
    ? t('toolStatus.phaseHint', { phase: props.tool.phase })
    : props.tool.status === 'unavailable'
      ? t('toolStatus.unavailableHint')
      : '',
)
</script>

<template>
  <!-- Tools that are not implemented are rendered as non-interactive cards: no fake buttons. -->
  <article
    class="card relative flex gap-3 p-3.5 transition"
    :class="[available ? 'hover:-translate-y-px hover:border-primary-200 hover:shadow-pop' : 'bg-surface/70', compact ? 'items-center' : 'items-start']"
    :aria-disabled="!available || undefined"
    :title="hint || undefined"
  >
    <RouterLink v-if="available" :to="`/tools/${tool.slug}`" class="absolute inset-0 z-[1] rounded-lg" :aria-label="t(`tools.${tool.slug}.name`)" />
    <span class="grid size-10 shrink-0 place-items-center rounded-md" :class="[CATEGORY_META[tool.category].chip, !available && 'opacity-60 grayscale-[35%]']">
      <component :is="TOOL_ICONS[tool.slug]" :size="19" aria-hidden="true" />
    </span>
    <div class="min-w-0 flex-1">
      <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
        <h3 class="text-[13.5px] font-semibold leading-snug" :class="!available && 'text-ink-muted'">{{ t(`tools.${tool.slug}.name`) }}</h3>
        <span v-if="!available" class="shrink-0 rounded-sm bg-canvas px-1.5 py-px text-[10px] font-semibold uppercase tracking-wide text-ink-subtle ring-1 ring-line">
          {{ t(`toolStatus.${tool.status}`) }}
        </span>
      </div>
      <p v-if="!compact" class="mt-0.5 line-clamp-2 text-[13px] text-ink-muted">{{ t(`tools.${tool.slug}.desc`) }}</p>
      <p v-if="!compact && hint" class="mt-1.5 text-xs text-ink-subtle">{{ hint }}</p>
    </div>
    <button
      v-if="auth.isMember"
      type="button"
      class="relative z-10 -mr-1 -mt-1 grid size-8 shrink-0 place-items-center rounded-md transition hover:bg-ink/5"
      :class="favorite ? 'text-amber-400' : 'text-ink-subtle/60 hover:text-ink-muted'"
      :aria-pressed="favorite"
      :aria-label="`${favorite ? t('documents.actions.unfavorite') : t('documents.actions.favorite')} — ${t(`tools.${tool.slug}.name`)}`"
      @click="library.toggleFavoriteTool(tool.slug)"
    >
      <Star :size="15" :class="favorite && 'fill-amber-400'" />
    </button>
  </article>
</template>
