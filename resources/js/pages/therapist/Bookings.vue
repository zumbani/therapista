<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { ref } from 'vue';
import BookingActions from '@/components/marketplace/BookingActions.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import UpgradeNotice from '@/components/site/UpgradeNotice.vue';
import { Button } from '@/components/ui/button';
import type { Paginated, TherapistBooking } from '@/types';

const props = defineProps<{
    canBook: boolean;
    week: {
        start: string;
        label: string;
        previous: string;
        next: string;
        today: string;
        days: { date: string; label: string }[];
    };
    bookings: TherapistBooking[];
    blocks: {
        id: number;
        source: string;
        kind: string;
        reason: string | null;
        date: string;
        label: string;
    }[];
    requests: TherapistBooking[];
    history?: Paginated<TherapistBooking>;
}>();
const isLoading = ref(false);
const onDay = (date: string) =>
    props.bookings.filter((item) => item.date === date);
const showHistory = () =>
    router.reload({
        only: ['history'],
        onStart: () => (isLoading.value = true),
        onFinish: () => (isLoading.value = false),
    });
</script>

<template>
    <PageShell title="Appointments">
        <template v-if="canBook" #actions>
            <Button variant="outline" as-child
                ><Link href="/practice/calendar">Edit calendar</Link></Button
            >
        </template>
        <UpgradeNotice
            v-if="!canBook && !bookings.length && !requests.length"
            title="Let clients book open times"
            text="Clients pick a service, choose online or face-to-face, and book a time you have opened. You approve each request or confirm at once."
        />
        <div v-else class="grid gap-6">
            <p v-if="!canBook" class="rounded-lg bg-warn-soft p-3 text-sm">
                Your package no longer includes online booking. You can still
                manage the appointments you have.
            </p>
            <section v-if="requests.length">
                <h2 class="display text-2xl">Waiting for your answer</h2>
                <ul class="mt-4 grid gap-4 lg:grid-cols-2">
                    <li
                        v-for="item in requests"
                        :key="item.reference"
                        class="panel"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <Link
                                    :href="`/practice/bookings/${item.reference}`"
                                    class="font-medium hover:underline"
                                    >{{ item.client }}</Link
                                >
                                <p class="text-sm">
                                    {{ item.date_label }}, {{ item.time }} to
                                    {{ item.end_time }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ item.service }},
                                    {{ item.mode_label.toLowerCase()
                                    }}<template v-if="item.location_name">
                                        at {{ item.location_name }}</template
                                    >
                                </p>
                            </div>
                            <StatusBadge
                                :status="item.status"
                                :label="item.status_label"
                            />
                        </div>
                        <div class="mt-4">
                            <BookingActions :booking="item" brief />
                        </div>
                    </li>
                </ul>
            </section>

            <section class="panel">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="display text-2xl">{{ week.label }}</h2>
                    <div class="flex items-center gap-1">
                        <Button variant="ghost" size="icon" as-child
                            ><Link
                                :href="`/practice/bookings?week=${week.previous}`"
                                preserve-scroll
                                aria-label="Previous week"
                                ><ChevronLeft /></Link
                        ></Button>
                        <Button variant="outline" size="sm" as-child
                            ><Link href="/practice/bookings" preserve-scroll
                                >This week</Link
                            ></Button
                        >
                        <Button variant="ghost" size="icon" as-child
                            ><Link
                                :href="`/practice/bookings?week=${week.next}`"
                                preserve-scroll
                                aria-label="Next week"
                                ><ChevronRight /></Link
                        ></Button>
                    </div>
                </div>
                <ol
                    class="mt-4 grid gap-px overflow-hidden rounded-xl border bg-border lg:grid-cols-7"
                >
                    <li
                        v-for="day in week.days"
                        :key="day.date"
                        class="bg-card p-3 lg:min-h-48"
                        :class="{ 'bg-mist': day.date === week.today }"
                    >
                        <h3 class="text-sm font-medium">
                            {{ day.label
                            }}<span
                                v-if="day.date === week.today"
                                class="text-primary"
                            >
                                (today)</span
                            >
                        </h3>
                        <ul class="mt-2 grid gap-1.5">
                            <li
                                v-for="item in onDay(day.date)"
                                :key="item.reference"
                            >
                                <Link
                                    :href="`/practice/bookings/${item.reference}`"
                                    class="block rounded-lg px-2.5 py-2 text-sm"
                                    :class="
                                        [
                                            'pending',
                                            'reschedule_requested',
                                        ].includes(item.status)
                                            ? 'bg-warn-soft hover:ring-1 hover:ring-warn'
                                            : 'bg-secondary hover:ring-1 hover:ring-primary'
                                    "
                                >
                                    <span class="font-medium tabular-nums">{{
                                        item.time
                                    }}</span>
                                    {{ item.client }}
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ item.mode_label }},
                                        {{
                                            item.status_label.toLowerCase()
                                        }}</span
                                    >
                                </Link>
                            </li>
                            <li
                                v-for="item in blocks.filter(
                                    (row) => row.date === day.date,
                                )"
                                :key="item.id"
                                class="rounded-lg border border-dashed px-2.5 py-1.5 text-xs text-muted-foreground"
                            >
                                {{
                                    item.reason ??
                                    (item.source === 'google'
                                        ? 'Busy in Google Calendar'
                                        : item.kind === 'booked'
                                          ? 'Booked'
                                          : 'Not available')
                                }}, {{ item.label }}
                            </li>
                            <li
                                v-if="!onDay(day.date).length"
                                class="text-xs text-muted-foreground"
                            >
                                No appointments
                            </li>
                        </ul>
                    </li>
                </ol>
            </section>

            <section class="panel">
                <h2 class="display text-2xl">All appointments</h2>
                <Button
                    v-if="!history"
                    variant="outline"
                    class="mt-4"
                    :disabled="isLoading"
                    @click="showHistory"
                    >Show the full list</Button
                >
                <template v-else>
                    <TableBox v-if="history.data.length" class="mt-4">
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Service</th>
                                <th>When</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in history.data"
                                :key="item.reference"
                            >
                                <td>
                                    <Link
                                        :href="`/practice/bookings/${item.reference}`"
                                        class="link"
                                        >{{ item.client }}</Link
                                    >
                                </td>
                                <td>{{ item.service }}</td>
                                <td>{{ item.date_label }}, {{ item.time }}</td>
                                <td>
                                    <StatusBadge
                                        :status="item.status"
                                        :label="item.status_label"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </TableBox>
                    <EmptyState
                        v-else
                        class="mt-4"
                        title="No appointments yet"
                    />
                </template>
            </section>
        </div>
    </PageShell>
</template>
