<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, RouterView } from 'vue-router'
import { Check, Languages, ShieldCheck } from 'lucide-vue-next'
import AppLogo from '@/components/layout/AppLogo.vue'
import { setLocale } from '@/i18n'

const { t, tm, rt, locale } = useI18n()
const points = computed(() => (tm('auth.panelPoints') as unknown[]).map((p) => rt(p as never)))
</script>

<template>
  <div class="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
    <div class="flex flex-col px-4 py-6 sm:px-10">
      <div class="flex items-center justify-between">
        <RouterLink to="/" :aria-label="t('home.back')"><AppLogo :dark="false" /></RouterLink>
        <button type="button" class="inline-flex h-9 items-center gap-2 rounded-md px-3 text-[13px] font-medium text-ink-muted hover:bg-ink/5 hover:text-ink" @click="setLocale(locale === 'fr' ? 'en' : 'fr')">
          <Languages :size="16" />
          {{ locale === 'fr' ? 'English' : 'Français' }}
        </button>
      </div>
      <div class="flex flex-1 items-center justify-center py-10">
        <div class="w-full max-w-[400px]">
          <RouterView />
        </div>
      </div>
      <p class="flex items-center justify-center gap-2 text-center text-xs text-ink-subtle">
        <ShieldCheck :size="14" class="shrink-0" />
        {{ t('auth.privacy') }}
      </p>
    </div>

    <aside class="relative hidden overflow-hidden bg-navy-900 lg:block" aria-hidden="true">
      <div class="absolute -right-32 -top-32 size-[520px] rounded-full bg-primary-600/25 blur-3xl" />
      <div class="absolute -bottom-40 -left-20 size-[460px] rounded-full bg-accent-500/20 blur-3xl" />
      <div class="relative flex h-full flex-col justify-center px-14 xl:px-20">
        <p class="text-[13px] font-semibold uppercase tracking-[0.2em] text-primary-200">Advanced PDF</p>
        <h2 class="mt-3 max-w-md text-[34px] font-semibold leading-tight tracking-tight text-white">{{ t('auth.panelTitle') }}</h2>
        <p class="mt-3 max-w-md text-[15px] text-navy-200">{{ t('app.slogan') }}</p>
        <ul class="mt-8 space-y-3">
          <li v-for="point in points" :key="point" class="flex items-center gap-3 text-[15px] text-navy-200">
            <span class="grid size-6 place-items-center rounded-full bg-primary-500/20 text-primary-200"><Check :size="14" /></span>
            {{ point }}
          </li>
        </ul>

        <!-- Product sketch: a document card with page thumbnails -->
        <div class="mt-12 w-full max-w-lg rounded-xl border border-white/10 bg-white/5 p-4 shadow-2xl backdrop-blur">
          <div class="mb-3 flex items-center gap-2">
            <span class="size-2.5 rounded-full bg-white/20" /><span class="size-2.5 rounded-full bg-white/20" /><span class="size-2.5 rounded-full bg-white/20" />
            <span class="ml-3 h-2 w-40 rounded-full bg-white/15" />
          </div>
          <div class="grid grid-cols-4 gap-3">
            <div v-for="n in 4" :key="n" class="aspect-[3/4] rounded-md bg-white p-2" :class="n === 2 && 'ring-2 ring-primary-400 ring-offset-2 ring-offset-navy-900'">
              <div class="h-1.5 w-3/4 rounded-full bg-slate-300" />
              <div v-for="l in 5" :key="l" class="mt-1.5 h-1 rounded-full bg-slate-200" :style="{ width: `${90 - l * 9}%` }" />
              <div v-if="n === 3" class="mt-3 h-4 w-3/4 rounded-sm bg-accent-500/30" />
            </div>
          </div>
        </div>
      </div>
    </aside>
  </div>
</template>
