<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { BadgeCheck, CalendarDays, Plus, ShieldAlert, Star, Trash2, UserRound, Briefcase } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import { signaturesApi } from '@/api'
import { toApiError } from '@/api/http'
import type { Editor } from '@/editor/useEditor'
import { blobToDataUrl } from '@/lib/signatureImage'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import type { SignatureItem } from '@/types'
import SignatureCreator from './SignatureCreator.vue'

/**
 * Editor side panel for signing: pick a saved signature to place it on the current page,
 * create new ones, and add date / name / job title stamps next to it.
 */
const props = defineProps<{ editor: Editor }>()
const { t, locale } = useI18n()
const auth = useAuthStore()
const ui = useUiStore()

const signatures = ref<SignatureItem[]>([])
const loading = ref(true)
const creating = ref(false)

async function load() {
  loading.value = true
  try {
    signatures.value = await signaturesApi.list()
  } finally {
    loading.value = false
  }
}
onMounted(load)

async function place(signature: SignatureItem) {
  try {
    const blob = await fetch(signature.image_url, { credentials: 'include' }).then((r) => r.blob())
    await props.editor.addImage(await blobToDataUrl(blob), props.editor.state.currentPage, { kind: 'signature', maxWidthRatio: 0.3 })
  } catch {
    ui.toast(t('common.genericError'), 'error')
  }
}

function stamp(kind: 'date' | 'name' | 'title') {
  const text =
    kind === 'date'
      ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'long' }).format(new Date())
      : kind === 'name'
        ? (auth.user?.name ?? '')
        : (auth.user?.profile.job_title ?? '')
  if (!text) {
    ui.toast(t('sign.noJobTitle'), 'info')
    return
  }
  props.editor.addText(text, props.editor.state.currentPage)
}

async function setDefault(signature: SignatureItem) {
  await signaturesApi.update(signature.id, { is_default: true })
  await load()
}

async function remove(signature: SignatureItem) {
  const ok = await ui.confirm({ title: t('sign.delete'), message: t('sign.deleteConfirm', { name: signature.name }), confirmLabel: t('common.delete'), danger: true })
  if (!ok) return
  try {
    await signaturesApi.remove(signature.id)
    await load()
  } catch (error) {
    ui.toast(toApiError(error, t('common.genericError')).message, 'error')
  }
}

async function onCreated(signature: SignatureItem) {
  await load()
  await place(signature)
}
</script>

<template>
  <aside class="w-full shrink-0 space-y-4 overflow-y-auto border-l border-line bg-surface p-4 text-[13px] lg:w-72">
    <div class="flex items-center justify-between">
      <p class="text-xs font-semibold uppercase tracking-[0.08em] text-ink-subtle">{{ t('sign.library') }}</p>
      <AppButton size="sm" variant="secondary" :icon="Plus" @click="creating = true">{{ t('sign.new') }}</AppButton>
    </div>

    <p v-if="loading" class="py-6 text-center text-ink-subtle">{{ t('common.loading') }}</p>
    <div v-else-if="!signatures.length" class="rounded-lg border border-dashed border-line-strong p-4 text-center">
      <p class="text-ink-muted">{{ t('sign.emptyLibrary') }}</p>
      <AppButton class="mt-3" size="sm" :icon="Plus" @click="creating = true">{{ t('sign.newSignature') }}</AppButton>
    </div>
    <ul v-else class="space-y-2">
      <li v-for="signature in signatures" :key="signature.id" class="group relative rounded-lg border border-line transition hover:border-primary-300 hover:shadow-card">
        <button type="button" class="block w-full rounded-lg p-3 text-left" :title="t('sign.place')" @click="place(signature)">
          <span class="grid h-16 place-items-center rounded-md bg-[repeating-conic-gradient(#f5f7fb_0_25%,#fff_0_50%)] bg-[length:12px_12px]">
            <img :src="signature.image_url" :alt="signature.name" class="max-h-14 max-w-full object-contain" />
          </span>
          <span class="mt-2 flex items-center gap-1.5 text-xs">
            <Star v-if="signature.is_default" :size="12" class="fill-amber-400 text-amber-400" />
            <span class="truncate font-medium">{{ signature.name }}</span>
            <span class="ml-auto text-ink-subtle">{{ t(`sign.tabs.${signature.type}`) }}</span>
          </span>
        </button>
        <div class="absolute right-2 top-2 flex gap-0.5 opacity-0 transition group-focus-within:opacity-100 group-hover:opacity-100">
          <button v-if="!signature.is_default" type="button" class="grid size-7 place-items-center rounded bg-surface/90 text-ink-muted shadow-card hover:text-amber-500" :aria-label="t('sign.makeDefault')" @click="setDefault(signature)"><Star :size="13" /></button>
          <button type="button" class="grid size-7 place-items-center rounded bg-surface/90 text-ink-muted shadow-card hover:text-danger" :aria-label="t('sign.delete')" @click="remove(signature)"><Trash2 :size="13" /></button>
        </div>
      </li>
    </ul>

    <div>
      <p class="mb-2 text-xs font-semibold uppercase tracking-[0.08em] text-ink-subtle">{{ t('sign.stamps') }}</p>
      <div class="grid gap-1.5">
        <button type="button" class="flex items-center gap-2 rounded-md px-2.5 py-2 ring-1 ring-line hover:bg-canvas" @click="stamp('date')"><CalendarDays :size="15" class="text-primary-600" />{{ t('sign.stampDate') }}</button>
        <button type="button" class="flex items-center gap-2 rounded-md px-2.5 py-2 ring-1 ring-line hover:bg-canvas" @click="stamp('name')"><UserRound :size="15" class="text-primary-600" />{{ t('sign.stampName') }}</button>
        <button type="button" class="flex items-center gap-2 rounded-md px-2.5 py-2 ring-1 ring-line hover:bg-canvas" @click="stamp('title')"><Briefcase :size="15" class="text-primary-600" />{{ t('sign.stampTitle') }}</button>
      </div>
    </div>

    <p class="flex gap-2 rounded-md bg-warning-50 p-3 text-xs text-amber-900">
      <ShieldAlert :size="15" class="mt-0.5 shrink-0" />
      <span>{{ t('sign.visualNotice') }}</span>
    </p>
    <p class="flex gap-2 text-xs text-ink-muted"><BadgeCheck :size="14" class="mt-0.5 shrink-0 text-success" />{{ t('sign.howTo') }}</p>

    <SignatureCreator :open="creating" @close="creating = false" @created="onCreated" />
  </aside>
</template>
