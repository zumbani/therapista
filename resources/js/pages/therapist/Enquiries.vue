<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import type { Paginated } from '@/types';

defineProps<{
    tab: string;
    tabs: { value: string; label: string; count: number }[];
    enquiries: Paginated<{
        uuid: string;
        name: string;
        status: string;
        status_label: string;
        mode: string | null;
        ago: string;
    }>;
}>();
</script>

<template>
    <PageShell
        title="Enquiries"
        description="Messages sent from your profile. Reply by email or telephone, then mark them as contacted."
    >
        <TabLinks
            label="Enquiry status"
            :items="
                tabs.map((item) => ({
                    label: item.label,
                    count: item.count,
                    href: `/practice/enquiries?status=${item.value}`,
                    active: tab === item.value,
                }))
            "
        />
        <TableBox v-if="enquiries.data.length" class="mt-6">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Prefers</th>
                    <th>Received</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="item in enquiries.data" :key="item.uuid">
                    <td>
                        <Link
                            :href="`/practice/enquiries/${item.uuid}`"
                            class="link"
                            :class="{ 'font-semibold': item.status === 'new' }"
                            >{{ item.name }}</Link
                        >
                    </td>
                    <td>{{ item.mode ?? 'Either' }}</td>
                    <td class="whitespace-nowrap">{{ item.ago }}</td>
                    <td>
                        <StatusBadge
                            :status="item.status"
                            :label="item.status_label"
                        />
                    </td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState v-else class="mt-6" title="Nothing here" />
        <Pager :page="enquiries" class="mt-8" />
    </PageShell>
</template>
