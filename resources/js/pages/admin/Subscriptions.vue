<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import SelectField from '@/components/form/SelectField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import type { Option, Paginated } from '@/types';

defineProps<{
    status: string | null;
    statuses: Option[];
    subscriptions: Paginated<{
        id: number;
        therapist_id: number;
        name: string;
        plan: string;
        interval: string;
        status: string;
        status_label: string;
        cancelling: boolean;
        period_end: string | null;
        attempts: number;
    }>;
}>();
</script>

<template>
    <PageShell
        title="Subscriptions"
        description="Open a practitioner to give, suspend or reactivate a package."
    >
        <SelectField
            class="w-60"
            label="Status"
            placeholder="Any"
            :model-value="status"
            :options="statuses"
            @update:model-value="
                router.get(
                    '/admin/subscriptions',
                    $event ? { status: $event } : {},
                )
            "
        />
        <TableBox v-if="subscriptions.data.length" class="mt-6">
            <thead>
                <tr>
                    <th>Practitioner</th>
                    <th>Package</th>
                    <th>Status</th>
                    <th>Current period ends</th>
                    <th>Failed payments</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in subscriptions.data" :key="row.id">
                    <td>
                        <Link
                            :href="`/admin/therapists/${row.therapist_id}`"
                            class="link"
                            >{{ row.name }}</Link
                        >
                    </td>
                    <td>{{ row.plan }}, {{ row.interval.toLowerCase() }}</td>
                    <td>
                        <StatusBadge
                            :status="row.status"
                            :label="row.status_label"
                        /><span v-if="row.cancelling" class="block"
                            >Ends after this period</span
                        >
                    </td>
                    <td>{{ row.period_end }}</td>
                    <td class="tabular-nums">{{ row.attempts }}</td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState v-else class="mt-6" title="No subscriptions here" />
        <Pager :page="subscriptions" class="mt-6" />
    </PageShell>
</template>
