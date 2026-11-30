<script setup lang="ts">
withDefaults(defineProps<{ dark?: boolean; compact?: boolean }>(), { dark: true })
</script>

<template>
  <span class="inline-flex items-center gap-2.5">
    <svg viewBox="0 0 32 32" class="size-8 shrink-0" aria-hidden="true">
      <defs>
        <linearGradient id="apdf-logo" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stop-color="#3B6CFF" />
          <stop offset="1" stop-color="#7C5CFF" />
        </linearGradient>
      </defs>
      <rect width="32" height="32" rx="8" :fill="dark ? '#1C2A55' : '#0B1430'" />
      <path d="M10 7h8.5L24 12.5V25H10z" fill="url(#apdf-logo)" />
      <path d="M18.5 7v5.5H24" fill="#B9C9FF" />
      <path d="M13.2 21.5l2.6-7h1.4l2.6 7h-1.7l-.5-1.5h-2.3l-.5 1.5zm2.6-2.8h1.5l-.75-2.3z" fill="#fff" />
    </svg>
    <span v-if="!compact" class="leading-none">
      <span class="block text-[13px] font-bold tracking-[0.14em]" :class="dark ? 'text-white' : 'text-ink'">ADVANCED</span>
      <span class="mt-0.5 block text-[11px] font-semibold tracking-[0.32em] text-accent-500">PDF</span>
    </span>
  </span>
</template>
