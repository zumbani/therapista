<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ status: string; label: string }>();

const tones: Record<string, string> = {
    good: 'bg-good-soft text-good',
    warn: 'bg-warn-soft text-warn',
    bad: 'bg-bad-soft text-destructive',
    info: 'bg-info-soft text-info',
    quiet: 'bg-muted text-muted-foreground',
};
const map: Record<string, string> = {
    verified: 'good',
    confirmed: 'good',
    rescheduled: 'good',
    completed: 'good',
    active: 'good',
    paid: 'good',
    approved: 'good',
    published: 'good',
    contacted: 'good',
    ok: 'good',
    processed: 'good',
    trialing: 'info',
    new: 'info',
    read: 'quiet',
    waiting: 'info',
    under_review: 'info',
    resubmitted: 'info',
    scheduled: 'info',
    changes_requested: 'warn',
    submitted: 'info',
    pending: 'warn',
    processing: 'warn',
    reschedule_requested: 'warn',
    information_required: 'warn',
    past_due: 'warn',
    disputed: 'warn',
    received: 'warn',
    failed: 'bad',
    rejected: 'bad',
    declined: 'bad',
    suspended: 'bad',
    expired: 'bad',

    cancelled_by_client: 'bad',
    cancelled_by_therapist: 'bad',
    no_show: 'bad',
};
const tone = computed(() => tones[map[props.status] ?? 'quiet']);
</script>

<template>
    <span
        class="inline-flex w-fit items-center rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap"
        :class="tone"
        >{{ label }}</span
    >
</template>
