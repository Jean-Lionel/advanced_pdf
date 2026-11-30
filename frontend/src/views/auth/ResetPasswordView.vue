<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import { authApi } from '@/api'
import { toApiError } from '@/api/http'
import { useUiStore } from '@/stores/ui'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const ui = useUiStore()

const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))
const form = reactive({
  email: typeof route.query.email === 'string' ? route.query.email : '',
  password: '',
  password_confirmation: '',
})
const errors = ref<Record<string, string[]>>({})
const loading = ref(false)

async function submit() {
  loading.value = true
  errors.value = {}
  try {
    await authApi.resetPassword({ token: token.value, ...form })
    ui.toast(t('auth.resetDone'))
    await router.push('/login')
  } catch (error) {
    const apiError = toApiError(error, t('common.genericError'))
    errors.value = Object.keys(apiError.errors).length ? apiError.errors : { email: [apiError.message] }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div>
    <h1 class="page-title">{{ t('auth.resetTitle') }}</h1>
    <p class="mt-1.5 text-ink-muted">{{ t('auth.resetSubtitle') }}</p>

    <div v-if="!token" class="mt-8 rounded-md bg-warning-50 px-3 py-2.5 text-[13px] text-amber-800" role="alert">
      {{ t('auth.resetInvalid') }}
      <RouterLink to="/forgot-password" class="ml-1 font-medium underline">{{ t('auth.forgotSubmit') }}</RouterLink>
    </div>
    <form v-else class="mt-8 space-y-4" novalidate @submit.prevent="submit">
      <AppInput v-model="form.email" :label="t('auth.email')" type="email" autocomplete="email" required :error="errors.email" />
      <AppInput v-model="form.password" :label="t('auth.password')" type="password" autocomplete="new-password" required autofocus :hint="t('auth.passwordHint')" :error="errors.password" />
      <AppInput v-model="form.password_confirmation" :label="t('auth.passwordConfirm')" type="password" autocomplete="new-password" required />
      <AppButton type="submit" size="lg" block :loading="loading">{{ t('auth.resetSubmit') }}</AppButton>
    </form>
  </div>
</template>
