<script setup lang="ts" generic="T extends string | string[]">
// A labelled pill group for a filter: inside AdminFilterMenu (desktop) and
// AdminFilterSheet (phones), §12.6. Single-select by default — the
// empty-value option ('All') reads as "no filter". With `multiple` the model
// is a string[]: an "All" pill clears it ([] = no filter) and each option
// toggles, like AdminStatusFilter's multi mode.
interface Option { value: string, label: string }

const props = defineProps<{
  label: string
  modelValue: T
  options: Option[]
  multiple?: boolean
}>()

const emit = defineEmits<{ 'update:modelValue': [value: T] }>()

const selected = computed<string[]>(() => (Array.isArray(props.modelValue) ? props.modelValue : []))

function isOn(value: string): boolean {
  return props.multiple ? selected.value.includes(value) : props.modelValue === value
}

function pick(value: string) {
  if (!props.multiple) {
    emit('update:modelValue', value as T)
    return
  }
  const next = selected.value.includes(value)
    ? selected.value.filter(v => v !== value)
    : [...selected.value, value]
  emit('update:modelValue', next as T)
}

const ON = { borderColor: 'var(--color-accent)', background: 'var(--color-accent-soft)', color: 'var(--color-accent)' }
</script>

<template>
  <div role="group" :aria-label="label">
    <p class="text-[11px] font-medium uppercase tracking-wide mb-1.5" style="color: var(--color-text-tertiary);">{{ label }}</p>
    <div class="flex flex-wrap gap-1.5">
      <button
        v-if="multiple"
        type="button"
        class="standard-pill max-md:py-2! max-md:px-3.5!"
        :aria-pressed="!selected.length"
        :style="!selected.length ? ON : {}"
        @click="emit('update:modelValue', [] as unknown as T)"
      >All</button>
      <button
        v-for="o in options"
        :key="o.value"
        type="button"
        class="standard-pill max-md:py-2! max-md:px-3.5!"
        :aria-pressed="isOn(o.value)"
        :style="isOn(o.value) ? ON : {}"
        @click="pick(o.value)"
      >{{ o.label }}</button>
    </div>
  </div>
</template>
