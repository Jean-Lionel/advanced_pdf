<script setup lang="ts">
import type { Component } from 'vue'

defineProps<{ icon: Component; title: string; text?: string }>()
</script>

<template>
  <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
    <div class="mb-4 grid size-12 place-items-center rounded-lg bg-primary-50 text-primary-600">
      <component :is="icon" :size="22" aria-hidden="true" />
    </div>
    <h3 class="text-[15px] font-semibold text-ink">{{ title }}</h3>
    <p v-if="text" class="mt-1 max-w-sm text-ink-muted">{{ text }}</p>
    <div v-if="$slots.default" class="mt-5 flex flex-wrap justify-center gap-2"><slot /></div>
  </div>
</template>
