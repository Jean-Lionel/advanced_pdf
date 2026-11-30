<script setup lang="ts">
import type { Component } from 'vue'

defineProps<{ icon?: Component; danger?: boolean; disabled?: boolean }>()
defineEmits<{ select: [] }>()
</script>

<template>
  <button
    type="button"
    role="menuitem"
    tabindex="-1"
    :aria-disabled="disabled || undefined"
    class="flex w-full items-center gap-2.5 rounded-sm px-2.5 py-2 text-left text-[13px] outline-none transition focus:bg-canvas hover:bg-canvas aria-disabled:opacity-40"
    :class="danger ? 'text-danger' : 'text-ink'"
    @click="!disabled && $emit('select')"
  >
    <component :is="icon" v-if="icon" :size="16" class="shrink-0" :class="danger ? '' : 'text-ink-muted'" aria-hidden="true" />
    <slot />
  </button>
</template>
