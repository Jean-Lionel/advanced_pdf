<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { LockKeyhole } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import SocialButtons from '@/components/auth/SocialButtons.vue'
import { toApiError } from '@/api/http'
import { safeRedirect } from '@/lib/redirect'
import { useAuthStore } from '@/stores/auth'

const { t, te } = useI18n()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const form = reactive({ email: '', password: '', remember: true })
const errors = ref<Record<string, string[]>>({})
const message = ref('')
const socialError = typeof route.query.error === 'string' && te(`auth.errors.${route.query.error}`) ? t(`auth.errors.${route.query.error}`) : ''
const loading = ref(false)

async function submit() {
  loading.value = true
  errors.value = {}
  message.value = ''
  try {
    await auth.login(form.email, form.password, form.remember)
    await router.push(safeRedirect(route.query.redirect))
  } catch (error) {
    const apiError = toApiError(error, t('common.genericError'))
    errors.value = apiError.errors
    if (!Object.keys(apiError.errors).length) message.value = apiError.message
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="space-y-5">
    <section class="rounded-2xl border border-line bg-surface p-6 shadow-[0_24px_70px_-40px_rgba(15,23,42,0.32)] sm:p-8" aria-labelledby="login-title">
      <div class="mb-6 flex items-center gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary-50 text-primary-600">
          <LockKeyhole :size="18" aria-hidden="true" />
        </span>
        <span class="text-xs font-semibold uppercase tracking-[0.12em] text-primary-700">{{ t('auth.loginEyebrow') }}</span>
      </div>

      <h1 id="login-title" class="page-title text-[28px]">{{ t('auth.loginTitle') }}</h1>
      <p class="mt-2 text-sm leading-6 text-ink-muted">{{ t('auth.loginSubtitle') }}</p>

      <p v-if="socialError" class="mt-5 rounded-lg border border-danger/15 bg-danger-50 px-3.5 py-3 text-[13px] text-red-700" role="alert">{{ socialError }}</p>
      <p v-if="auth.isGuest" class="mt-5 rounded-lg bg-primary-50 px-3.5 py-3 text-[13px] text-primary-700">{{ t('guest.keepFiles') }}</p>
      <SocialButtons class="mt-6" />

      <form class="mt-6 space-y-5" novalidate @submit.prevent="submit">
        <p v-if="message" class="rounded-lg border border-danger/15 bg-danger-50 px-3.5 py-3 text-[13px] text-red-700" role="alert">{{ message }}</p>
        <AppInput v-model="form.email" :label="t('auth.email')" type="email" autocomplete="email" required autofocus :error="errors.email" />
        <div>
          <AppInput v-model="form.password" :label="t('auth.password')" type="password" autocomplete="current-password" required :error="errors.password" />
          <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <label class="inline-flex items-center gap-2 text-[13px] text-ink-muted">
              <input v-model="form.remember" type="checkbox" class="size-4 rounded border-line-strong accent-primary-600" />
              {{ t('auth.remember') }}
            </label>
            <RouterLink to="/forgot-password" class="text-[13px] font-semibold text-primary-600 transition hover:text-primary-700">{{ t('auth.forgot') }}</RouterLink>
          </div>
        </div>
        <AppButton type="submit" size="lg" block :loading="loading">{{ t('auth.submitLogin') }}</AppButton>
      </form>
    </section>

    <p class="text-center text-[13px] text-ink-muted">
      {{ t('auth.noAccount') }}
      <RouterLink :to="{ path: '/register', query: route.query.redirect ? { redirect: route.query.redirect } : {} }" class="font-semibold text-primary-600 transition hover:text-primary-700">{{ t('auth.signUp') }}</RouterLink>
    </p>
  </div>
</template>
