<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import { Clock, Languages, Trash2 } from 'lucide-vue-next'
import DocumentDialogs from '@/components/documents/DocumentDialogs.vue'
import AppLogo from '@/components/layout/AppLogo.vue'
import AppButton from '@/components/ui/AppButton.vue'
import { useGuestLimits } from '@/composables/useGuestLimits'
import { setLocale } from '@/i18n'
import { useAuthStore } from '@/stores/auth'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'

/** Frame for people without an account: the home page and the tools. */
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const library = useLibraryStore()
const ui = useUiStore()
const { retention } = useGuestLimits()

void library.loadTools()

/** After signing in, come back to the tool in progress. */
const authQuery = computed(() => (route.name === 'home' ? {} : { redirect: route.fullPath }))
/** The viewer and the editors fill the window. */
const fullHeight = computed(() => ['document', 'editor', 'forms'].includes(String(route.name)))

async function deleteFiles() {
  const ok = await ui.confirm({ title: t('guest.deleteTitle'), message: t('guest.deleteMessage'), confirmLabel: t('guest.deleteNow'), danger: true })
  if (!ok) return
  await auth.logout()
  ui.toast(t('guest.deleted'))
  await router.push('/')
}

/** A file dropped next to its target must not replace the page. */
function keepPage(event: DragEvent) {
  if (Array.from(event.dataTransfer?.types ?? []).includes('Files')) event.preventDefault()
}
onMounted(() => {
  window.addEventListener('dragover', keepPage)
  window.addEventListener('drop', keepPage)
})
onBeforeUnmount(() => {
  window.removeEventListener('dragover', keepPage)
  window.removeEventListener('drop', keepPage)
})
</script>

<template>
  <div class="flex min-h-dvh flex-col">
    <header class="sticky top-0 z-30 h-16 shrink-0 bg-navy-900 text-white">
      <div class="mx-auto flex h-full max-w-[1280px] items-center gap-2 px-4 sm:px-6 lg:px-8">
        <RouterLink to="/" class="rounded-md focus-visible:outline-white" :aria-label="t('home.back')"><AppLogo /></RouterLink>
        <RouterLink to="/tools" class="ml-4 hidden rounded-md px-3 py-2 text-sm font-medium text-navy-200 hover:text-white md:block">{{ t('nav.tools') }}</RouterLink>

        <div class="ml-auto flex items-center gap-1 sm:gap-2">
          <template v-if="auth.isGuest">
            <span class="hidden items-center gap-1.5 text-xs text-navy-200 lg:inline-flex"><Clock :size="14" />{{ t('guest.retention', { time: retention }) }}</span>
            <button type="button" class="inline-flex h-9 items-center gap-1.5 rounded-md px-2.5 text-[13px] font-medium text-navy-200 hover:bg-white/10 hover:text-white" :aria-label="t('guest.deleteNow')" :title="t('guest.deleteNow')" @click="deleteFiles">
              <Trash2 :size="16" /><span class="hidden xl:inline">{{ t('guest.deleteNow') }}</span>
            </button>
          </template>
          <button type="button" class="inline-flex h-9 items-center gap-1.5 rounded-md px-2.5 text-[13px] font-medium text-navy-200 hover:bg-white/10 hover:text-white" :aria-label="t('nav.language')" @click="setLocale(locale === 'fr' ? 'en' : 'fr')">
            <Languages :size="16" /><span class="hidden sm:inline">{{ locale === 'fr' ? 'English' : 'Français' }}</span>
          </button>
          <RouterLink :to="{ path: '/login', query: authQuery }" class="whitespace-nowrap rounded-md px-2.5 py-2 text-[13px] font-medium text-white hover:bg-white/10">{{ t('auth.signIn') }}</RouterLink>
          <AppButton class="max-sm:hidden" :to="{ path: '/register', query: authQuery }">{{ t('auth.signUp') }}</AppButton>
        </div>
      </div>
    </header>

    <main class="min-w-0 flex-1"><RouterView /></main>

    <footer v-if="!fullHeight" class="border-t border-line bg-surface">
      <div class="mx-auto flex max-w-[1280px] flex-col gap-2 px-4 py-6 text-[13px] text-ink-muted sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
        <a href="https://advanceditb.com/" target="_blank" rel="noopener" class="font-medium hover:text-primary-600">{{ t('home.by') }}</a>
        <span v-if="library.guestLimits">{{ t('guest.retention', { time: retention }) }}</span>
      </div>
    </footer>
    <DocumentDialogs />
  </div>
</template>
