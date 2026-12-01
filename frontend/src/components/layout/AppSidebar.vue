<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute } from 'vue-router'
import {
  Clock, FolderOpen, History, LayoutDashboard, LayoutGrid, Settings, Share2, Shield, Star, Trash2, Workflow, X,
} from 'lucide-vue-next'
import { CATEGORY_META } from '@/data/tools'
import { useFormat } from '@/composables/useFormat'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import type { ToolCategory } from '@/types'
import AppLogo from './AppLogo.vue'

const { t } = useI18n()
const route = useRoute()
const auth = useAuthStore()
const ui = useUiStore()
const { bytes } = useFormat()

const main = computed(() => [
  { to: '/', label: t('nav.dashboard'), icon: LayoutDashboard, exact: true },
  { to: '/tools', label: t('nav.tools'), icon: LayoutGrid },
  { to: '/documents', label: t('nav.documents'), icon: FolderOpen },
  { to: '/recent', label: t('nav.recent'), icon: Clock },
  { to: '/favorites', label: t('nav.favorites'), icon: Star },
  { to: '/shared', label: t('nav.shared'), icon: Share2, soon: true },
  { to: '/history', label: t('nav.history'), icon: History },
  { to: '/workflows', label: t('nav.workflows'), icon: Workflow },
  ...(auth.user?.role === 'admin' ? [{ to: '/admin', label: t('nav.admin'), icon: Shield }] : []),
  { to: '/trash', label: t('nav.trash'), icon: Trash2 },
])

const categories: ToolCategory[] = ['edit-sign', 'organize', 'convert', 'optimize', 'security', 'other']

function isActive(to: string, exact = false) {
  return exact ? route.path === to : route.path === to || route.path.startsWith(`${to}/`)
}

const quota = computed(() => auth.user?.plan.storage_quota_bytes ?? 0)
const storageUsed = computed(() => auth.user?.plan.storage_used_bytes ?? 0)
const percent = computed(() => (quota.value ? Math.min(100, (storageUsed.value / quota.value) * 100) : 0))
</script>

<template>
  <aside class="flex h-full w-[264px] flex-col bg-navy-900 text-navy-200">
    <div class="flex h-16 shrink-0 items-center justify-between px-5">
      <RouterLink to="/" class="rounded-md focus-visible:outline-white" @click="ui.drawerOpen = false">
        <AppLogo />
      </RouterLink>
      <button type="button" class="grid size-9 place-items-center rounded-md text-navy-300 hover:bg-navy-800 hover:text-white lg:hidden" :aria-label="t('nav.closeMenu')" @click="ui.drawerOpen = false">
        <X :size="18" />
      </button>
    </div>

    <nav class="flex-1 space-y-6 overflow-y-auto px-3 pb-4 pt-2" :aria-label="t('nav.workspace')">
      <ul class="space-y-0.5">
        <li v-for="item in main" :key="item.to">
          <RouterLink
            :to="item.to"
            class="group flex h-9 items-center gap-3 rounded-md px-3 text-[13.5px] font-medium transition"
            :class="isActive(item.to, item.exact) ? 'bg-navy-700 text-white' : 'hover:bg-navy-800 hover:text-white'"
            :aria-current="isActive(item.to, item.exact) ? 'page' : undefined"
            @click="ui.drawerOpen = false"
          >
            <component :is="item.icon" :size="17" :class="isActive(item.to, item.exact) ? 'text-primary-400' : 'text-navy-300 group-hover:text-white'" aria-hidden="true" />
            <span class="flex-1">{{ item.label }}</span>
            <span v-if="item.soon" class="rounded-sm bg-navy-800 px-1.5 py-px text-[10px] font-semibold uppercase tracking-wide text-navy-300">{{ t('toolStatus.coming_soon') }}</span>
          </RouterLink>
        </li>
      </ul>

      <div>
        <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-navy-300/70">{{ t('nav.toolsSection') }}</p>
        <ul class="space-y-0.5">
          <li v-for="category in categories" :key="category">
            <RouterLink
              :to="{ path: '/tools', query: { category } }"
              class="flex h-9 items-center gap-3 rounded-md px-3 text-[13.5px] transition hover:bg-navy-800 hover:text-white"
              :class="route.path === '/tools' && route.query.category === category && 'bg-navy-800 text-white'"
              @click="ui.drawerOpen = false"
            >
              <component :is="CATEGORY_META[category].icon" :size="16" class="text-navy-300" aria-hidden="true" />
              {{ t(`categories.${category}`) }}
            </RouterLink>
          </li>
        </ul>
      </div>
    </nav>

    <div class="shrink-0 space-y-3 border-t border-navy-800 p-4">
      <div v-if="auth.user">
        <div class="mb-1.5 flex items-center justify-between text-xs">
          <span class="font-medium text-navy-200">{{ t('nav.storage') }}</span>
          <span class="rounded-sm bg-accent-500/15 px-1.5 py-px text-[10px] font-semibold uppercase tracking-wide text-accent-100">{{ t(`plans.${auth.user.plan.tier}`) }}</span>
        </div>
        <div class="h-1.5 overflow-hidden rounded-full bg-navy-800" role="progressbar" :aria-valuenow="Math.round(percent)" aria-valuemin="0" aria-valuemax="100" :aria-label="t('nav.storage')">
          <div class="h-full rounded-full bg-gradient-to-r from-primary-500 to-accent-500 transition-all" :style="{ width: `${Math.max(percent, storageUsed ? 2 : 0)}%` }" />
        </div>
        <p class="mt-1.5 text-xs tabular-nums text-navy-300">
          {{ t('nav.storageOf', { used: bytes(storageUsed), total: bytes(quota) }) }}
        </p>
      </div>
      <RouterLink
        to="/settings"
        class="flex h-9 items-center gap-3 rounded-md px-3 text-[13.5px] font-medium transition"
        :class="isActive('/settings') ? 'bg-navy-700 text-white' : 'hover:bg-navy-800 hover:text-white'"
        @click="ui.drawerOpen = false"
      >
        <Settings :size="17" class="text-navy-300" aria-hidden="true" />
        {{ t('nav.settings') }}
      </RouterLink>
    </div>
  </aside>
</template>
