<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { Play } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'

/** Two-column tool screen: workspace on the left, options and the run button on the right. */
defineProps<{ canRun: boolean; runLabel?: string; hint?: string; busy?: boolean }>()
defineEmits<{ run: [] }>()
const { t } = useI18n()
</script>

<template>
  <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
    <section class="min-w-0">
      <slot />
    </section>
    <aside class="lg:sticky lg:top-20 lg:self-start">
      <div class="card">
        <div class="space-y-5 p-4">
          <slot name="options" />
        </div>
        <div class="border-t border-line p-4">
          <AppButton size="lg" block :icon="Play" :disabled="!canRun" :loading="busy" @click="$emit('run')">{{ runLabel ?? t('runner.run') }}</AppButton>
          <p v-if="hint" class="mt-2 text-center text-xs text-ink-subtle">{{ hint }}</p>
        </div>
      </div>
    </aside>
  </div>
</template>
