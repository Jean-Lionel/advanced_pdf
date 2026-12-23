<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { FilePlus2 } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import { useAuthStore } from '@/stores/auth'

/** Empty workspace: asks the user to choose the document(s) to work on. */
defineProps<{ text?: string; multiple?: boolean }>()
defineEmits<{ pick: [] }>()
const { t } = useI18n()
const auth = useAuthStore()
</script>

<template>
  <div class="card flex flex-col items-center px-6 py-14 text-center">
    <span class="grid size-12 place-items-center rounded-lg bg-primary-50 text-primary-600"><FilePlus2 :size="22" /></span>
    <p class="mt-4 text-[15px] font-semibold">{{ multiple ? t('runner.pickDocuments') : t('runner.pickDocument') }}</p>
    <p class="mt-1 max-w-sm text-[13px] text-ink-muted">{{ auth.isMember ? (text ?? t('runner.pickHint')) : t('guest.pickHint') }}</p>
    <AppButton class="mt-5" @click="$emit('pick')">{{ t('runner.choose') }}</AppButton>
  </div>
</template>
