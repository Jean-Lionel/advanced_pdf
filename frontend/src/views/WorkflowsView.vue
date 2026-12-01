<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { documentsApi, processingApi, workflowsApi } from '@/api'
import AppButton from '@/components/ui/AppButton.vue'
import AppInput from '@/components/ui/AppInput.vue'
import { toApiError } from '@/api/http'
import type { DocumentItem, ProcessingTask, Workflow } from '@/types'

const { t } = useI18n()
const workflows = ref<Workflow[]>([])
const documents = ref<DocumentItem[]>([])
const selectedIds = ref<string[]>([])
const selectedWorkflowId = ref('')
const editingId = ref<string | undefined>()
const name = ref('')
const description = ref('')
const steps = ref<{ tool: string }[]>([{ tool: 'optimize-pdf' }])
const batchTool = ref('grayscale-pdf')
const tasks = ref<ProcessingTask[]>([])
const loading = ref(true)
const saving = ref(false)
const running = ref(false)
const error = ref('')
const runProgress = ref('')
const workflowTools = ['optimize-pdf', 'repair-pdf', 'grayscale-pdf']
const batchTools = ['optimize-pdf', 'repair-pdf', 'grayscale-pdf', 'extract-images']
const selectedWorkflow = computed(() => workflows.value.find((item) => item.id === selectedWorkflowId.value))

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [workflowList, documentPage] = await Promise.all([
      workflowsApi.list(),
      documentsApi.list({ kind: 'pdf', per_page: 100 }),
    ])
    workflows.value = workflowList
    documents.value = documentPage.data.filter((document) => !document.deleted_at && !document.pdf.encrypted)
    if (!selectedWorkflowId.value || !workflowList.some((item) => item.id === selectedWorkflowId.value)) {
      selectedWorkflowId.value = workflowList[0]?.id ?? ''
    }
  } catch (cause) {
    error.value = toApiError(cause, t('common.genericError')).message
  } finally {
    loading.value = false
  }
}

function edit(workflow?: Workflow) {
  editingId.value = workflow?.id
  name.value = workflow?.name ?? ''
  description.value = workflow?.description ?? ''
  steps.value = workflow?.steps.map(({ tool }) => ({ tool })) ?? [{ tool: 'optimize-pdf' }]
}

async function save() {
  if (!name.value.trim() || steps.value.length === 0) return
  saving.value = true
  error.value = ''
  try {
    const workflow = await workflowsApi.save({
      id: editingId.value,
      name: name.value.trim(),
      description: description.value.trim(),
      is_active: true,
      steps: steps.value,
    })
    await load()
    selectedWorkflowId.value = workflow.id
    edit(workflow)
  } catch (cause) {
    error.value = toApiError(cause, t('common.genericError')).message
  } finally {
    saving.value = false
  }
}

async function remove(workflow: Workflow) {
  if (!window.confirm(t('workflows.deleteConfirm', { name: workflow.name }))) return
  try {
    await workflowsApi.delete(workflow.id)
    if (editingId.value === workflow.id) edit()
    await load()
  } catch (cause) {
    error.value = toApiError(cause, t('common.genericError')).message
  }
}

function wait(ms: number) {
  return new Promise((resolve) => window.setTimeout(resolve, ms))
}

async function waitForTask(id: string): Promise<ProcessingTask> {
  for (let attempt = 0; attempt < 600; attempt++) {
    const task = await processingApi.get(id)
    if (['completed', 'failed', 'cancelled'].includes(task.status)) return task
    await wait(1500)
  }
  throw new Error(t('workflows.timeout'))
}

async function runWorkflow() {
  const workflow = selectedWorkflow.value
  if (!workflow || selectedIds.value.length === 0) return
  running.value = true
  error.value = ''
  tasks.value = []
  try {
    let completed = 0
    for (const originalId of selectedIds.value) {
      let documentId = originalId
      for (const step of workflow.steps) {
        runProgress.value = t('workflows.runningStep', {
          done: completed,
          total: selectedIds.value.length,
          step: step.position,
          steps: workflow.steps.length,
        })
        const queued = await workflowsApi.runStep(workflow.id, step.position, documentId)
        const task = await waitForTask(queued.id)
        tasks.value.push(task)
        if (task.status !== 'completed') throw new Error(task.error_message || t('workflows.stepFailed'))
        documentId = task.outputs[0]?.id ?? documentId
      }
      completed++
    }
    runProgress.value = t('workflows.runComplete', { count: completed })
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : toApiError(cause, t('common.genericError')).message
  } finally {
    running.value = false
    runProgress.value = ''
  }
}

async function runBatch() {
  if (selectedIds.value.length === 0) return
  running.value = true
  error.value = ''
  tasks.value = []
  try {
    tasks.value = await processingApi.batch(batchTool.value, selectedIds.value)
    let remaining = tasks.value.length
    while (remaining > 0) {
      await wait(1500)
      tasks.value = await Promise.all(tasks.value.map((task) => processingApi.get(task.id)))
      remaining = tasks.value.filter((task) => ['pending', 'processing'].includes(task.status)).length
      runProgress.value = t('workflows.batchProgress', {
        done: tasks.value.length - remaining,
        total: tasks.value.length,
      })
    }
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : toApiError(cause, t('common.genericError')).message
  } finally {
    running.value = false
    runProgress.value = ''
  }
}

onMounted(() => {
  void load()
  edit()
})
</script>

