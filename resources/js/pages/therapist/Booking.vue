<script setup lang="ts">
import { plainText } from '@/lib/richText';
import RichText from '@/components/site/RichText.vue';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormErrors from '@/components/form/FormErrors.vue';
import BookingActions from '@/components/marketplace/BookingActions.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import type { TherapistBooking } from '@/types';

const props = defineProps<{ booking: TherapistBooking }>();
const rows = computed(() =>
    [
        [
            'When',
            `${props.booking.date_label}, ${props.booking.time} to ${props.booking.end_time}`,
        ],
        ['Service', props.booking.service],
        [
            'How',
            [props.booking.mode_label, props.booking.channel]
                .filter(Boolean)
                .join(', '),
        ],
        ['Where', props.booking.location_name],
        ['Fee', props.booking.fee],
        ['Email', props.booking.email],
        ['Telephone', props.booking.phone],
        ['Message', props.booking.message],
        ['Reason for cancelling', props.booking.cancellation_reason],
        ['Reference', props.booking.reference],
    ].filter((row) => row[1]),
);
const formatted = new Set(['Message', 'Reason for cancelling']);
</script>

<template>
    <PageShell :title="booking.client">
        <template #above>
            <Link href="/practice/bookings" class="link text-sm"
                >All appointments</Link
            >
        </template>
        <template #actions>
            <StatusBadge
                :status="booking.status"
                :label="booking.status_label"
            />
        </template>
        <FormErrors class="mb-5" />
        <p
            v-if="booking.proposed"
            class="mb-5 rounded-xl bg-warn-soft p-4 leading-relaxed"
        >
            <strong>The client asks for {{ booking.proposed.label }}.</strong>
            <template v-if="booking.proposed.reason">
                “{{ plainText(booking.proposed.reason) }}”</template
            >
        </p>
        <p v-if="booking.hidden" class="mb-5 rounded-xl bg-mist p-4 text-sm">
            What the client wrote is hidden while you are signed in as the
            therapist.
        </p>
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <section class="panel">
                <BookingActions :booking="booking" />
                <dl class="mt-6 divide-y border-t">
                    <div
                        v-for="row in rows"
                        :key="row[0] ?? ''"
                        class="grid gap-1 py-3 sm:grid-cols-[11rem_1fr]"
                    >
                        <dt class="text-muted-foreground">{{ row[0] }}</dt>
                        <dd>
                            <RichText
                                v-if="formatted.has(row[0] ?? '')"
                                :text="row[1] ?? ''"
                                no-links
                            /><template v-else>{{ row[1] }}</template>
                        </dd>
                    </div>
                </dl>
            </section>
            <section v-if="booking.history?.length" class="panel">
                <h2 class="font-semibold">History</h2>
                <ul class="mt-2 space-y-1 text-sm text-muted-foreground">
                    <li>Requested {{ booking.created }}</li>
                    <li v-for="(row, index) in booking.history" :key="index">
                        {{ row.label }} by {{ row.actor }}, {{ row.at
                        }}<template v-if="row.note"
                            >: {{ plainText(row.note) }}</template
                        >
                    </li>
                </ul>
            </section>
        </div>
    </PageShell>
</template>
