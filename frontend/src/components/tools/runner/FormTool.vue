<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { PDFCheckBox, PDFDocument, PDFDropdown, PDFRadioGroup, PDFTextField } from 'pdf-lib'
import DocumentPicker from './DocumentPicker.vue'
import PickPrompt from './PickPrompt.vue'
import SelectedDocument from './SelectedDocument.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import { documentsApi } from '@/api'
import { toApiError } from '@/api/http'
import { useLibraryStore } from '@/stores/library'
import { useUiStore } from '@/stores/ui'
import type { DocumentItem } from '@/types'
import { useRouter } from 'vue-router'

type FieldKind = 'text' | 'checkbox' | 'dropdown' | 'radio' | 'unsupported'
type FormField = { name: string; kind: FieldKind; value: string | boolean; options: string[] }

const props = defineProps<{ initialDocumentId?: string }>()
const { t } = useI18n()
const ui = useUiStore()
const library = useLibraryStore()
const router = useRouter()
const document = ref<DocumentItem | null>(null)
const picking = ref(false)
const pdf = ref<PDFDocument | null>(null)
const fields = ref<FormField[]>([])
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const page = ref(1)
const fieldName = ref('')
const fieldType = ref<'text' | 'checkbox' | 'dropdown'>('text')
const optionsText = ref('')
const x = ref(48)
const y = ref(48)
const width = ref(220)
const height = ref(30)

const canSave = computed(() => !!pdf.value && !loading.value && !saving.value)

watch(() => props.initialDocumentId, async (id) => {
  if (!id) return
  try {
    const item = await documentsApi.get(id)
    if (item.kind === 'pdf' && !item.deleted_at) await loadDocument(item)
  } catch {
    // The document picker remains available when the deep-linked document cannot be opened.
  }
}, { immediate: true })

async function loadDocument(item: DocumentItem) {
  document.value = item
  pdf.value = null
  fields.value = []
  error.value = ''
  loading.value = true
  try {
    const bytes = await documentsApi.content(item.id)
    pdf.value = await PDFDocument.load(bytes)
    readFields()
  } catch {
    error.value = t('forms.loadError')
  } finally {
    loading.value = false
  }
}

function readFields() {
  if (!pdf.value) return
  fields.value = pdf.value.getForm().getFields().map((field): FormField => {
    if (field instanceof PDFTextField) {
      return { name: field.getName(), kind: 'text', value: field.getText() ?? '', options: [] }
    }
    if (field instanceof PDFCheckBox) {
      return { name: field.getName(), kind: 'checkbox', value: field.isChecked(), options: [] }
    }
    if (field instanceof PDFDropdown) {
      return { name: field.getName(), kind: 'dropdown', value: field.getSelected()[0] ?? '', options: field.getOptions() }
    }
    if (field instanceof PDFRadioGroup) {
      return { name: field.getName(), kind: 'radio', value: field.getSelected() ?? '', options: field.getOptions() }
    }
    return { name: field.getName(), kind: 'unsupported', value: '', options: [] }
  })
}

async function addField() {
  if (!pdf.value) return
  const form = pdf.value.getForm()
  const name = fieldName.value.trim()
  const pageIndex = page.value - 1
  if (!/^[\w.-]{1,64}$/.test(name) || pageIndex < 0 || pageIndex >= pdf.value.getPageCount()) {
    error.value = t('forms.invalidField')
    return
  }
  if (form.getFields().some((field) => field.getName() === name)) {
    error.value = t('forms.duplicateField')
    return
  }

  const targetPage = pdf.value.getPage(pageIndex)
  const pageSize = targetPage.getSize()
  if (x.value < 0 || y.value < 0 || width.value < 12 || height.value < 12 || x.value + width.value > pageSize.width || y.value + height.value > pageSize.height) {
    error.value = t('forms.outOfBounds', { width: Math.round(pageSize.width), height: Math.round(pageSize.height) })
    return
  }

  error.value = ''
  const bounds = { x: x.value, y: y.value, width: width.value, height: height.value }
  if (fieldType.value === 'checkbox') {
    form.createCheckBox(name).addToPage(targetPage, bounds)
  } else if (fieldType.value === 'dropdown') {
    const options = [...new Set(optionsText.value.split(',').map((option) => option.trim()).filter(Boolean))]
    if (!options.length) {
      error.value = t('forms.optionsRequired')
      return
    }
    const dropdown = form.createDropdown(name)
    dropdown.addOptions(options)
    dropdown.addToPage(targetPage, bounds)
  } else {
    const textField = form.createTextField(name)
    textField.setFontSize(12)
    textField.addToPage(targetPage, bounds)
  }
  fieldName.value = ''
  readFields()
}

