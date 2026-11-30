<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import { toApiError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'

const { t } = useI18n()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const form = reactive({ email: '', password: '', remember: true })
const errors = ref<Record<string, string[]>>({})
const message = ref('')
const loading = ref(false)

async function submit() {
  loading.value = true
  errors.value = {}
  message.value = ''
  try {
    await auth.login(form.email, form.password, form.remember)
    const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') && !route.query.redirect.startsWith('//')
      ? route.query.redirect
      : '/'
    await router.push(redirect)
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
  <div>
    <h1 class="page-title">{{ t('auth.loginTitle') }}</h1>
    <p class="mt-1.5 text-ink-muted">{{ t('auth.loginSubtitle') }}</p>

    <form class="mt-8 space-y-4" novalidate @submit.prevent="submit">
      <p v-if="message" class="rounded-md bg-danger-50 px-3 py-2.5 text-[13px] text-red-700" role="alert">{{ message }}</p>
      <AppInput v-model="form.email" :label="t('auth.email')" type="email" autocomplete="email" required autofocus :error="errors.email" />
      <div>
        <AppInput v-model="form.password" :label="t('auth.password')" type="password" autocomplete="current-password" required :error="errors.password" />
        <div class="mt-2.5 flex items-center justify-between">
          <label class="inline-flex items-center gap-2 text-[13px] text-ink-muted">
            <input v-model="form.remember" type="checkbox" class="size-4 rounded border-line-strong accent-primary-600" />
            {{ t('auth.remember') }}
          </label>
          <RouterLink to="/forgot-password" class="text-[13px] font-medium text-primary-600 hover:text-primary-700">{{ t('auth.forgot') }}</RouterLink>
        </div>
      </div>
      <AppButton type="submit" size="lg" block :loading="loading">{{ t('auth.submitLogin') }}</AppButton>
    </form>

    <p class="mt-6 text-center text-[13px] text-ink-muted">
      {{ t('auth.noAccount') }}
      <RouterLink to="/register" class="font-medium text-primary-600 hover:text-primary-700">{{ t('auth.signUp') }}</RouterLink>
    </p>
  </div>
</template>
