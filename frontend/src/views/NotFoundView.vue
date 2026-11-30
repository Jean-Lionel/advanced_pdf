<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { FileQuestion } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'

const { t } = useI18n()
</script>

<template>
  <div class="grid min-h-[60vh] place-items-center p-6">
    <EmptyState :icon="FileQuestion" :title="t('notFound.title')" :text="t('notFound.text')">
      <AppButton to="/">{{ t('notFound.home') }}</AppButton>
    </EmptyState>
  </div>
</template>
