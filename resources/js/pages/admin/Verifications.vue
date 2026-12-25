<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import type { Paginated } from '@/types';

defineProps<{
    view: string;
    verifications: Paginated<{
        id: number;
        name: string;
        discipline: string | null;
        status: string;
        status_label: string;
        submitted: string;
        reviewer: string | null;
    }>;
}>();
</script>

<template>
    <PageShell title="Verifications" description="Oldest first.">
        <TabLinks
            label="Verifications"
            :items="[
                {
                    label: 'To review',
                    href: '/admin/verifications',
                    active: view === 'open',
                },
                {
                    label: 'Decided',
                    href: '/admin/verifications?view=decided',
                    active: view === 'decided',
                },
            ]"
        />
        <ul v-if="verifications.data.length" class="divide-y">
            <li v-for="row in verifications.data" :key="row.id">
                <Link
                    :href="`/admin/verifications/${row.id}`"
                    class="flex flex-wrap items-center justify-between gap-3 py-4 hover:text-primary"
                >
                    <span>
                        <span class="block font-medium">{{ row.name }}</span>
                        <span class="text-sm text-muted-foreground"
                            >{{ row.discipline }}, sent {{ row.submitted
                            }}<template v-if="row.reviewer"
                                >, with {{ row.reviewer }}</template
                            ></span
                        >
                    </span>
                    <StatusBadge
                        :status="row.status"
                        :label="row.status_label"
                    />
                </Link>
            </li>
        </ul>
        <EmptyState v-else class="mt-6" title="Nothing here" />
        <Pager :page="verifications" class="mt-6" />
    </PageShell>
</template>
