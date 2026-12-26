<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import InboxList from '@/components/enquiries/InboxList.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import { Button } from '@/components/ui/button';
import type { EnquiryRow, Paginated } from '@/types';

defineProps<{
    show: 'all' | 'unread';
    counts: { all: number; unread: number };
    enquiries: Paginated<EnquiryRow>;
}>();
</script>

<template>
    <PageShell
        title="Enquiries"
        description="Your messages to practitioners and their replies."
    >
        <section class="panel overflow-hidden p-0!">
            <TabLinks
                class="px-2 pt-1 sm:px-4"
                label="Folders"
                :items="[
                    {
                        label: 'Inbox',
                        count: counts.all,
                        href: '/account/enquiries',
                        active: show === 'all',
                    },
                    {
                        label: 'Unread',
                        count: counts.unread,
                        href: '/account/enquiries?show=unread',
                        active: show === 'unread',
                    },
                ]"
            />
            <InboxList
                v-if="enquiries.data.length"
                :rows="enquiries.data"
                base="/account/enquiries"
            />
            <EmptyState
                v-else-if="show === 'unread'"
                class="m-5"
                title="You are up to date"
            />
            <EmptyState
                v-else
                class="m-5"
                title="No enquiries yet"
                text="Messages you send from a practitioner's profile appear here, with their replies."
            >
                <Button variant="outline" size="sm" as-child
                    ><Link href="/therapists">Find a therapist</Link></Button
                >
            </EmptyState>
        </section>
        <Pager :page="enquiries" class="mt-8" />
    </PageShell>
</template>
