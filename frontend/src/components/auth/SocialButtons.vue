<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { authApi } from '@/api'
import { safeRedirect } from '@/lib/redirect'
import type { SocialProvider } from '@/types'

/** Google / GitHub sign-in. Only providers configured on the server are shown. */
const { t, locale } = useI18n()
const route = useRoute()
const providers = ref<SocialProvider[]>([])
authApi.providers().then((list) => (providers.value = list), () => undefined)

const query = computed(() => new URLSearchParams({ redirect: safeRedirect(route.query.redirect), locale: locale.value }).toString())
</script>

<template>
  <div v-if="providers.length" class="space-y-2.5">
    <a
      v-for="provider in providers"
      :key="provider"
      :href="`/api/auth/${provider}/redirect?${query}`"
      class="flex h-11 w-full items-center justify-center gap-3 rounded-md border border-line-strong bg-surface text-[15px] font-medium transition hover:bg-canvas"
    >
      <svg v-if="provider === 'google'" viewBox="0 0 24 24" class="size-5" aria-hidden="true">
        <path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.5h6.500a5.500 5.500 0 0 1-2.400 3.600v3h3.900c2.300-2.100 3.500-5.200 3.500-8.800z" />
        <path fill="#34A853" d="M12 24c3.200 0 6-1.100 8-2.900l-3.900-3c-1.100.7-2.500 1.200-4.100 1.200-3.100 0-5.800-2.100-6.700-5H1.300v3.100A12 12 0 0 0 12 24z" />
        <path fill="#FBBC05" d="M5.300 14.300a7.200 7.200 0 0 1 0-4.600V6.600h-4a12 12 0 0 0 0 10.800l4-3.100z" />
        <path fill="#EA4335" d="M12 4.800c1.800 0 3.300.6 4.600 1.800L20 3.100A12 12 0 0 0 1.300 6.600l4 3.100c.9-2.900 3.600-4.900 6.700-4.900z" />
      </svg>
      <svg v-else viewBox="0 0 16 16" class="size-5" fill="currentColor" aria-hidden="true">
        <path d="M8 0C3.580 0 0 3.580 0 8c0 3.540 2.290 6.530 5.470 7.590.4.070.55-.17.55-.38 0-.19-.01-.82-.01-1.490-2.010.37-2.530-.49-2.690-.94-.09-.23-.48-.94-.82-1.130-.28-.15-.68-.52-.01-.53.63-.01 1.080.58 1.230.82.72 1.210 1.870.87 2.330.66.07-.52.28-.87.51-1.070-1.780-.2-3.640-.89-3.640-3.950 0-.87.31-1.590.82-2.150-.08-.2-.36-1.020.08-2.120 0 0 .67-.21 2.200.82a7.600 7.600 0 0 1 4 0c1.530-1.040 2.200-.82 2.200-.82.44 1.100.16 1.920.08 2.120.51.56.82 1.270.82 2.150 0 3.070-1.870 3.750-3.650 3.950.29.25.54.73.54 1.480 0 1.070-.01 1.930-.01 2.200 0 .21.15.46.55.38A8 8 0 0 0 16 8c0-4.420-3.580-8-8-8z" />
      </svg>
      {{ provider === 'google' ? t('auth.withGoogle') : t('auth.withGithub') }}
    </a>
    <p class="flex items-center gap-3 pt-2 text-xs text-ink-muted before:h-px before:flex-1 before:bg-line after:h-px after:flex-1 after:bg-line">{{ t('auth.orEmail') }}</p>
  </div>
</template>
