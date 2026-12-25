<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import SearchBox from '@/components/site/SearchBox.vue';
import TableBox from '@/components/site/TableBox.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

const props = defineProps<{
    resource: {
        key: string;
        label: string;
        singular: string;
        section: string;
        help: string | null;
        can_create: boolean;
        can_merge: boolean;
    };
    siblings: { key: string; label: string }[];
    columns: string[];
    rows: Paginated<{
        id: number;
        cells: (string | number | boolean | null)[];
    }>;
    q: string;
}>();
const base = computed(() => `/admin/data/${props.resource.key}`);
const show = (cell: string | number | boolean | null) =>
    typeof cell === 'boolean' ? (cell ? 'Yes' : 'No') : cell;
</script>

<template>
    <PageShell
        :title="resource.label"
        :description="resource.help ?? undefined"
    >
        <template #actions>
            <Button variant="outline" as-child
                ><a
                    :href="`${base}?format=csv${q ? `&q=${encodeURIComponent(q)}` : ''}`"
                    >Download CSV</a
                ></Button
            >
            <Button v-if="resource.can_create" as-child
                ><Link :href="`${base}/create`"
                    >Add {{ resource.singular }}</Link
                ></Button
            >
        </template>
        <TabLinks
            v-if="siblings.length > 1"
            class="mb-6"
            :label="resource.section"
            :items="
                siblings.map((item) => ({
                    label: item.label,
                    href: `/admin/data/${item.key}`,
                    active: item.key === resource.key,
                }))
            "
        />
        <SearchBox
            :key="resource.key"
            :url="base"
            :label="`Search ${resource.label.toLowerCase()}`"
            :value="q"
        />
        <TableBox v-if="rows.data.length" class="mt-6">
            <thead>
                <tr>
                    <th>No.</th>
                    <th v-for="column in columns" :key="column">
                        {{ column }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows.data" :key="row.id">
                    <td class="tabular-nums">{{ row.id }}</td>
                    <td v-for="(cell, index) in row.cells" :key="index">
                        <Link
                            v-if="index === 0"
                            :href="`${base}/${row.id}`"
                            class="link"
                            >{{ show(cell) ?? 'Open' }}</Link
                        >
                        <template v-else>{{ show(cell) }}</template>
                    </td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState v-else class="mt-6" title="Nothing found" />
        <Pager :page="rows" class="mt-6" />
    </PageShell>
</template>
