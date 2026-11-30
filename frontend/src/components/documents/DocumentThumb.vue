<script setup lang="ts">
import { computed, ref } from 'vue'
import { FileImage, FileSpreadsheet, FileText, Lock, Presentation, File } from 'lucide-vue-next'
import type { DocumentItem } from '@/types'

const props = withDefaults(defineProps<{ document: DocumentItem; size?: 'sm' | 'lg' }>(), { size: 'lg' })
const broken = ref(false)

const meta = computed(() => ({
  pdf: { icon: FileText, tone: 'bg-rose-50 text-rose-500' },
  image: { icon: FileImage, tone: 'bg-sky-50 text-sky-500' },
  word: { icon: FileText, tone: 'bg-blue-50 text-blue-600' },
  excel: { icon: FileSpreadsheet, tone: 'bg-emerald-50 text-emerald-600' },
  powerpoint: { icon: Presentation, tone: 'bg-orange-50 text-orange-500' },
  other: { icon: File, tone: 'bg-slate-100 text-slate-500' },
})[props.document.kind])
</script>

<template>
  <div v-if="size === 'sm'" class="relative grid size-10 shrink-0 place-items-center overflow-hidden rounded-md border border-line bg-canvas">
    <img v-if="document.thumbnail_url && !broken" :src="document.thumbnail_url" alt="" class="size-full object-cover object-top" loading="lazy" @error="broken = true" />
    <component :is="meta.icon" v-else :size="18" :class="meta.tone.split(' ')[1]" />
  </div>
  <div v-else class="relative flex aspect-[4/3] items-start justify-center overflow-hidden rounded-t-lg bg-canvas px-6 pt-5">
    <img
      v-if="document.thumbnail_url && !broken"
      :src="document.thumbnail_url"
      alt=""
      loading="lazy"
      class="w-full max-w-[180px] rounded-t-sm bg-white object-cover object-top shadow-[0_1px_4px_rgb(15_23_42/0.12)]"
      @error="broken = true"
    />
    <div v-else class="grid h-full w-full place-items-center">
      <span class="grid size-14 place-items-center rounded-lg" :class="meta.tone">
        <component :is="meta.icon" :size="26" />
      </span>
    </div>
    <span v-if="document.pdf.encrypted" class="absolute right-2.5 top-2.5 grid size-6 place-items-center rounded-full bg-navy-900/80 text-white">
      <Lock :size="12" />
    </span>
    <span class="absolute bottom-2.5 left-2.5 rounded-sm bg-navy-900/80 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">{{ document.extension }}</span>
  </div>
</template>
