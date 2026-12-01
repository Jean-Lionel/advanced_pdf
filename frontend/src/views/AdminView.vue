<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { adminApi } from '@/api'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import { toApiError } from '@/api/http'
import { useFormat } from '@/composables/useFormat'
import { useAuthStore } from '@/stores/auth'
import type { PlanTier, User } from '@/types'
import { useRouter } from 'vue-router'

const { t } = useI18n()
const auth = useAuthStore()
const router = useRouter()
const { bytes } = useFormat()
const search = ref('')
const appliedSearch = ref('')
const page = ref(1)
const stats = ref({ users: 0, documents: 0, tasks: 0, failed_tasks: 0 })
const users = ref<User[]>([])
const meta = ref({ current_page: 1, last_page: 1, per_page: 25, total: 0 })
const drafts = ref<Record<number, { role: User['role']; plan: PlanTier }>>({})
const loading = ref(false)
const saving = ref<number | null>(null)
const error = ref('')
const plans: PlanTier[] = ['free', 'premium', 'enterprise']

async function load() {
  loading.value = true
  error.value = ''
  try {
    const result = await adminApi.get({ q: appliedSearch.value || undefined, page: page.value })
    stats.value = result.stats
    users.value = result.users.data
    meta.value = result.users.meta
    drafts.value = Object.fromEntries(users.value.map((user) => [user.id, { role: user.role, plan: user.plan.tier }]))
  } catch (cause) {
    error.value = toApiError(cause, t('common.genericError')).message
  } finally {
    loading.value = false
  }
}

function searchUsers() {
  appliedSearch.value = search.value.trim()
  page.value = 1
  void load()
}

async function saveUser(user: User) {
  const draft = drafts.value[user.id]
  if (!draft) return
  saving.value = user.id
  error.value = ''
  try {
    const updated = await adminApi.updateUser(user.id, { role: draft.role, plan: draft.plan })
    if (auth.user?.id === updated.id) {
      auth.setUser(updated)
      if (updated.role !== 'admin') await router.replace({ name: 'dashboard' })
    }
    await load()
  } catch (cause) {
    error.value = toApiError(cause, t('common.genericError')).message
  } finally {
    saving.value = null
  }
}

onMounted(() => void load())
</script>

<template>
  <div class="mx-auto max-w-[1280px] space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <header>
      <h1 class="page-title">{{ t('admin.title') }}</h1>
      <p class="mt-1 text-sm text-ink-muted">{{ t('admin.subtitle') }}</p>
    </header>

    <p v-if="error" class="rounded-md bg-danger-50 px-3 py-2 text-sm text-danger" role="alert">{{ error }}</p>

    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" :aria-label="t('admin.overview')">
      <div v-for="stat in [
        { key: 'users', value: stats.users },
        { key: 'documents', value: stats.documents },
        { key: 'tasks', value: stats.tasks },
        { key: 'failed_tasks', value: stats.failed_tasks },
      ]" :key="stat.key" class="card p-4">
        <p class="text-sm text-ink-muted">{{ t(`admin.stats.${stat.key}`) }}</p>
        <p class="mt-1 text-2xl font-semibold tabular-nums">{{ stat.value.toLocaleString() }}</p>
      </div>
    </section>

    <section class="card space-y-4 p-5">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 class="text-base font-semibold">{{ t('admin.users') }}</h2>
          <p class="text-sm text-ink-muted">{{ t('admin.userCount', { count: meta.total }) }}</p>
        </div>
        <form class="flex items-end gap-2" @submit.prevent="searchUsers">
          <AppInput v-model="search" :label="t('common.search')" maxlength="100" />
          <AppButton type="submit" variant="secondary" :loading="loading">{{ t('common.search') }}</AppButton>
        </form>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full min-w-[700px] text-left text-sm">
          <thead class="border-b border-line text-xs uppercase text-ink-muted">
            <tr>
              <th class="py-2 pr-3">{{ t('admin.user') }}</th>
              <th class="py-2 pr-3">{{ t('admin.role') }}</th>
              <th class="py-2 pr-3">{{ t('admin.plan') }}</th>
              <th class="py-2 pr-3">{{ t('admin.storage') }}</th>
              <th class="py-2">{{ t('admin.action') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="user in users" :key="user.id" class="border-b border-line last:border-0">
              <td class="py-3 pr-3">
                <span class="block font-medium">{{ user.name }}</span>
                <span class="text-xs text-ink-muted">{{ user.email }}</span>
              </td>
              <td class="py-3 pr-3">
                <select v-model="drafts[user.id]!.role" class="field w-32">
                  <option value="user">{{ t('admin.roles.user') }}</option>
                  <option value="admin">{{ t('admin.roles.admin') }}</option>
                </select>
              </td>
              <td class="py-3 pr-3">
                <select v-model="drafts[user.id]!.plan" class="field w-36">
                  <option v-for="plan in plans" :key="plan" :value="plan">{{ t(`plans.${plan}`) }}</option>
                </select>
              </td>
              <td class="py-3 pr-3 tabular-nums">{{ bytes(user.plan.storage_used_bytes) }}</td>
              <td class="py-3"><AppButton size="sm" :loading="saving === user.id" @click="saveUser(user)">{{ t('common.save') }}</AppButton></td>
            </tr>
            <tr v-if="!loading && users.length === 0"><td colspan="5" class="py-8 text-center text-ink-muted">{{ t('admin.noUsers') }}</td></tr>
          </tbody>
        </table>
      </div>

      <div class="flex items-center justify-between">
        <AppButton variant="secondary" :disabled="page <= 1 || loading" @click="page--; void load()">{{ t('admin.previous') }}</AppButton>
        <span class="text-xs text-ink-muted">{{ t('admin.page', { page: meta.current_page, pages: meta.last_page }) }}</span>
        <AppButton variant="secondary" :disabled="page >= meta.last_page || loading" @click="page++; void load()">{{ t('admin.next') }}</AppButton>
      </div>
    </section>
  </div>
</template>
