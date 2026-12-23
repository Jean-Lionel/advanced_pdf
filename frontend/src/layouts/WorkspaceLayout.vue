<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'
import AppLayout from './AppLayout.vue'
import PublicLayout from './PublicLayout.vue'

/** Same tool pages for everyone: members get their workspace around them, visitors a light header. */
const auth = useAuthStore()
</script>

<template>
  <AppLayout v-if="auth.isMember" />
  <PublicLayout v-else />
</template>
