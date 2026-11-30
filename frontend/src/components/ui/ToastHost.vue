<script setup lang="ts">
import { CircleAlert, CircleCheck, Info, X } from 'lucide-vue-next'
import { useI18n } from 'vue-i18n'
import { useUiStore } from '@/stores/ui'

const ui = useUiStore()
const { t } = useI18n()
const icons = { success: CircleCheck, error: CircleAlert, info: Info }
const tones = { success: 'text-success', error: 'text-danger', info: 'text-primary-500' }
</script>

<template>
  <div class="pointer-events-none fixed inset-x-0 bottom-4 z-[60] flex flex-col items-center gap-2 px-4 sm:inset-x-auto sm:right-4 sm:items-end" aria-live="polite">
    <TransitionGroup
      enter-active-class="transition duration-150 ease-out"
      enter-from-class="opacity-0 translate-y-2"
      leave-active-class="transition duration-100 ease-in"
      leave-to-class="opacity-0"
    >
      <div
        v-for="toast in ui.toasts"
        :key="toast.id"
        class="pointer-events-auto flex w-full max-w-sm items-center gap-3 rounded-md bg-navy-900 py-2.5 pl-3.5 pr-2 text-[13px] text-white shadow-pop"
        :role="toast.kind === 'error' ? 'alert' : 'status'"
      >
        <component :is="icons[toast.kind]" :size="17" class="shrink-0" :class="tones[toast.kind]" />
        <span class="flex-1">{{ toast.message }}</span>
        <button v-if="toast.action" type="button" class="rounded-sm px-2 py-1 font-semibold text-primary-200 hover:bg-white/10" @click="toast.action.run(); ui.dismiss(toast.id)">
          {{ toast.action.label }}
        </button>
        <button type="button" class="grid size-7 place-items-center rounded-sm text-navy-300 hover:bg-white/10 hover:text-white" :aria-label="t('common.close')" @click="ui.dismiss(toast.id)">
          <X :size="15" />
        </button>
      </div>
    </TransitionGroup>
  </div>
</template>
