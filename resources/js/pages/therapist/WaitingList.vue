<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import TableBox from '@/components/site/TableBox.vue';
import UpgradeNotice from '@/components/site/UpgradeNotice.vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

defineProps<{
    canUse: boolean;
    isEnabled: boolean;
    entries: Paginated<{
        id: number;
        name: string;
        email: string;
        phone: string | null;
        status: string;
        mode: string | null;
        joined: string;
        notified: string | null;
    }>;
}>();
const notify = (id: number) =>
    router.post(
        `/practice/waiting-list/${id}/notify`,
        {},
        { preserveScroll: true },
    );
</script>

<template>
    <PageShell
        title="Waiting list"
        description="People who asked to hear from you when you have space, longest waiting first."
    >
        <UpgradeNotice
            v-if="!canUse && !entries.total"
            title="Keep in touch when you are full"
            text="Visitors can join a list from your profile, and you tell them with one click when a place opens."
        />
        <template v-else>
            <p
                v-if="!isEnabled"
                class="mb-5 rounded-lg bg-warn-soft p-3 text-sm"
            >
                The waiting list is switched off, so nobody can join it.
                <Link href="/practice/calendar" class="link"
                    >Switch it on under booking rules</Link
                >.
            </p>
            <TableBox v-if="entries.data.length">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Contact</th>
                        <th>Consultation</th>
                        <th>Joined</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in entries.data" :key="row.id">
                        <td class="font-medium">{{ row.name }}</td>
                        <td>
                            <a :href="`mailto:${row.email}`" class="link">{{
                                row.email
                            }}</a>
                            <span v-if="row.phone" class="block">{{
                                row.phone
                            }}</span>
                        </td>
                        <td>{{ row.mode ?? 'Either' }}</td>
                        <td class="whitespace-nowrap">{{ row.joined }}</td>
                        <td>
                            <div class="flex justify-end gap-2">
                                <Button
                                    v-if="row.status === 'waiting' && canUse"
                                    size="sm"
                                    variant="outline"
                                    @click="notify(row.id)"
                                    >Say I have space</Button
                                >
                                <span
                                    v-else-if="row.notified"
                                    class="py-1.5 text-muted-foreground"
                                    >Told {{ row.notified }}</span
                                >
                                <ConfirmButton
                                    size="sm"
                                    variant="ghost"
                                    title="Remove this person?"
                                    :description="`${row.name} is taken off your list and their details are deleted.`"
                                    confirm="Remove"
                                    method="delete"
                                    :url="`/practice/waiting-list/${row.id}`"
                                    >Remove</ConfirmButton
                                >
                            </div>
                        </td>
                    </tr>
                </tbody>
            </TableBox>
            <EmptyState v-else title="Nobody is waiting" />
            <Pager :page="entries" class="mt-8" />
        </template>
    </PageShell>
</template>
