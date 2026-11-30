<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { FolderOpen, History, Share2, Workflow } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'

const props = defineProps<{ feature: 'shared' | 'history' | 'workflows' }>()
const { t } = useI18n()
const icon = computed(() => ({ shared: Share2, history: History, workflows: Workflow })[props.feature])
</script>

<template>
  <div class="mx-auto max-w-[1280px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <h1 class="page-title">{{ t(`comingSoon.${feature}.title`) }}</h1>
    <div class="card mt-6 flex flex-col items-center px-6 py-16 text-center">
      <span class="grid size-14 place-items-center rounded-xl bg-gradient-to-br from-primary-50 to-accent-50 text-primary-600">
        <component :is="icon" :size="26" />
      </span>
      <span class="mt-5 rounded-full bg-accent-50 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide text-accent-600">{{ t('comingSoon.badge') }}</span>
      <p class="mt-3 max-w-lg text-ink-muted">{{ t(`comingSoon.${feature}.text`) }}</p>
      <AppButton class="mt-6" to="/documents" variant="secondary" :icon="FolderOpen">{{ t('comingSoon.goDocuments') }}</AppButton>
    </div>
  </div>
</template>
