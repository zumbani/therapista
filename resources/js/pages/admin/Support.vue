<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { router } from '@inertiajs/vue3';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

defineProps<{
    view: string;
    messages: Paginated<{
        id: number;
        name: string;
        email: string;
        subject: string;
        message: string;
        status: string;
        date: string;
    }>;
}>();
const mailto = (email: string, subject: string) =>
    `mailto:${email}?subject=${encodeURIComponent(`Re: ${subject}`)}`;
</script>

<template>
    <PageShell title="Support messages">
        <TabLinks
            label="Messages"
            :items="[
                {
                    label: 'Open',
                    href: '/admin/support',
                    active: view === 'open',
                },
                {
                    label: 'Closed',
                    href: '/admin/support?view=closed',
                    active: view === 'closed',
                },
            ]"
        />
        <ul v-if="messages.data.length" class="divide-y">
            <li v-for="row in messages.data" :key="row.id" class="py-6">
                <h2 class="font-semibold">{{ row.subject }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ row.name }}, {{ row.email }}, {{ row.date }}
                </p>
                <RichText
                    class="mt-2 max-w-3xl break-words"
                    :text="row.message"
                    no-links
                />
                <div class="mt-3 flex gap-2">
                    <Button size="sm" as-child
                        ><a :href="mailto(row.email, row.subject)"
                            >Answer by email</a
                        ></Button
                    >
                    <Button
                        size="sm"
                        variant="outline"
                        @click="
                            router.post(
                                `/admin/support/${row.id}`,
                                {},
                                { preserveScroll: true },
                            )
                        "
                        >{{ row.status === 'new' ? 'Close' : 'Reopen' }}</Button
                    >
                </div>
            </li>
        </ul>
        <EmptyState v-else class="mt-6" title="No messages" />
        <Pager :page="messages" class="mt-6" />
    </PageShell>
</template>
