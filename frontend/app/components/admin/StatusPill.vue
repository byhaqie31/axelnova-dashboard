<script setup lang="ts">
type StatusKey =
  | 'new' | 'viewed' | 'contacted' | 'accepted' | 'rejected' | 'spam'
  | 'pending' | 'in_progress' | 'delivered' | 'completed' | 'cancelled'
  | 'qualified' | 'converted'
  | 'reviewing' | 'quoted' | 'archived'
  | 'draft' | 'sent' | 'declined' | 'expired'
  | 'issued' | 'partially_paid' | 'paid' | 'void'
  | 'succeeded' | 'refunded' | 'failed'
  | 'superseded' | 'discarded'
  | 'email_delivered' | 'delayed' | 'bounced' | 'complained'

const props = withDefaults(defineProps<{
  status: string | null | undefined
  size?: 'sm' | 'md'
  fallback?: StatusKey
}>(), {
  size: 'sm',
  fallback: 'pending',
})

// Sentence-case labels — single source of truth for status display.
const statusLabels: Record<StatusKey, string> = {
  new: 'New',
  viewed: 'Viewed',
  contacted: 'Contacted',
  accepted: 'Accepted',
  rejected: 'Rejected',
  spam: 'Spam',
  pending: 'Pending',
  in_progress: 'In progress',
  delivered: 'Delivered',
  completed: 'Completed',
  cancelled: 'Cancelled',
  qualified: 'Qualified',
  converted: 'Converted',
  reviewing: 'Reviewing',
  quoted: 'Quoted',
  archived: 'Archived',
  draft: 'Draft',
  sent: 'Sent',
  declined: 'Declined',
  expired: 'Expired',
  issued: 'Issued',
  // Display-only (invoice payment_state): issued with money recorded on it.
  partially_paid: 'Partially paid',
  paid: 'Paid',
  void: 'Void',
  succeeded: 'Succeeded',
  refunded: 'Refunded',
  failed: 'Failed',
  superseded: 'Superseded',
  discarded: 'Discarded',
  // Email delivery (AdminEmailHistory) — "delivered" alone is an order hand-over.
  email_delivered: 'Delivered',
  delayed: 'Delayed',
  bounced: 'Bounced',
  complained: 'Spam complaint',
}

const resolved = computed<StatusKey>(() => {
  const s = (props.status ?? props.fallback) as StatusKey
  return s in statusLabels ? s : props.fallback
})

const label = computed(() => statusLabels[resolved.value])
</script>

<template>
  <span class="status-pill" :data-status="resolved" :class="{ 'text-[12px] px-3 py-1.5': size === 'md' }">
    {{ label }}
  </span>
</template>
