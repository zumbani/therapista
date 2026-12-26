<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Flag } from '@lucide/vue';
import { reactive } from 'vue';
import AdminTabs from '@/components/articles/AdminTabs.vue';
import Combobox from '@/components/form/Combobox.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';
import type { ArticleRow, Option, Paginated } from '@/types';

const props = defineProps<{
    view: 'queue' | 'all' | 'deleted';
    filter: Partial<
        Record<
            'q' | 'category' | 'author' | 'province' | 'status',
            string | number | null
        >
    >;
    articles: Paginated<
        ArticleRow & {
            author: string;
            profession: string | null;
            province: string | null;
            is_urgent: boolean;
            waiting: string | null;
        }
    >;
    queued: number;
    statuses: Option[];
    categories: Option[];
    authors: Option[];
    provinces: Option[];
}>();

const number = (value: string | number | null | undefined) =>
    value ? Number(value) : null;
const filter = reactive({
    q: props.filter.q ?? '',
    category: number(props.filter.category),
    author: number(props.filter.author),
    province: number(props.filter.province),
    status: props.filter.status ?? null,
});
const isFiltered = Object.values(props.filter).some(
    (value) => value && value !== props.view,
);
const apply = () =>
    router.get(
        '/admin/articles',
        Object.fromEntries(
            Object.entries({
                view: props.view === 'queue' ? null : props.view,
                ...filter,
            }).filter(([, value]) => value),
        ) as Record<string, string>,
        { preserveScroll: true },
    );
</script>

<template>
    <PageShell title="Articles">
        <AdminTabs :current="view" :waiting="queued" />
        <form
            class="mt-6 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1fr_1fr_auto]"
            role="search"
            @submit.prevent="apply"
        >
            <TextField
                v-model="filter.q"
                type="search"
                label="Title or author"
            />
            <SelectField
                v-model="filter.category"
                label="Category"
                placeholder="Any"
                :options="categories"
            />
            <Combobox
                v-model="filter.author"
                label="Author"
                placeholder="Anyone"
                :options="authors"
            />
            <SelectField
                v-model="filter.province"
                label="Province"
                placeholder="Any"
                :options="provinces"
            />
            <SelectField
                v-model="filter.status"
                label="Status"
                placeholder="Any"
                :options="statuses"
            />
            <Button type="submit" variant="outline">Filter</Button>
        </form>
        <TableBox v-if="articles.data.length" class="mt-5">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Therapist</th>
                    <th>Profession</th>
                    <th>Category</th>
                    <th>Submitted</th>
                    <th>Last changed</th>
                    <th>Status</th>
                    <th v-if="view !== 'queue'" class="text-right">Views</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in articles.data" :key="row.id">
                    <td class="min-w-64">
                        <Link
                            :href="`/admin/articles/${row.id}`"
                            class="link"
                            >{{ row.title }}</Link
                        >
                        <span
                            v-if="row.is_urgent"
                            class="mt-1 flex items-center gap-1 text-xs font-medium text-destructive"
                            ><Flag class="size-3.5" aria-hidden="true" /> Urgent
                        </span>
                    </td>
                    <td>
                        {{ row.author }}
                        <span
                            v-if="row.province"
                            class="block text-xs text-muted-foreground"
                            >{{ row.province }}</span
                        >
                    </td>
                    <td>{{ row.profession ?? '–' }}</td>
                    <td>{{ row.category ?? '–' }}</td>
                    <td class="whitespace-nowrap">
                        {{ row.submitted ?? '–' }}
                        <span
                            v-if="row.waiting"
                            class="block text-xs text-muted-foreground"
                            >{{ row.waiting }}</span
                        >
                    </td>
                    <td class="whitespace-nowrap">{{ row.updated }}</td>
                    <td>
                        <div class="grid gap-1.5">
                            <StatusBadge
                                :status="row.status"
                                :label="row.status_label"
                            />
                            <StatusBadge
                                v-if="row.changes"
                                :status="row.changes.status"
                                :label="row.changes.label"
                            />
                            <span
                                v-if="row.scheduled"
                                class="text-xs whitespace-nowrap text-muted-foreground"
                                >{{ row.scheduled }}</span
                            >
                        </div>
                    </td>
                    <td v-if="view !== 'queue'" class="text-right tabular-nums">
                        {{ row.views }}
                    </td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState
            v-else
            class="mt-5"
            :title="
                isFiltered
                    ? 'No articles match'
                    : view === 'queue'
                      ? 'Nothing is waiting for a review'
                      : 'No articles here'
            "
        />
        <Pager :page="articles" class="mt-8" />
    </PageShell>
</template>
