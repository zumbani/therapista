<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import SelectField from '@/components/form/SelectField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import SearchBox from '@/components/site/SearchBox.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import type { Option, Paginated } from '@/types';

const props = defineProps<{
    status: string | null;
    statuses: Option[];
    q: string;
    bookings: Paginated<{
        id: number;
        reference: string;
        therapist: string;
        client: string;
        mode: string;
        starts: string;
        status: string;
        status_label: string;
        can_cancel: boolean;
    }>;
}>();
const filter = (status: unknown) =>
    router.get('/admin/bookings', {
        ...(props.q ? { q: props.q } : {}),
        ...(status ? { status: String(status) } : {}),
    });
</script>

<template>
    <PageShell
        title="Bookings"
        description="For support questions. What clients write to their practitioner is private and not shown here."
    >
        <div class="flex flex-wrap items-end gap-4">
            <SearchBox
                url="/admin/bookings"
                label="Reference, client email or practitioner"
                :value="q"
                :keep="{ status }"
            />
            <SelectField
                class="w-60"
                label="Status"
                placeholder="Any"
                :model-value="status"
                :options="statuses"
                @update:model-value="filter"
            />
        </div>
        <TableBox v-if="bookings.data.length" class="mt-6">
            <thead>
                <tr>
                    <th>Appointment</th>
                    <th>Reference</th>
                    <th>Practitioner</th>
                    <th>Client</th>
                    <th>Status</th>
                    <th><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in bookings.data" :key="row.id">
                    <td class="whitespace-nowrap">
                        {{ row.starts
                        }}<span class="block text-muted-foreground">{{
                            row.mode
                        }}</span>
                    </td>
                    <td>{{ row.reference }}</td>
                    <td>{{ row.therapist }}</td>
                    <td>{{ row.client }}</td>
                    <td>
                        <StatusBadge
                            :status="row.status"
                            :label="row.status_label"
                        />
                    </td>
                    <td>
                        <ConfirmButton
                            v-if="row.can_cancel"
                            size="sm"
                            title="Cancel this appointment?"
                            description="The client and the practitioner are both told."
                            reason="Reason, shown to the client"
                            reason-required
                            confirm="Cancel appointment"
                            :url="`/admin/bookings/${row.id}/cancel`"
                            >Cancel</ConfirmButton
                        >
                    </td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState v-else class="mt-6" title="No bookings match" />
        <Pager :page="bookings" class="mt-6" />
    </PageShell>
</template>
