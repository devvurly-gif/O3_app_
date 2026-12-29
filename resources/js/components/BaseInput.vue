<script setup lang="ts">
interface Props {
  modelValue?: string | number
  label?: string
  type?: string
  placeholder?: string
  error?: string
  helperText?: string
  required?: boolean
  disabled?: boolean
  readonly?: boolean
  rows?: number
  id?: string
}

const props = withDefaults(defineProps<Props>(), {
  type: 'text',
  rows: 3,
})

const emit = defineEmits<{
  'update:modelValue': [value: string]
  blur: []
}>()

function onInput(event: Event) {
  const target = event.target as HTMLInputElement | HTMLTextAreaElement
  emit('update:modelValue', target.value)
}
</script>

<template>
  <div>
    <label v-if="label" :for="id" class="block mb-2 text-label font-medium text-stone-700 dark:text-stone-300">
      {{ label }}
      <span v-if="required" class="text-danger-600" aria-hidden="true">*</span>
    </label>

    <textarea
      v-if="type === 'textarea'"
      :id="id"
      :value="modelValue"
      :placeholder="placeholder"
      :disabled="disabled"
      :readonly="readonly"
      :required="required"
      :rows="rows"
      class="py-2 w-full rounded-lg border bg-white px-3 text-input tabular-nums placeholder:text-stone-400 transition-colors duration-150 focus:outline-none focus:ring-2 disabled:bg-stone-100 disabled:text-stone-500 disabled:cursor-not-allowed dark:bg-stone-900 dark:text-stone-100 dark:disabled:bg-stone-800"
      :class="
        error
          ? 'border-danger-300 dark:border-danger-700 focus:border-danger-600 focus:ring-danger-300'
          : 'border-stone-300 dark:border-stone-600 focus:border-primary-600 focus:ring-primary-300 dark:focus:ring-primary-700/50'
      "
      @input="onInput"
      @blur="emit('blur')"
    />

    <input
      v-else
      :id="id"
      :type="type"
      :value="modelValue"
      :placeholder="placeholder"
      :disabled="disabled"
      :readonly="readonly"
      :required="required"
      class="h-10 w-full rounded-lg border bg-white px-3 text-input tabular-nums placeholder:text-stone-400 transition-colors duration-150 focus:outline-none focus:ring-2 disabled:bg-stone-100 disabled:text-stone-500 disabled:cursor-not-allowed dark:bg-stone-900 dark:text-stone-100 dark:disabled:bg-stone-800"
      :class="
        error
          ? 'border-danger-300 dark:border-danger-700 focus:border-danger-600 focus:ring-danger-300'
          : 'border-stone-300 dark:border-stone-600 focus:border-primary-600 focus:ring-primary-300 dark:focus:ring-primary-700/50'
      "
      @input="onInput"
      @blur="emit('blur')"
    />

    <p v-if="error" role="alert" class="mt-1.5 flex items-center gap-1.5 text-caption text-danger-900 dark:text-danger-300">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
      </svg>
      {{ error }}
    </p>
    <p v-else-if="helperText" class="mt-1.5 text-caption text-stone-500 dark:text-stone-400">{{ helperText }}</p>
  </div>
</template>
