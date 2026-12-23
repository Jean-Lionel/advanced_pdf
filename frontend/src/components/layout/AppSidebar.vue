<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute } from 'vue-router'
import {
  ChevronsLeft, ChevronsRight, Clock, FolderOpen, History, LayoutDashboard, LayoutGrid, Settings, Share2, Shield, Star, Trash2, Workflow, X,
} from 'lucide-vue-next'
import { CATEGORY_META } from '@/data/tools'
import { useFormat } from '@/composables/useFormat'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import type { ToolCategory } from '@/types'
import AppLogo from './AppLogo.vue'

/**
 * Application menu. On desktop (`collapsible`) it can be reduced to an icon rail to give the
 * workspace more room; labels then appear as tooltips. The mobile drawer is always full width.
 */
const props = withDefaults(defineProps<{ collapsible?: boolean }>(), { collapsible: false })

const { t } = useI18n()
const route = useRoute()
const auth = useAuthStore()
const ui = useUiStore()
const { bytes } = useFormat()

const collapsed = computed(() => props.collapsible && ui.sidebarCollapsed)

const main = computed(() => [
  { to: '/dashboard', label: t('nav.dashboard'), icon: LayoutDashboard, exact: true },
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
const storageLabel = computed(() => `${t('nav.storage')} : ${t('nav.storageOf', { used: bytes(storageUsed.value), total: bytes(quota.value) })}`)

// Tooltip for the icon rail. Fixed positioning so it is not clipped by the scrolling menu.
const tip = ref<{ text: string; top: number } | null>(null)
function showTip(event: Event, text: string) {
  if (!collapsed.value) return
  const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()
  tip.value = { text, top: rect.top + rect.height / 2 }
}
function hideTip() {
  tip.value = null
}

const itemClass = computed(() => (collapsed.value ? 'justify-center px-0' : 'gap-3 px-3'))
</script>

<template>
  <aside
    class="flex h-full flex-col bg-navy-900 text-navy-200 transition-[width] duration-200 ease-out"
    :class="collapsed ? 'w-[72px]' : 'w-[264px]'"
    @mouseleave="hideTip"
  >
    <div class="flex h-16 shrink-0 items-center" :class="collapsed ? 'justify-center px-2' : 'justify-between px-5'">
      <RouterLink to="/dashboard" class="rounded-md focus-visible:outline-white" :aria-label="t('nav.dashboard')" @click="ui.drawerOpen = false">
        <AppLogo :compact="collapsed" />
      </RouterLink>
      <button type="button" class="grid size-9 place-items-center rounded-md text-navy-300 hover:bg-navy-800 hover:text-white lg:hidden" :aria-label="t('nav.closeMenu')" @click="ui.drawerOpen = false">
        <X :size="18" />
      </button>
    </div>

    <nav class="flex-1 space-y-6 overflow-y-auto overflow-x-hidden pb-4 pt-2" :class="collapsed ? 'px-2' : 'px-3'" :aria-label="t('nav.workspace')" @scroll.passive="hideTip">
      <ul class="space-y-0.5">
        <li v-for="item in main" :key="item.to">
          <RouterLink
            :to="item.to"
            class="group relative flex h-9 items-center rounded-md text-[13.5px] font-medium transition"
            :class="[itemClass, isActive(item.to, item.exact) ? 'bg-navy-700 text-white' : 'hover:bg-navy-800 hover:text-white']"
            :aria-current="isActive(item.to, item.exact) ? 'page' : undefined"
            :aria-label="collapsed ? item.label : undefined"
            @click="ui.drawerOpen = false"
            @mouseenter="showTip($event, item.label)"
            @focus="showTip($event, item.label)"
            @blur="hideTip"
          >
            <component :is="item.icon" :size="17" class="shrink-0" :class="isActive(item.to, item.exact) ? 'text-primary-400' : 'text-navy-300 group-hover:text-white'" aria-hidden="true" />
            <template v-if="!collapsed">
              <span class="flex-1 truncate">{{ item.label }}</span>
              <span v-if="item.soon" class="rounded-sm bg-navy-800 px-1.5 py-px text-[10px] font-semibold uppercase tracking-wide text-navy-300">{{ t('toolStatus.coming_soon') }}</span>
            </template>
            <span v-else-if="item.soon" class="absolute right-1.5 top-1.5 size-1.5 rounded-full bg-navy-300/60" aria-hidden="true" />
          </RouterLink>
        </li>
      </ul>

      <div>
        <p v-if="!collapsed" class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-navy-300/70">{{ t('nav.toolsSection') }}</p>
        <div v-else class="mx-2 mb-3 h-px bg-navy-800" role="separator" />
        <ul class="space-y-0.5">
          <li v-for="category in categories" :key="category">
            <RouterLink
              :to="{ path: '/tools', query: { category } }"
              class="flex h-9 items-center rounded-md text-[13.5px] transition hover:bg-navy-800 hover:text-white"
              :class="[itemClass, route.path === '/tools' && route.query.category === category && 'bg-navy-800 text-white']"
              :aria-label="collapsed ? t(`categories.${category}`) : undefined"
              @click="ui.drawerOpen = false"
              @mouseenter="showTip($event, t(`categories.${category}`))"
              @focus="showTip($event, t(`categories.${category}`))"
              @blur="hideTip"
            >
              <component :is="CATEGORY_META[category].icon" :size="16" class="shrink-0 text-navy-300" aria-hidden="true" />
              <span v-if="!collapsed" class="truncate">{{ t(`categories.${category}`) }}</span>
            </RouterLink>
          </li>
        </ul>
      </div>
    </nav>

    <div class="shrink-0 space-y-2 border-t border-navy-800" :class="collapsed ? 'px-2 py-3' : 'p-4'">
      <!-- Storage -->
      <div v-if="auth.user && !collapsed">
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
      <div
        v-else-if="auth.user"
        class="mx-auto grid size-9 place-items-center rounded-full"
        :style="{ background: `conic-gradient(#7c5cff ${Math.max(percent, storageUsed ? 3 : 0) * 3.6}deg, #1c2a55 0deg)` }"
        role="progressbar"
        tabindex="0"
        :aria-valuenow="Math.round(percent)"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="storageLabel"
        @mouseenter="showTip($event, storageLabel)"
        @focus="showTip($event, storageLabel)"
        @blur="hideTip"
      >
        <span class="grid size-6 place-items-center rounded-full bg-navy-900 text-[9px] font-semibold tabular-nums text-navy-200">{{ Math.round(percent) }}%</span>
      </div>

      <RouterLink
        to="/settings"
        class="flex h-9 items-center rounded-md text-[13.5px] font-medium transition"
        :class="[itemClass, isActive('/settings') ? 'bg-navy-700 text-white' : 'hover:bg-navy-800 hover:text-white']"
        :aria-label="collapsed ? t('nav.settings') : undefined"
        @click="ui.drawerOpen = false"
        @mouseenter="showTip($event, t('nav.settings'))"
        @focus="showTip($event, t('nav.settings'))"
        @blur="hideTip"
      >
        <Settings :size="17" class="shrink-0 text-navy-300" aria-hidden="true" />
        <span v-if="!collapsed">{{ t('nav.settings') }}</span>
      </RouterLink>

      <!-- Collapse / expand (desktop only) -->
      <button
        v-if="collapsible"
        type="button"
        class="hidden h-9 w-full items-center rounded-md text-[13px] text-navy-300 transition hover:bg-navy-800 hover:text-white lg:flex"
        :class="itemClass"
        :aria-label="collapsed ? t('nav.expandMenu') : t('nav.collapseMenu')"
        :aria-expanded="!collapsed"
        @click="hideTip(); ui.toggleSidebar()"
        @mouseenter="showTip($event, t('nav.expandMenu'))"
        @focus="showTip($event, t('nav.expandMenu'))"
        @blur="hideTip"
      >
        <component :is="collapsed ? ChevronsRight : ChevronsLeft" :size="17" class="shrink-0" aria-hidden="true" />
        <span v-if="!collapsed">{{ t('nav.collapseMenu') }}</span>
      </button>
    </div>

    <!-- Rail tooltip -->
    <Transition enter-active-class="transition duration-100" enter-from-class="opacity-0 -translate-x-1" leave-active-class="transition duration-75" leave-to-class="opacity-0">
      <div
        v-if="collapsed && tip"
        class="pointer-events-none fixed left-[80px] z-[80] -translate-y-1/2 whitespace-nowrap rounded-md bg-navy-950 px-2.5 py-1.5 text-xs font-medium text-white shadow-pop"
        :style="{ top: `${tip.top}px` }"
        role="tooltip"
      >
        {{ tip.text }}
      </div>
    </Transition>
  </aside>
</template>
