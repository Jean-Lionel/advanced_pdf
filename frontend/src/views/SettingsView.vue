<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { HardDrive, KeyRound, Sparkles, UserRound } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import SignatureManager from '@/components/settings/SignatureManager.vue'
import { profileApi } from '@/api'
import { toApiError } from '@/api/http'
import { useFormat } from '@/composables/useFormat'
import { setLocale } from '@/i18n'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import type { Locale } from '@/types'

const { t } = useI18n()
const auth = useAuthStore()
const ui = useUiStore()
const { bytes } = useFormat()

const timezones = (() => {
  try {
    return Intl.supportedValuesOf('timeZone')
  } catch {
    return ['UTC', 'Africa/Bujumbura', 'Europe/Paris']
  }
})()

const profile = reactive({ name: '', email: '', locale: 'fr' as Locale, company: '', job_title: '', phone: '', timezone: 'UTC' })
const profileErrors = ref<Record<string, string[]>>({})
const savingProfile = ref(false)

watch(
  () => auth.user,
  (user) => {
    if (!user) return
    Object.assign(profile, {
      name: user.name,
      email: user.email,
      locale: user.locale,
      company: user.profile.company ?? '',
      job_title: user.profile.job_title ?? '',
      phone: user.profile.phone ?? '',
      timezone: user.profile.timezone,
    })
  },
  { immediate: true },
)

async function saveProfile() {
  savingProfile.value = true
  profileErrors.value = {}
  try {
    auth.setUser(await profileApi.update({ ...profile, company: profile.company || null, job_title: profile.job_title || null, phone: profile.phone || null }))
    setLocale(profile.locale)
    ui.toast(t('settings.saved'))
  } catch (error) {
    const apiError = toApiError(error, t('common.genericError'))
    profileErrors.value = apiError.errors
    if (!Object.keys(apiError.errors).length) ui.toast(apiError.message, 'error')
  } finally {
    savingProfile.value = false
  }
}

const passwords = reactive({ current_password: '', password: '', password_confirmation: '' })
const passwordErrors = ref<Record<string, string[]>>({})
const savingPassword = ref(false)

async function savePassword() {
  savingPassword.value = true
  passwordErrors.value = {}
  try {
    await profileApi.updatePassword(passwords)
    Object.assign(passwords, { current_password: '', password: '', password_confirmation: '' })
    ui.toast(t('settings.passwordChanged'))
  } catch (error) {
    const apiError = toApiError(error, t('common.genericError'))
    passwordErrors.value = apiError.errors
    if (!Object.keys(apiError.errors).length) ui.toast(apiError.message, 'error')
  } finally {
    savingPassword.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <header>
      <h1 class="page-title">{{ t('settings.title') }}</h1>
      <p class="mt-1 text-ink-muted">{{ t('settings.subtitle') }}</p>
    </header>

    <!-- Profile -->
    <section class="card mt-6">
      <div class="flex items-center gap-3 border-b border-line px-5 py-4">
        <UserRound :size="18" class="text-primary-600" />
        <div>
          <h2 class="section-title">{{ t('settings.profile') }}</h2>
          <p class="text-[13px] text-ink-muted">{{ t('settings.profileHint') }}</p>
        </div>
      </div>
      <form class="grid gap-4 p-5 sm:grid-cols-2" novalidate @submit.prevent="saveProfile">
        <AppInput v-model="profile.name" :label="t('auth.name')" autocomplete="name" :error="profileErrors.name" />
        <AppInput v-model="profile.email" :label="t('auth.email')" type="email" autocomplete="email" :error="profileErrors.email" />
        <AppInput v-model="profile.company" :label="t('settings.company')" autocomplete="organization" :error="profileErrors.company" />
        <AppInput v-model="profile.job_title" :label="t('settings.jobTitle')" autocomplete="organization-title" :error="profileErrors.job_title" />
        <AppInput v-model="profile.phone" :label="t('settings.phone')" type="tel" autocomplete="tel" :error="profileErrors.phone" />
        <label class="space-y-1.5">
          <span class="block text-[13px] font-medium">{{ t('settings.timezone') }}</span>
          <select v-model="profile.timezone" class="field">
            <option v-for="zone in timezones" :key="zone" :value="zone">{{ zone }}</option>
          </select>
        </label>
        <label class="space-y-1.5">
          <span class="block text-[13px] font-medium">{{ t('settings.language') }}</span>
          <select v-model="profile.locale" class="field">
            <option value="fr">Français</option>
            <option value="en">English</option>
          </select>
        </label>
        <div class="flex items-end justify-end sm:col-span-2">
          <AppButton type="submit" :loading="savingProfile">{{ t('common.save') }}</AppButton>
        </div>
      </form>
    </section>

    <!-- Password -->
    <section class="card mt-6">
      <div class="flex items-center gap-3 border-b border-line px-5 py-4">
        <KeyRound :size="18" class="text-primary-600" />
        <div>
          <h2 class="section-title">{{ t('settings.security') }}</h2>
          <p class="text-[13px] text-ink-muted">{{ t('settings.securityHint') }}</p>
        </div>
      </div>
      <form class="grid gap-4 p-5 sm:grid-cols-3" novalidate @submit.prevent="savePassword">
        <AppInput v-model="passwords.current_password" :label="t('settings.currentPassword')" type="password" autocomplete="current-password" :error="passwordErrors.current_password" />
        <AppInput v-model="passwords.password" :label="t('settings.newPassword')" type="password" autocomplete="new-password" :error="passwordErrors.password" />
        <AppInput v-model="passwords.password_confirmation" :label="t('auth.passwordConfirm')" type="password" autocomplete="new-password" />
        <p class="text-[13px] text-ink-subtle sm:col-span-2">{{ t('auth.passwordHint') }}</p>
        <div class="flex justify-end">
          <AppButton type="submit" :loading="savingPassword" :disabled="!passwords.current_password || !passwords.password">{{ t('common.save') }}</AppButton>
        </div>
      </form>
    </section>

    <SignatureManager />

    <!-- Plan -->
    <section v-if="auth.user" class="card mt-6">
      <div class="flex items-center gap-3 border-b border-line px-5 py-4">
        <Sparkles :size="18" class="text-accent-500" />
        <div class="flex-1">
          <h2 class="section-title">{{ t('settings.plan') }}</h2>
          <p class="text-[13px] text-ink-muted">{{ t('settings.planHint') }}</p>
        </div>
        <span class="rounded-full bg-accent-50 px-2.5 py-1 text-xs font-semibold text-accent-600">{{ t(`plans.${auth.user.plan.tier}`) }}</span>
      </div>
      <dl class="grid gap-4 p-5 sm:grid-cols-2">
        <div class="flex items-center gap-3">
          <HardDrive :size="18" class="text-ink-subtle" />
          <div>
            <dt class="text-[13px] text-ink-muted">{{ t('settings.storageQuota') }}</dt>
            <dd class="font-semibold tabular-nums">{{ t('nav.storageOf', { used: bytes(auth.user.plan.storage_used_bytes), total: bytes(auth.user.plan.storage_quota_bytes) }) }}</dd>
          </div>
        </div>
        <div>
          <dt class="text-[13px] text-ink-muted">{{ t('settings.maxFile') }}</dt>
          <dd class="font-semibold tabular-nums">{{ bytes(auth.user.plan.max_file_size_bytes) }}</dd>
        </div>
      </dl>
    </section>
  </div>
</template>
