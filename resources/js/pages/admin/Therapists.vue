<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import SelectField from '@/components/form/SelectField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import SearchBox from '@/components/site/SearchBox.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import type { Option, Paginated } from '@/types';

const props = defineProps<{
    filters: Record<string, string>;
    verificationOptions: Option[];
    plans: Option[];
    therapists: Paginated<{
        id: number;
        name: string;
        email: string;
        discipline: string | null;
        verification: string;
        verification_label: string;
        plan: string | null;
        subscription_label: string | null;
        listed: boolean;
        suspended: boolean;
        joined: string;
    }>;
}>();
const filter = (key: string, value: unknown) =>
    router.get(
        '/admin/therapists',
        Object.fromEntries(
            Object.entries({ ...props.filters, [key]: value }).filter(
                ([, item]) => item,
            ),
        ) as Record<string, string>,
        { preserveState: true },
    );
</script>

<template>
    <PageShell title="Therapists">
        <div class="flex flex-wrap items-end gap-4">
            <SearchBox
                url="/admin/therapists"
                label="Name, email or registration number"
                :value="filters.q"
                :keep="filters"
            />
            <SelectField
                label="Verification"
                placeholder="Any"
                :model-value="filters.verification ?? null"
                :options="verificationOptions"
                @update:model-value="filter('verification', $event)"
            />
            <SelectField
                label="Listing"
                placeholder="Any"
                :model-value="filters.listing ?? null"
                :options="[
                    { value: 'listed', label: 'Listed' },
                    { value: 'unlisted', label: 'Not listed' },
                    { value: 'suspended', label: 'Suspended' },
                ]"
                @update:model-value="filter('listing', $event)"
            />
            <SelectField
                label="Package"
                placeholder="Any"
                :model-value="filters.plan ?? null"
                :options="plans"
                @update:model-value="filter('plan', $event)"
            />
        </div>
        <TableBox v-if="therapists.data.length" class="mt-6">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Profession</th>
                    <th>Verification</th>
                    <th>Package</th>
                    <th>Listing</th>
                    <th>Joined</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in therapists.data" :key="row.id">
                    <td>
                        <Link
                            :href="`/admin/therapists/${row.id}`"
                            class="link"
                            >{{ row.name }}</Link
                        >
                        <span class="block text-muted-foreground">{{
                            row.email
                        }}</span>
                    </td>
                    <td>{{ row.discipline ?? 'Not chosen' }}</td>
                    <td>
                        <StatusBadge
                            :status="row.verification"
                            :label="row.verification_label"
                        />
                    </td>
                    <td>
                        {{ row.plan ?? 'None'
                        }}<span class="block text-muted-foreground">{{
                            row.subscription_label
                        }}</span>
                    </td>
                    <td>
                        {{
                            row.suspended
                                ? 'Suspended'
                                : row.listed
                                  ? 'Listed'
                                  : 'Not listed'
                        }}
                    </td>
                    <td class="whitespace-nowrap">{{ row.joined }}</td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState v-else class="mt-6" title="Nobody matches" />
        <Pager :page="therapists" class="mt-6" />
    </PageShell>
</template>
