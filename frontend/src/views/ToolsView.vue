<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { Search, SearchX } from 'lucide-vue-next'
import ToolCard from '@/components/tools/ToolCard.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { CATEGORY_META } from '@/data/tools'
import { useLibraryStore } from '@/stores/library'
import type { ToolCategory } from '@/types'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const library = useLibraryStore()
const query = ref('')

const activeCategory = computed(() => (typeof route.query.category === 'string' ? (route.query.category as ToolCategory) : null))

function selectCategory(category: ToolCategory | null) {
  void router.replace({ query: category ? { category } : {} })
}

const normalized = (s: string) => s.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()

const groups = computed(() => {
  const q = normalized(query.value.trim())
  return library.categories
    .filter((category) => !activeCategory.value || category === activeCategory.value)
    .map((category) => ({
      category,
      tools: library.tools
        .filter((tool) => tool.category === category)
        .filter((tool) => !q || normalized(`${t(`tools.${tool.slug}.name`)} ${t(`tools.${tool.slug}.desc`)}`).includes(q)),
    }))
    .filter((group) => group.tools.length)
})

const favorites = computed(() => library.tools.filter((tool) => library.favoriteTools.includes(tool.slug)))
const availableCount = computed(() => library.tools.filter((tool) => tool.status === 'available').length)
</script>

<template>
  <div class="mx-auto max-w-[1280px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h1 class="page-title">{{ t('nav.tools') }}</h1>
        <p class="mt-1 text-ink-muted">{{ t('toolStatus.summary', { total: library.tools.length, available: availableCount }) }}</p>
      </div>
      <div class="relative sm:w-72">
        <Search :size="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-subtle" />
        <input v-model="query" type="search" class="field pl-9" :placeholder="t('common.search')" :aria-label="t('common.search')" />
      </div>
    </header>

    <!-- Category filter -->
    <nav class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" :aria-label="t('nav.toolsSection')">
      <button
        type="button"
        class="h-8 shrink-0 rounded-full px-3.5 text-[13px] font-medium transition"
        :class="!activeCategory ? 'bg-navy-900 text-white' : 'bg-surface text-ink-muted ring-1 ring-line hover:text-ink'"
        @click="selectCategory(null)"
      >
        {{ t('common.all') }}
      </button>
      <button
        v-for="category in library.categories"
        :key="category"
        type="button"
        class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium transition"
        :class="activeCategory === category ? 'bg-navy-900 text-white' : 'bg-surface text-ink-muted ring-1 ring-line hover:text-ink'"
        @click="selectCategory(category)"
      >
        <component :is="CATEGORY_META[category].icon" :size="14" />
        {{ t(`categories.${category}`) }}
      </button>
    </nav>

    <section v-if="favorites.length && !activeCategory && !query" class="mt-8">
      <h2 class="section-title mb-3">{{ t('nav.favorites') }}</h2>
      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
        <ToolCard v-for="tool in favorites" :key="tool.slug" :tool="tool" compact />
      </div>
    </section>

    <section v-for="group in groups" :key="group.category" class="mt-8" :aria-labelledby="`cat-${group.category}`">
      <div class="mb-3 flex items-center gap-3">
        <span class="grid size-8 place-items-center rounded-md" :class="CATEGORY_META[group.category].chip">
          <component :is="CATEGORY_META[group.category].icon" :size="16" />
        </span>
        <div>
          <h2 :id="`cat-${group.category}`" class="section-title leading-tight">{{ t(`categories.${group.category}`) }}</h2>
          <p class="text-[13px] text-ink-muted">{{ t(`categoryDescriptions.${group.category}`) }}</p>
        </div>
      </div>
      <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
        <ToolCard v-for="tool in group.tools" :key="tool.slug" :tool="tool" />
      </div>
    </section>

    <div v-if="library.toolsLoaded && !groups.length" class="card mt-8">
      <EmptyState :icon="SearchX" :title="t('documents.empty.search')" :text="t('documents.empty.searchText')" />
    </div>
  </div>
</template>