<template>
  <div class="mx-auto max-w-[1280px] space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <header>
      <h1 class="page-title">{{ t('workflows.title') }}</h1>
      <p class="mt-1 text-sm text-ink-muted">{{ t('workflows.subtitle') }}</p>
    </header>

    <p v-if="error" class="rounded-md bg-danger-50 px-3 py-2 text-sm text-danger" role="alert">{{ error }}</p>
    <p v-if="loading" class="text-sm text-ink-muted">{{ t('common.loading') }}</p>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
      <section class="card space-y-4 p-5">
        <div class="flex items-center justify-between gap-3">
          <h2 class="text-base font-semibold">{{ t('workflows.saved') }}</h2>
          <AppButton size="sm" variant="secondary" @click="edit()">{{ t('workflows.new') }}</AppButton>
        </div>
        <div v-if="workflows.length" class="space-y-2">
          <div v-for="workflow in workflows" :key="workflow.id" class="flex items-center gap-2 rounded-md border border-line p-3">
            <button class="min-w-0 flex-1 text-left" @click="selectedWorkflowId = workflow.id; edit(workflow)">
              <span class="block truncate text-sm font-medium">{{ workflow.name }}</span>
              <span class="text-xs text-ink-muted">{{ t('workflows.stepCount', { count: workflow.steps.length }) }}</span>
            </button>
            <AppButton size="sm" variant="ghost" @click="remove(workflow)">{{ t('common.delete') }}</AppButton>
          </div>
        </div>
        <p v-else class="text-sm text-ink-muted">{{ t('workflows.empty') }}</p>

        <div class="space-y-3 border-t border-line pt-4">
          <h3 class="font-semibold">{{ editingId ? t('workflows.edit') : t('workflows.create') }}</h3>
          <AppInput v-model="name" :label="t('workflows.name')" maxlength="120" />
          <label class="block space-y-1.5 text-[13px] font-medium">
            <span>{{ t('workflows.description') }}</span>
            <textarea v-model="description" rows="2" maxlength="2000" class="field w-full" />
          </label>
          <div v-for="(step, index) in steps" :key="index" class="flex items-end gap-2">
            <label class="block flex-1 space-y-1.5 text-[13px] font-medium">
              <span>{{ t('workflows.step', { number: index + 1 }) }}</span>
              <select v-model="step.tool" class="field">
                <option v-for="tool in workflowTools" :key="tool" :value="tool">{{ t(`tools.${tool}.name`) }}</option>
              </select>
            </label>
            <AppButton v-if="steps.length > 1" size="sm" variant="ghost" @click="steps.splice(index, 1)">{{ t('common.delete') }}</AppButton>
          </div>
          <div class="flex flex-wrap gap-2">
            <AppButton size="sm" variant="secondary" :disabled="steps.length >= 10" @click="steps.push({ tool: 'optimize-pdf' })">{{ t('workflows.addStep') }}</AppButton>
            <AppButton size="sm" :loading="saving" :disabled="!name.trim()" @click="save">{{ t('common.save') }}</AppButton>
          </div>
        </div>
      </section>

      <section class="card space-y-4 p-5">
        <h2 class="text-base font-semibold">{{ t('workflows.batchTitle') }}</h2>
        <p class="text-sm text-ink-muted">{{ t('workflows.batchHint') }}</p>
        <label class="block space-y-1.5 text-[13px] font-medium">
          <span>{{ t('workflows.workflowToRun') }}</span>
          <select v-model="selectedWorkflowId" class="field" @change="edit(selectedWorkflow)">
            <option v-for="workflow in workflows" :key="workflow.id" :value="workflow.id">{{ workflow.name }}</option>
          </select>
        </label>
        <div class="flex flex-wrap gap-2">
          <AppButton :loading="running" :disabled="!selectedWorkflow || selectedIds.length === 0 || !selectedWorkflow.is_active" @click="runWorkflow">{{ t('workflows.runWorkflow') }}</AppButton>
        </div>
        <label class="block space-y-1.5 text-[13px] font-medium">
          <span>{{ t('workflows.batchTool') }}</span>
          <select v-model="batchTool" class="field">
            <option v-for="tool in batchTools" :key="tool" :value="tool">{{ t(`tools.${tool}.name`) }}</option>
          </select>
        </label>
        <AppButton variant="secondary" :loading="running" :disabled="selectedIds.length === 0" @click="runBatch">{{ t('workflows.runBatch', { count: selectedIds.length }) }}</AppButton>

        <div class="max-h-72 space-y-1 overflow-y-auto rounded-md border border-line p-2">
          <label v-for="document in documents" :key="document.id" class="flex items-center gap-2 rounded px-2 py-1.5 text-sm hover:bg-surface-muted">
            <input v-model="selectedIds" type="checkbox" :value="document.id" class="size-4 accent-primary-600" :disabled="selectedIds.length >= 20 && !selectedIds.includes(document.id)" />
            <span class="min-w-0 flex-1 truncate">{{ document.name }}</span>
            <span class="text-xs text-ink-muted">{{ document.page_count ?? '—' }}</span>
          </label>
          <p v-if="documents.length === 0" class="p-3 text-sm text-ink-muted">{{ t('workflows.noPdfs') }}</p>
        </div>
        <p class="text-xs text-ink-muted">{{ t('workflows.selectionLimit') }}</p>
        <p v-if="runProgress" class="text-sm font-medium text-primary-700" role="status">{{ runProgress }}</p>
        <div v-if="tasks.length" class="space-y-1 text-xs text-ink-muted">
          <p v-for="task in tasks" :key="task.id">{{ task.inputs[0]?.name }} — {{ t(`status.${task.status}`) }}<span v-if="task.error_message">: {{ task.error_message }}</span></p>
        </div>
      </section>
    </div>
  </div>
</template>
