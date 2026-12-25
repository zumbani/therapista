<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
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
        <ul v-if="enquiries.data.length" class="divide-y">
            <li v-for="item in enquiries.data" :key="item.uuid">
                <Link
                    :href="`/practice/enquiries/${item.uuid}`"
                    class="flex items-center justify-between gap-4 py-4 hover:text-primary"
                >
                    <span>
                        <span
                            class="block"
                            :class="
                                item.status === 'new'
                                    ? 'font-semibold'
                                    : 'font-medium'
                            "
                            >{{ item.name }}</span
                        >
                        <span class="text-sm text-muted-foreground"
                            >{{ item.ago
                            }}<template v-if="item.mode"
                                >, prefers
                                {{ item.mode.toLowerCase() }}</template
                            ></span
                        >
                    </span>
                    <StatusBadge
                        :status="item.status"
                        :label="item.status_label"
                    />
                </Link>
            </li>
        </ul>
        <EmptyState v-else class="mt-6" title="Nothing here" />
        <Pager :page="enquiries" class="mt-8" />
    </PageShell>
</template>
