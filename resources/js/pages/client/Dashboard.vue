<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import InboxList from '@/components/enquiries/InboxList.vue';
import ClientBookingRow from '@/components/marketplace/ClientBookingRow.vue';
import TherapistCard from '@/components/marketplace/TherapistCard.vue';
import EmergencyNotice from '@/components/site/EmergencyNotice.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type { ClientBooking, EnquiryRow, TherapistCard as Card } from '@/types';

defineProps<{
    firstName: string;
    upcoming: ClientBooking[];
    favouriteCount: number;
    enquiries: EnquiryRow[];
    recent: Card[];
}>();
</script>

<template>
    <PageShell :title="`Hello, ${firstName}`">
        <template #actions>
            <Button as-child
                ><Link href="/therapists">Find a therapist</Link></Button
            >
        </template>
        <div class="grid gap-6">
            <section class="panel">
                <div class="flex items-baseline justify-between">
                    <h2 class="display text-2xl">Next appointments</h2>
                    <Link href="/account/appointments" class="link text-sm"
                        >All appointments</Link
                    >
                </div>
                <ul v-if="upcoming.length" class="mt-3 divide-y">
                    <ClientBookingRow
                        v-for="item in upcoming"
                        :key="item.reference"
                        :booking="item"
                    />
                </ul>
                <EmptyState
                    v-else
                    class="mt-4"
                    title="Nothing booked"
                    text="Appointments you book while signed in appear here."
                />
            </section>
            <div class="grid gap-6 lg:grid-cols-2">
                <section class="panel overflow-hidden p-0!">
                    <div
                        class="flex items-baseline justify-between px-5 pt-5 pb-3 sm:px-6 sm:pt-6"
                    >
                        <h2 class="display text-2xl">Your enquiries</h2>
                        <Link href="/account/enquiries" class="link text-sm"
                            >All enquiries</Link
                        >
                    </div>
                    <InboxList
                        v-if="enquiries.length"
                        class="border-t"
                        :rows="enquiries"
                        base="/account/enquiries"
                    />
                    <p v-else class="px-5 pb-6 text-muted-foreground sm:px-6">
                        Enquiries you send are listed here, with the replies.
                    </p>
                </section>
                <section class="panel">
                    <h2 class="display text-2xl">Saved therapists</h2>
                    <p class="mt-3">
                        <Link
                            v-if="favouriteCount"
                            href="/account/favourites"
                            class="link"
                            >See the {{ favouriteCount }} you saved</Link
                        >
                        <span v-else class="text-muted-foreground"
                            >Choose the heart on a profile to keep it
                            here.</span
                        >
                    </p>
                    <EmergencyNotice class="mt-6" />
                </section>
            </div>
            <section v-if="recent.length">
                <h2 class="display text-2xl">Recently viewed</h2>
                <div class="mt-4 grid gap-5 md:grid-cols-3">
                    <TherapistCard
                        v-for="item in recent"
                        :key="item.id"
                        :therapist="item"
                        compact
                    />
                </div>
            </section>
        </div>
    </PageShell>
</template>
