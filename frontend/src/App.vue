<script setup lang="ts">
import { watchEffect } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterView, useRoute } from 'vue-router'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import ToastHost from '@/components/ui/ToastHost.vue'

const route = useRoute()
const { t } = useI18n()

watchEffect(() => {
  const title = route.meta.title ? t(route.meta.title) : null
  document.title = title ? `${title} · Advanced PDF` : 'Advanced PDF'
})
</script>

<template>
  <RouterView />
  <ToastHost />
  <ConfirmDialog />
</template>
