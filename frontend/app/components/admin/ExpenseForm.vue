<script setup lang="ts">
// The "record a company expense" fields + submit (POST /v1/admin/expenses).
// Shared by the Spending page and the Record payment page's Expense choice —
// the parent supplies the card around it and decides what happens after.
const emit = defineEmits<{ recorded: [] }>()

const { apiFetch } = useAdminAuth()
const toast = useAdminToast()

function todayLocal() {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const saving = ref(false)
const form = reactive({
  category: '',
  amount: '',
  spent_at: todayLocal(),
  note: '',
})

async function record() {
  if (!form.category.trim()) {
    toast.error('Enter a category', 'e.g. Ads, tools, hosting, travel.')
    return
  }
  if (!(Number(form.amount) > 0)) {
    toast.error('Enter an amount', 'The spend amount must be greater than zero.')
    return
  }
  saving.value = true
  try {
    const body: Record<string, unknown> = {
      category: form.category.trim(),
      amount_myr: Math.round(Number(form.amount)),
      spent_at: form.spent_at,
    }
    if (form.note) body.note = form.note
    await apiFetch('/api/v1/admin/expenses', { method: 'POST', body })
    toast.success('Spend recorded', 'The roll-up is updated.')
    form.category = ''
    form.amount = ''
    form.note = ''
    emit('recorded')
  }
  catch {
    toast.error('Couldn’t record the spend', 'Please try again.')
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="space-y-5">
    <div class="grid sm:grid-cols-2 gap-3">
      <label class="block">
        <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Category</span>
        <input v-model="form.category" type="text" placeholder="e.g. Meta ads" class="contact-input mt-1 w-full">
      </label>
      <label class="block">
        <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Amount (RM)</span>
        <input v-model="form.amount" type="number" inputmode="numeric" min="0" step="1" placeholder="0" class="contact-input mt-1 w-full">
      </label>
    </div>

    <div class="grid sm:grid-cols-2 gap-3">
      <label class="block">
        <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Spent on</span>
        <input v-model="form.spent_at" type="date" class="contact-input mt-1 w-full">
      </label>
      <label class="block">
        <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Note (optional)</span>
        <input v-model="form.note" type="text" placeholder="Internal note" class="contact-input mt-1 w-full">
      </label>
    </div>

    <button
      type="button" class="btn-pill btn-pill-primary w-full justify-center text-[13px]"
      :class="{ 'opacity-50': saving }" :disabled="saving" @click="record">
      {{ saving ? 'Recording…' : 'Record spend' }}
    </button>
  </div>
</template>
