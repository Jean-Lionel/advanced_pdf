<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import SocialButtons from '@/components/auth/SocialButtons.vue'
import { toApiError } from '@/api/http'
import { safeRedirect } from '@/lib/redirect'
import { useAuthStore } from '@/stores/auth'

const { t, locale } = useI18n()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const form = reactive({ name: '', email: '', password: '', password_confirmation: '' })
const errors = ref<Record<string, string[]>>({})
const message = ref('')
const loading = ref(false)

async function submit() {
  loading.value = true
  errors.value = {}
  message.value = ''
  try {
    await auth.register({ ...form, locale: locale.value })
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
  <div>
    <h1 class="page-title">{{ t('auth.registerTitle') }}</h1>
    <p class="mt-1.5 text-ink-muted">{{ t('auth.registerSubtitle') }}</p>

    <p v-if="auth.isGuest" class="mt-5 rounded-lg bg-primary-50 px-3.5 py-3 text-[13px] text-primary-700">{{ t('guest.keepFiles') }}</p>
    <SocialButtons class="mt-6" />

    <form class="mt-6 space-y-4" novalidate @submit.prevent="submit">
      <p v-if="message" class="rounded-md bg-danger-50 px-3 py-2.5 text-[13px] text-red-700" role="alert">{{ message }}</p>
      <AppInput v-model="form.name" :label="t('auth.name')" autocomplete="name" required autofocus :error="errors.name" />
      <AppInput v-model="form.email" :label="t('auth.email')" type="email" autocomplete="email" required :error="errors.email" />
      <AppInput v-model="form.password" :label="t('auth.password')" type="password" autocomplete="new-password" required :hint="t('auth.passwordHint')" :error="errors.password" />
      <AppInput v-model="form.password_confirmation" :label="t('auth.passwordConfirm')" type="password" autocomplete="new-password" required />
      <AppButton type="submit" size="lg" block :loading="loading">{{ t('auth.submitRegister') }}</AppButton>
    </form>

    <p class="mt-6 text-center text-[13px] text-ink-muted">
      {{ t('auth.hasAccount') }}
      <RouterLink :to="{ path: '/login', query: route.query.redirect ? { redirect: route.query.redirect } : {} }" class="font-medium text-primary-600 hover:text-primary-700">{{ t('auth.signIn') }}</RouterLink>
    </p>
  </div>
</template>
