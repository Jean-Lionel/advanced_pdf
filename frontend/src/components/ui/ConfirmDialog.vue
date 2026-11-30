<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useUiStore } from '@/stores/ui'
import AppButton from './AppButton.vue'
import AppModal from './AppModal.vue'

const ui = useUiStore()
const { t } = useI18n()
</script>

<template>
  <AppModal :open="ui.confirmRequest !== null" :title="ui.confirmRequest?.title ?? ''" size="sm" @close="ui.settleConfirm(false)">
    <p class="text-ink-muted">{{ ui.confirmRequest?.message }}</p>
    <template #footer>
      <AppButton variant="secondary" @click="ui.settleConfirm(false)">{{ t('common.cancel') }}</AppButton>
      <AppButton :variant="ui.confirmRequest?.danger ? 'danger' : 'primary'" @click="ui.settleConfirm(true)">
        {{ ui.confirmRequest?.confirmLabel }}
      </AppButton>
    </template>
  </AppModal>
</template>
