<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { router } from '@inertiajs/vue3';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

defineProps<{
    view: string;
    reviews: Paginated<{
        id: number;
        therapist: string;
        name: string;
        rating: number;
        body: string | null;
        status: string;
        status_label: string;
        dispute: string | null;
        response: string | null;
        response_status: string | null;
        reports: string[];
        date: string;
    }>;
}>();
const decide = (id: number, target: string, decision: string) =>
    router.post(
        `/admin/reviews/${id}`,
        { target, decision },
        { preserveScroll: true },
    );
</script>

<template>
    <PageShell
        title="Reviews"
        description="Reject anything that names other people, shares someone’s diagnosis, or is abusive. A low rating is no reason to reject."
    >
        <TabLinks
            label="Reviews"
            :items="[
                {
                    label: 'To check',
                    href: '/admin/reviews',
                    active: view === 'queue',
                },
                {
                    label: 'All',
                    href: '/admin/reviews?view=all',
                    active: view === 'all',
                },
            ]"
        />
        <ul v-if="reviews.data.length" class="divide-y">
            <li v-for="row in reviews.data" :key="row.id" class="py-6">
                <div class="flex flex-wrap items-center gap-3">
                    <strong>{{ row.rating }} out of 5</strong>
                    <span
                        >{{ row.name }} about {{ row.therapist }},
                        {{ row.date }}</span
                    >
                    <StatusBadge
                        :status="row.status"
                        :label="row.status_label"
                    />
                </div>
                <RichText class="mt-2 max-w-3xl" :text="row.body" no-links />
                <RichText
                    v-if="row.dispute"
                    class="mt-2 text-sm"
                    lead="The practitioner objects:"
                    :text="row.dispute"
                />
                <RichText
                    v-for="(reason, index) in row.reports"
                    :key="index"
                    class="mt-2 text-sm"
                    lead="Reported:"
                    :text="reason"
                    no-links
                />
                <div class="mt-3 flex gap-2">
                    <Button
                        v-if="row.status !== 'approved' || row.reports.length"
                        size="sm"
                        @click="decide(row.id, 'review', 'approved')"
                        >{{
                            row.status === 'approved'
                                ? 'Keep published'
                                : 'Publish'
                        }}</Button
                    >
                    <Button
                        v-if="row.status !== 'rejected'"
                        size="sm"
                        variant="outline"
                        @click="decide(row.id, 'review', 'rejected')"
                        >Reject</Button
                    >
                </div>
                <div v-if="row.response" class="mt-4 border-l-2 pl-4">
                    <p class="text-sm font-medium">Practitioner’s reply</p>
                    <RichText class="max-w-3xl" :text="row.response" />
                    <div class="mt-2 flex gap-2">
                        <Button
                            v-if="row.response_status !== 'approved'"
                            size="sm"
                            @click="decide(row.id, 'response', 'approved')"
                            >Publish reply</Button
                        >
                        <Button
                            v-if="row.response_status !== 'rejected'"
                            size="sm"
                            variant="outline"
                            @click="decide(row.id, 'response', 'rejected')"
                            >Reject reply</Button
                        >
                    </div>
                </div>
            </li>
        </ul>
        <EmptyState v-else class="mt-6" title="Nothing to check" />
        <Pager :page="reviews" class="mt-6" />
    </PageShell>
</template>
