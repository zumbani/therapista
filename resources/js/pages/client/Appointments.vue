<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ClientBookingRow from '@/components/marketplace/ClientBookingRow.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import { Button } from '@/components/ui/button';
import type { ClientBooking, Paginated } from '@/types';

defineProps<{ view: string; bookings: Paginated<ClientBooking> }>();
</script>

<template>
    <PageShell title="Appointments" narrow>
        <TabLinks
            label="Appointments"
            :items="[
                {
                    label: 'Coming up',
                    href: '/account/appointments',
                    active: view === 'upcoming',
                },
                {
                    label: 'Past and cancelled',
                    href: '/account/appointments?view=past',
                    active: view === 'past',
                },
            ]"
        />
        <ul v-if="bookings.data.length" class="divide-y">
            <ClientBookingRow
                v-for="item in bookings.data"
                :key="item.reference"
                :booking="item"
            />
        </ul>
        <EmptyState v-else class="mt-6" title="No appointments here">
            <Button as-child
                ><Link href="/therapists">Find a therapist</Link></Button
            >
        </EmptyState>
        <Pager :page="bookings" class="mt-8" />
    </PageShell>
</template>
