<script setup lang="ts">
import InboxList from '@/components/enquiries/InboxList.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import type { EnquiryRow, Paginated } from '@/types';

defineProps<{
    tab: string;
    tabs: { value: string; label: string; count: number }[];
    enquiries: Paginated<EnquiryRow>;
}>();
</script>

<template>
    <PageShell
        title="Enquiries"
        description="Messages from clients. Open one to reply, and we email your answer to them."
    >
        <section class="panel overflow-hidden p-0!">
            <TabLinks
                class="px-2 pt-1 sm:px-4"
                label="Folders"
                :items="
                    tabs.map((item) => ({
                        label: item.label,
                        count: item.count,
                        href: `/practice/enquiries?status=${item.value}`,
                        active: tab === item.value,
                    }))
                "
            />
            <InboxList
                v-if="enquiries.data.length"
                :rows="enquiries.data"
                base="/practice/enquiries"
            />
            <EmptyState
                v-else
                class="m-5"
                :title="
                    tab === 'unread' ? 'You are up to date' : 'Nothing here'
                "
            />
        </section>
        <Pager :page="enquiries" class="mt-8" />
    </PageShell>
</template>