async function save() {
  if (!pdf.value || !document.value) return
  error.value = ''
  saving.value = true
  try {
    const form = pdf.value.getForm()
    for (const item of fields.value) {
      const field = form.getField(item.name)
      if (field instanceof PDFTextField) field.setText(String(item.value))
      else if (field instanceof PDFCheckBox) item.value ? field.check() : field.uncheck()
      else if (field instanceof PDFDropdown || field instanceof PDFRadioGroup) {
        const selected = String(item.value)
        if (selected) field.select(selected)
      }
    }
    form.updateFieldAppearances()
    form.flatten()
    const bytes = await pdf.value.save()
    const fileBuffer = new Uint8Array(bytes.byteLength)
    fileBuffer.set(bytes)
    const baseName = document.value.name.replace(/\.pdf$/i, '')
    const output = new File([fileBuffer.buffer], `${baseName} - filled.pdf`, { type: 'application/pdf' })
    const saved = await documentsApi.upload(output, document.value.folder_id, () => {})
    library.documentsChanged()
    ui.toast(t('forms.saved'), 'success', { label: t('documents.actions.open'), run: () => void router.push(`/documents/${saved.id}`) })
  } catch (requestError) {
    error.value = toApiError(requestError, t('forms.saveError')).message
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="grid gap-5 xl:grid-cols-[minmax(0,1.3fr)_minmax(320px,0.7fr)]">
    <section class="card min-w-0 p-5 sm:p-6">
      <div v-if="document" class="mb-5">
        <SelectedDocument :document="document" @change="picking = true" />
      </div>
      <PickPrompt v-else :text="t('forms.pickHint')" @pick="picking = true" />

      <div v-if="loading" class="py-12 text-center text-sm text-ink-muted">{{ t('forms.loading') }}</div>
      <template v-else-if="pdf && document">
        <div class="mb-4 flex items-center justify-between gap-3">
          <div>
            <h2 class="section-title">{{ t('forms.fields') }}</h2>
            <p class="mt-1 text-xs text-ink-muted">{{ t('forms.flattenHint') }}</p>
          </div>
          <AppButton size="sm" :loading="saving" :disabled="!canSave" @click="save">{{ t('forms.save') }}</AppButton>
        </div>
        <div v-if="!fields.length" class="rounded-lg border border-dashed border-line p-6 text-center text-sm text-ink-muted">
          {{ t('forms.noFields') }}
        </div>
        <div v-else class="grid gap-4 sm:grid-cols-2">
          <label v-for="field in fields" :key="field.name" class="space-y-1.5">
            <span class="block text-[13px] font-medium text-ink">{{ field.name }}</span>
            <input v-if="field.kind === 'text'" v-model="field.value" class="field" />
            <input v-else-if="field.kind === 'checkbox'" v-model="field.value" type="checkbox" class="size-4 accent-primary-600" />
            <select v-else-if="field.kind === 'dropdown' || field.kind === 'radio'" v-model="field.value" class="field">
              <option value="">{{ t('forms.chooseOption') }}</option>
              <option v-for="option in field.options" :key="option" :value="option">{{ option }}</option>
            </select>
            <span v-else class="block rounded-md bg-canvas px-3 py-2 text-xs text-ink-muted">{{ t('forms.unsupportedField') }}</span>
          </label>
        </div>

        <details class="mt-6 rounded-lg border border-line">
          <summary class="cursor-pointer px-4 py-3 text-sm font-medium">{{ t('forms.createTitle') }}</summary>
          <div class="grid gap-3 border-t border-line p-4 sm:grid-cols-2">
            <AppInput v-model="fieldName" :label="t('forms.fieldName')" />
            <label class="space-y-1.5">
              <span class="block text-[13px] font-medium">{{ t('forms.fieldType') }}</span>
              <select v-model="fieldType" class="field">
                <option value="text">{{ t('forms.textField') }}</option>
                <option value="checkbox">{{ t('forms.checkboxField') }}</option>
                <option value="dropdown">{{ t('forms.dropdownField') }}</option>
              </select>
            </label>
            <AppInput v-if="fieldType === 'dropdown'" v-model="optionsText" :label="t('forms.options')" />
            <label v-for="coordinate in [
              { key: 'page', value: page, min: 1 },
              { key: 'x', value: x, min: 0 },
              { key: 'y', value: y, min: 0 },
              { key: 'width', value: width, min: 12 },
              { key: 'height', value: height, min: 12 },
            ]" :key="coordinate.key" class="space-y-1.5">
              <span class="block text-[13px] font-medium">{{ t(`forms.${coordinate.key}`) }}</span>
              <input
                :value="coordinate.value"
                type="number"
                :min="coordinate.min"
                class="field"
                @input="(event) => {
                  const value = Number((event.target as HTMLInputElement).value)
                  if (coordinate.key === 'page') page = value
                  else if (coordinate.key === 'x') x = value
                  else if (coordinate.key === 'y') y = value
                  else if (coordinate.key === 'width') width = value
                  else height = value
                }"
              />
            </label>
            <p class="text-xs leading-5 text-ink-muted sm:col-span-2">{{ t('forms.coordinatesHint') }}</p>
            <div class="flex justify-end sm:col-span-2">
              <AppButton variant="secondary" size="sm" @click="addField">{{ t('forms.addField') }}</AppButton>
            </div>
          </div>
        </details>
      </template>
      <p v-if="error" class="mt-4 rounded-md bg-danger-50 px-3 py-2.5 text-[13px] text-danger" role="alert">{{ error }}</p>
    </section>

    <aside v-if="pdf" class="card h-fit p-5 sm:p-6">
      <h2 class="section-title">{{ t('forms.createTitle') }}</h2>
      <p class="mt-2 text-sm leading-6 text-ink-muted">{{ t('forms.createHint') }}</p>
      <p class="mt-4 rounded-lg bg-warning-50 p-3 text-xs leading-5 text-ink-muted">{{ t('forms.flattenHint') }}</p>
    </aside>

    <DocumentPicker :open="picking" :kinds="['pdf']" @close="picking = false" @select="(items) => items[0] && loadDocument(items[0])" />
  </div>
</template>
