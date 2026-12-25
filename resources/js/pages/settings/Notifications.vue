<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

type Item = {
    id: string;
    text: string;
    url: string | null;
    read: boolean;
    ago: string;
};
defineProps<{ inbox: Paginated<Item> }>();

const markAll = () =>
    router.post('/notifications/read', {}, { preserveScroll: true });

function open(item: Item) {
    router.post(
        '/notifications/read',
        { id: item.id },
        {
            preserveScroll: true,
            onSuccess: () => {
                if (item.url) {
                    router.visit(item.url);
                }
            },
        },
    );
}
</script>

<template>
    <PageShell title="Notifications" narrow>
        <template #actions>
            <Button
                v-if="inbox.data.some((item) => !item.read)"
                variant="outline"
                @click="markAll"
                >Mark all as read</Button
            >
            <Button variant="ghost" as-child
                ><Link href="/settings/notifications"
                    >Choose what we send</Link
                ></Button
            >
        </template>
        <ul v-if="inbox.data.length" class="divide-y border-y">
            <li v-for="item in inbox.data" :key="item.id">
                <button
                    type="button"
                    class="flex w-full items-start gap-3 py-4 text-left hover:text-primary"
                    @click="open(item)"
                >
                    <span
                        class="mt-2 size-2 shrink-0 rounded-full"
                        :class="item.read ? 'bg-transparent' : 'bg-clay'"
                        aria-hidden="true"
                    />
                    <span>
                        <span :class="{ 'font-semibold': !item.read }">{{
                            item.text
                        }}</span>
                        <span class="block text-sm text-muted-foreground"
                            >{{ item.ago
                            }}<span v-if="!item.read" class="sr-only"
                                >, unread</span
                            ></span
                        >
                    </span>
                </button>
            </li>
        </ul>
        <EmptyState v-else title="No notifications yet" />
        <Pager :page="inbox" class="mt-8" />
    </PageShell>
</template>
