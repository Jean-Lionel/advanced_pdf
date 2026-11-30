<script setup lang="ts">
import { computed, type Component } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import { LoaderCircle } from 'lucide-vue-next'

const props = withDefaults(
  defineProps<{
    variant?: 'primary' | 'secondary' | 'ghost' | 'danger' | 'dark'
    size?: 'sm' | 'md' | 'lg'
    type?: 'button' | 'submit'
    icon?: Component
    loading?: boolean
    disabled?: boolean
    block?: boolean
    to?: RouteLocationRaw
    href?: string
    iconOnly?: boolean
    label?: string
  }>(),
  { variant: 'primary', size: 'md', type: 'button' },
)

const classes = computed(() => [
  'inline-flex items-center justify-center gap-2 font-medium whitespace-nowrap rounded-md transition select-none',
  'disabled:opacity-50 disabled:pointer-events-none aria-disabled:opacity-50 aria-disabled:pointer-events-none',
  {
    primary: 'bg-primary-600 text-white hover:bg-primary-700 shadow-sm shadow-primary-600/20',
    secondary: 'bg-surface text-ink border border-line-strong hover:bg-canvas hover:border-ink-subtle/40',
    ghost: 'text-ink-muted hover:text-ink hover:bg-ink/5',
    danger: 'bg-danger text-white hover:bg-danger/90',
    dark: 'bg-navy-900 text-white hover:bg-navy-800',
  }[props.variant],
  props.iconOnly
    ? { sm: 'size-8', md: 'size-9', lg: 'size-11' }[props.size]
    : { sm: 'h-8 px-3 text-[13px]', md: 'h-9 px-4 text-sm', lg: 'h-11 px-5 text-[15px]' }[props.size],
  props.block && 'w-full',
])

const iconSize = computed(() => (props.size === 'sm' ? 15 : props.size === 'lg' ? 18 : 16))
</script>

<template>
  <RouterLink v-if="to" :to="to" :class="classes" :aria-label="label" :title="iconOnly ? label : undefined">
    <component :is="icon" v-if="icon" :size="iconSize" aria-hidden="true" />
    <slot />
  </RouterLink>
  <a v-else-if="href" :href="href" :class="classes" :aria-label="label" :title="iconOnly ? label : undefined">
    <component :is="icon" v-if="icon" :size="iconSize" aria-hidden="true" />
    <slot />
  </a>
  <button
    v-else
    :type="type"
    :class="classes"
    :disabled="disabled || loading"
    :aria-label="label"
    :title="iconOnly ? label : undefined"
    :aria-busy="loading || undefined"
  >
    <LoaderCircle v-if="loading" :size="iconSize" class="animate-spin" aria-hidden="true" />
    <component :is="icon" v-else-if="icon" :size="iconSize" aria-hidden="true" />
    <slot />
  </button>
</template>
