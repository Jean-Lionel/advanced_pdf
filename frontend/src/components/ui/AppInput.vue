<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { Eye, EyeOff } from 'lucide-vue-next'

const props = withDefaults(
  defineProps<{
    label?: string
    type?: string
    error?: string | string[]
    hint?: string
    autocomplete?: string
    placeholder?: string
    required?: boolean
    disabled?: boolean
    autofocus?: boolean
  }>(),
  { type: 'text' },
)

const model = defineModel<string>({ default: '' })
const id = useId()
const { t } = useI18n()
const reveal = ref(false)
const inputType = computed(() => (props.type === 'password' && reveal.value ? 'text' : props.type))
const message = computed(() => (Array.isArray(props.error) ? props.error[0] : props.error))
</script>

<template>
  <div class="space-y-1.5">
    <label v-if="label" :for="id" class="block text-[13px] font-medium text-ink">{{ label }}</label>
    <div class="relative">
      <input
        :id="id"
        v-model="model"
        :type="inputType"
        :autocomplete="autocomplete"
        :placeholder="placeholder"
        :required="required"
        :disabled="disabled"
        :autofocus="autofocus"
        :aria-invalid="message ? 'true' : undefined"
        :aria-describedby="message || hint ? `${id}-help` : undefined"
        class="field"
        :class="[message && 'border-danger focus:border-danger focus:ring-danger/15', type === 'password' && 'pr-10']"
      />
      <button
        v-if="type === 'password'"
        type="button"
        class="absolute inset-y-0 right-0 grid w-10 place-items-center text-ink-subtle hover:text-ink"
        :aria-label="reveal ? t('auth.hidePassword') : t('auth.showPassword')"
        @click="reveal = !reveal"
      >
        <component :is="reveal ? EyeOff : Eye" :size="16" />
      </button>
    </div>
    <p v-if="message" :id="`${id}-help`" class="text-[13px] text-danger">{{ message }}</p>
    <p v-else-if="hint" :id="`${id}-help`" class="text-[13px] text-ink-subtle">{{ hint }}</p>
  </div>
</template>
