<script setup lang="ts">
defineProps<{ name: string; color?: string }>()

const palette: Record<string, string> = {
  slate: 'bg-slate-100 text-slate-700',
  blue: 'bg-primary-50 text-primary-700',
  violet: 'bg-accent-50 text-accent-600',
  green: 'bg-emerald-50 text-emerald-700',
  amber: 'bg-amber-50 text-amber-700',
  red: 'bg-rose-50 text-rose-700',
  pink: 'bg-pink-50 text-pink-700',
  teal: 'bg-teal-50 text-teal-700',
}
</script>

<template>
  <span class="inline-flex max-w-full items-center gap-1 truncate rounded-sm px-1.5 py-0.5 text-[11px] font-medium" :class="palette[color ?? 'slate'] ?? palette.slate">
    {{ name }}
    <slot />
  </span>
</template>
