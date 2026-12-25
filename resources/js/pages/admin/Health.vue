<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleX } from '@lucide/vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';

defineProps<{
    checks: { name: string; ok: boolean; detail: string; critical: boolean }[];
    webhooks: {
        id: number;
        status: string;
        key: string;
        error: string | null;
        at: string;
    }[];
}>();
</script>

<template>
    <PageShell
        title="System health"
        description="Failures here are also emailed to the operations address."
    >
        <ul class="grid gap-x-10 sm:grid-cols-2">
            <li
                v-for="check in checks"
                :key="check.name"
                class="flex gap-3 border-t py-3"
            >
                <component
                    :is="
                        check.ok
                            ? CircleCheck
                            : check.critical
                              ? CircleX
                              : CircleAlert
                    "
                    class="mt-0.5 size-5 shrink-0"
                    :class="
                        check.ok
                            ? 'text-good'
                            : check.critical
                              ? 'text-destructive'
                              : 'text-warn'
                    "
                    :aria-label="
                        check.ok
                            ? 'Working'
                            : check.critical
                              ? 'Failing'
                              : 'Needs attention'
                    "
                />
                <span>
                    <span class="font-medium">{{ check.name }}</span>
                    <span class="block text-sm text-muted-foreground">{{
                        check.detail
                    }}</span>
                </span>
            </li>
        </ul>
        <section v-if="webhooks.length" class="mt-10">
            <h2 class="display text-2xl">Messages from PayFast</h2>
            <TableBox class="mt-4">
                <thead>
                    <tr>
                        <th>Received</th>
                        <th>Reference</th>
                        <th>Status</th>
                        <th>Problem</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in webhooks" :key="row.id">
                        <td class="whitespace-nowrap">{{ row.at }}</td>
                        <td class="break-all">{{ row.key }}</td>
                        <td>
                            <StatusBadge
                                :status="row.status"
                                :label="row.status"
                            />
                        </td>
                        <td>{{ row.error }}</td>
                        <td>
                            <Button
                                v-if="row.status !== 'processed'"
                                size="sm"
                                variant="outline"
                                @click="
                                    router.post(
                                        `/admin/webhooks/${row.id}/retry`,
                                    )
                                "
                                >Try again</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </TableBox>
        </section>
    </PageShell>
</template>
