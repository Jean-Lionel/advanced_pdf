<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { ArrowLeft, MailCheck } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import { authApi } from '@/api'
import { toApiError } from '@/api/http'

const { t } = useI18n()
const email = ref('')
const errors = ref<Record<string, string[]>>({})
const sent = ref('')
const loading = ref(false)

async function submit() {
  loading.value = true
  errors.value = {}
  try {
    sent.value = (await authApi.forgotPassword(email.value)).message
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
    <RouterLink to="/login" class="mb-6 inline-flex items-center gap-1.5 text-[13px] font-medium text-ink-muted hover:text-ink">
      <ArrowLeft :size="15" /> {{ t('auth.backToLogin') }}
    </RouterLink>
    <h1 class="page-title">{{ t('auth.forgotTitle') }}</h1>
    <p class="mt-1.5 text-ink-muted">{{ t('auth.forgotSubtitle') }}</p>

    <div v-if="sent" class="mt-8 flex gap-3 rounded-lg border border-line bg-surface p-4" role="status">
      <MailCheck :size="20" class="shrink-0 text-success" />
      <p class="text-[13px] text-ink-muted">{{ sent }}</p>
    </div>
    <form v-else class="mt-8 space-y-4" novalidate @submit.prevent="submit">
      <AppInput v-model="email" :label="t('auth.email')" type="email" autocomplete="email" required autofocus :error="errors.email" />
      <AppButton type="submit" size="lg" block :loading="loading">{{ t('auth.forgotSubmit') }}</AppButton>
    </form>
  </div>
</template>
