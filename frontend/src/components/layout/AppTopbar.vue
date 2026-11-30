<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { Check, ChevronDown, Languages, LogOut, Menu, Search, Settings, Upload } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppMenu from '@/components/ui/AppMenu.vue'
import AppMenuItem from '@/components/ui/AppMenuItem.vue'
import MenuDivider from '@/components/ui/MenuDivider.vue'
import { profileApi } from '@/api'
import { setLocale, SUPPORTED_LOCALES } from '@/i18n'
import { useAuthStore } from '@/stores/auth'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import type { Locale } from '@/types'

const emit = defineEmits<{ upload: [] }>()
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()
const library = useLibraryStore()

const query = ref(typeof route.query.q === 'string' ? route.query.q : '')
watch(() => route.query.q, (q) => (query.value = typeof q === 'string' ? q : ''))

function search() {
  const q = query.value.trim()
  const target = ['/documents', '/recent', '/favorites', '/trash'].includes(route.path) ? route.path : '/documents'
  void router.push({ path: target, query: { ...(target === route.path ? route.query : {}), q: q || undefined } })
}

async function changeLocale(value: Locale) {
  setLocale(value)
  if (auth.user && auth.user.locale !== value) {
    try {
      auth.setUser(await profileApi.update({ locale: value }))
    } catch {
      /* the UI language still changes locally */
    }
  }
}

async function logout() {
  await auth.logout()
  library.reset()
  await router.push('/login')
}
</script>

<template>
  <header class="sticky top-0 z-30 flex h-16 shrink-0 items-center gap-3 border-b border-line bg-surface/90 px-4 backdrop-blur sm:px-6 lg:px-8">
    <AppButton class="lg:hidden" variant="ghost" icon-only :icon="Menu" :label="t('nav.openMenu')" @click="ui.drawerOpen = true" />

    <form class="relative min-w-0 flex-1 sm:max-w-md" role="search" @submit.prevent="search">
      <Search :size="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-subtle" aria-hidden="true" />
      <input
        v-model="query"
        type="search"
        class="field h-9 border-transparent bg-canvas pl-9 focus:bg-surface"
        :placeholder="t('nav.searchPlaceholder')"
        :aria-label="t('common.search')"
      />
    </form>

    <div class="ml-auto flex items-center gap-1.5 sm:gap-2">
      <AppButton :icon="Upload" @click="emit('upload')">
        <span class="hidden sm:inline">{{ t('nav.upload') }}</span>
      </AppButton>

      <AppMenu :label="t('nav.language')" width="w-40">
        <template #trigger="{ toggle, open }">
          <AppButton variant="ghost" icon-only :icon="Languages" :label="t('nav.language')" aria-haspopup="menu" :aria-expanded="open" @click="toggle" />
        </template>
        <AppMenuItem v-for="code in SUPPORTED_LOCALES" :key="code" @select="changeLocale(code)">
          <span class="flex-1">{{ code === 'fr' ? 'Français' : 'English' }}</span>
          <Check v-if="locale === code" :size="15" class="text-primary-600" />
        </AppMenuItem>
      </AppMenu>

      <AppMenu v-if="auth.user" :label="auth.user.name">
        <template #trigger="{ toggle, open }">
          <button type="button" class="flex items-center gap-2 rounded-md p-1 pr-1.5 hover:bg-ink/5" aria-haspopup="menu" :aria-expanded="open" @click="toggle">
            <span class="grid size-8 place-items-center rounded-full bg-gradient-to-br from-primary-500 to-accent-500 text-xs font-semibold text-white">{{ auth.initials }}</span>
            <ChevronDown :size="14" class="hidden text-ink-subtle sm:block" />
          </button>
        </template>
        <div class="px-2.5 pb-2 pt-1.5">
          <p class="truncate text-[13px] font-semibold">{{ auth.user.name }}</p>
          <p class="truncate text-xs text-ink-muted">{{ auth.user.email }}</p>
        </div>
        <MenuDivider />
        <AppMenuItem :icon="Settings" @select="router.push('/settings')">{{ t('nav.settings') }}</AppMenuItem>
        <AppMenuItem :icon="LogOut" @select="logout">{{ t('nav.logout') }}</AppMenuItem>
      </AppMenu>
    </div>
  </header>
</template>
