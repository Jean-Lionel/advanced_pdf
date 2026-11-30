<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue'

/** Accessible dropdown menu. Use <AppMenuItem> children. */
withDefaults(defineProps<{ align?: 'left' | 'right'; label: string; width?: string }>(), { align: 'right', width: 'w-56' })
const open = ref(false)
const upward = ref(false)
const root = ref<HTMLElement | null>(null)
const list = ref<HTMLElement | null>(null)

function items() {
  return Array.from(list.value?.querySelectorAll<HTMLElement>('[role="menuitem"]:not([aria-disabled="true"])') ?? [])
}

async function toggle() {
  open.value = !open.value
  if (open.value) {
    // Open upwards when there is not enough room below the trigger.
    const rect = root.value?.getBoundingClientRect()
    upward.value = !!rect && window.innerHeight - rect.bottom < 340 && rect.top > 340
    document.addEventListener('mousedown', onOutside)
    document.addEventListener('keydown', onKey)
    await nextTick()
    items()[0]?.focus()
  } else close()
}

function close() {
  open.value = false
  document.removeEventListener('mousedown', onOutside)
  document.removeEventListener('keydown', onKey)
}

function onOutside(e: MouseEvent) {
  if (!root.value?.contains(e.target as Node)) close()
}

function onKey(e: KeyboardEvent) {
  const all = items()
  const index = all.indexOf(document.activeElement as HTMLElement)
  if (e.key === 'Escape') {
    close()
    root.value?.querySelector<HTMLElement>('[aria-haspopup]')?.focus()
  } else if (e.key === 'ArrowDown') {
    e.preventDefault()
    all[(index + 1) % all.length]?.focus()
  } else if (e.key === 'ArrowUp') {
    e.preventDefault()
    all[(index - 1 + all.length) % all.length]?.focus()
  } else if (e.key === 'Tab') close()
}

onBeforeUnmount(close)
defineExpose({ close })
</script>

<template>
  <div ref="root" class="relative inline-flex">
    <slot name="trigger" :toggle="toggle" :open="open" />
    <Transition
      enter-active-class="transition duration-100 ease-out"
      enter-from-class="opacity-0 scale-95"
      leave-active-class="transition duration-75 ease-in"
      leave-to-class="opacity-0 scale-95"
    >
      <div
        v-if="open"
        ref="list"
        role="menu"
        :aria-label="label"
        class="absolute z-40 rounded-md border border-line bg-surface p-1 shadow-pop"
        :class="[align === 'right' ? 'right-0' : 'left-0', upward ? 'bottom-full mb-1.5 origin-bottom' : 'top-full mt-1.5 origin-top', width]"
        @click="close"
      >
        <slot />
      </div>
    </Transition>
  </div>
</template>
