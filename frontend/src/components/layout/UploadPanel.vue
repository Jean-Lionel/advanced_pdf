<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { ChevronDown, CircleAlert, CircleCheck, LoaderCircle, X } from 'lucide-vue-next'
import { useFormat } from '@/composables/useFormat'
import { useUploadsStore } from '@/stores/uploads'

const uploads = useUploadsStore()
const { t } = useI18n()
const { bytes } = useFormat()
const collapsed = ref(false)
const total = computed(() => uploads.items.filter((i) => i.state !== 'cancelled').length)
</script>

<template>
  <Transition enter-active-class="transition duration-150 ease-out" enter-from-class="opacity-0 translate-y-3" leave-active-class="transition duration-100" leave-to-class="opacity-0">
    <section
      v-if="uploads.panelOpen && uploads.items.length"
      class="fixed bottom-4 left-4 right-4 z-40 overflow-hidden rounded-lg border border-line bg-surface shadow-pop sm:left-auto sm:w-96"
      :aria-label="t('upload.panelTitle')"
    >
      <header class="flex items-center gap-2 bg-navy-900 px-4 py-2.5 text-white">
        <LoaderCircle v-if="uploads.active" :size="16" class="animate-spin text-primary-400" />
        <CircleCheck v-else :size="16" class="text-success" />
        <h2 class="flex-1 text-[13px] font-semibold">
          {{ uploads.active ? t('upload.panelTitle') : t('upload.summary', { done: uploads.doneCount, total }) }}
        </h2>
        <button type="button" class="grid size-7 place-items-center rounded-sm text-navy-300 hover:bg-white/10 hover:text-white" :aria-expanded="!collapsed" @click="collapsed = !collapsed">
          <ChevronDown :size="16" class="transition" :class="collapsed && 'rotate-180'" />
        </button>
        <button v-if="!uploads.active" type="button" class="grid size-7 place-items-center rounded-sm text-navy-300 hover:bg-white/10 hover:text-white" :aria-label="t('upload.clear')" @click="uploads.clearFinished()">
          <X :size="16" />
        </button>
      </header>
      <ul v-show="!collapsed" class="max-h-72 divide-y divide-line overflow-y-auto">
        <li v-for="item in uploads.items" :key="item.id" class="px-4 py-2.5">
          <div class="flex items-center gap-3">
            <div class="min-w-0 flex-1">
              <RouterLink v-if="item.document" :to="`/documents/${item.document.id}`" class="block truncate text-[13px] font-medium hover:text-primary-600">{{ item.file.name }}</RouterLink>
              <p v-else class="truncate text-[13px] font-medium">{{ item.file.name }}</p>
              <p class="text-xs" :class="item.state === 'failed' ? 'text-danger' : 'text-ink-subtle'">
                <template v-if="item.state === 'failed'">{{ item.error }}</template>
                <template v-else-if="item.state === 'uploading'">{{ t('upload.uploading') }} {{ item.progress }}%</template>
                <template v-else-if="item.state === 'cancelled'">{{ t('upload.cancelled') }}</template>
                <template v-else>{{ bytes(item.file.size) }}</template>
              </p>
            </div>
            <CircleCheck v-if="item.state === 'done'" :size="18" class="shrink-0 text-success" :aria-label="t('upload.done')" />
            <CircleAlert v-else-if="item.state === 'failed'" :size="18" class="shrink-0 text-danger" :aria-label="t('upload.failed')" />
            <button v-else-if="item.state !== 'cancelled'" type="button" class="grid size-7 place-items-center rounded-sm text-ink-subtle hover:bg-ink/5 hover:text-ink" :aria-label="t('common.cancel')" @click="uploads.cancel(item.id)">
              <X :size="15" />
            </button>
          </div>
          <div v-if="item.state === 'uploading' || item.state === 'queued'" class="mt-2 h-1 overflow-hidden rounded-full bg-canvas">
            <div class="h-full rounded-full bg-primary-500 transition-[width]" :style="{ width: `${item.progress}%` }" />
          </div>
        </li>
      </ul>
    </section>
  </Transition>
</template>
