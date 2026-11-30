<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { Trash2 } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import type { NewField } from '@/lib/pdfForms'

/** Properties of a field (or link) being added in the forms editor. Edits the given object in place. */
const props = defineProps<{ field: NewField; pageCount: number }>()
defineEmits<{ remove: [] }>()
const { t } = useI18n()
const pages = Array.from({ length: props.pageCount })
</script>

<template>
  <div class="space-y-4">
            <div class="flex items-center justify-between">
              <p class="text-xs font-semibold uppercase tracking-[0.08em] text-ink-subtle">{{ t(`forms.tool.${field.kind}`) }}</p>
              <AppButton variant="ghost" size="sm" icon-only :icon="Trash2" :label="t('common.delete')" @click="$emit('remove')" />
            </div>
            <template v-if="field.kind === 'link'">
              <label class="flex items-center gap-2"><input type="radio" :checked="field.targetPage === null" class="accent-primary-600" @change="field.targetPage = null" />{{ t('forms.linkUrl') }}</label>
              <AppInput v-if="field.targetPage === null" v-model="field.url" placeholder="https://…" />
              <label class="flex items-center gap-2"><input type="radio" :checked="field.targetPage !== null" class="accent-primary-600" @change="field.targetPage = 0" />{{ t('forms.linkPage') }}</label>
              <select v-if="field.targetPage !== null" v-model.number="field.targetPage" class="field h-9">
                <option v-for="(_, i) in pages" :key="i" :value="i">{{ t('viewer.page') }} {{ i + 1 }}</option>
              </select>
            </template>
            <template v-if="field.kind !== 'link'">
              <AppInput v-model="field.name" :label="field.kind === 'radio' ? t('forms.groupName') : t('forms.fieldName')" />
              <AppInput v-if="field.kind === 'radio'" v-model="field.radioValue" :label="t('forms.optionValue')" />
              <AppInput v-if="field.kind === 'dropdown'" v-model="field.options" :label="t('forms.options')" :hint="t('forms.optionsHint')" />
              <label v-if="field.kind === 'checkbox'" class="flex items-center gap-2"><input type="checkbox" class="size-4 accent-primary-600" :checked="field.defaultValue === 'true'" @change="field.defaultValue = ($event.target as HTMLInputElement).checked ? 'true' : ''" />{{ t('forms.checkedByDefault') }}</label>
              <AppInput v-else-if="field.kind !== 'radio'" v-model="field.defaultValue" :label="t('forms.defaultValue')" :placeholder="field.kind === 'date' ? t('forms.datePlaceholder') : ''" />
              <label v-if="['text', 'multiline', 'dropdown', 'date'].includes(field.kind)" class="block space-y-1.5">
                <span class="font-medium">{{ t('editor.fontSize') }}</span>
                <input v-model.number="field.fontSize" type="number" min="6" max="36" class="field h-9" />
              </label>
              <label class="flex items-center gap-2"><input v-model="field.required" type="checkbox" class="size-4 accent-primary-600" />{{ t('forms.required') }}</label>
            </template>
            <div class="grid grid-cols-2 gap-2">
              <label class="flex items-center gap-1.5 text-xs text-ink-muted">L <input v-model.number="field.rect.w" type="number" min="6" class="field h-8 text-[13px]" /></label>
              <label class="flex items-center gap-1.5 text-xs text-ink-muted">H <input v-model.number="field.rect.h" type="number" min="6" class="field h-8 text-[13px]" /></label>
            </div>
  </div>
</template>
