<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { MoreHorizontal, Plus } from '@lucide/vue';
import SelectField from '@/components/form/SelectField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import SearchBox from '@/components/site/SearchBox.vue';
import StatTile from '@/components/site/StatTile.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import UpgradeNotice from '@/components/site/UpgradeNotice.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { ArticleFigures, ArticleRow, Option, Paginated } from '@/types';

type Row = ArticleRow & {
    can: Record<'update' | 'archive' | 'restore' | 'delete', boolean>;
};
defineProps<{
    canWrite: boolean;
    isPaused: boolean;
    pauseReason: string | null;
    isVerified: boolean;
    overview: Record<
        | 'total'
        | 'published'
        | 'draft'
        | 'submitted'
        | 'changes_requested'
        | 'rejected',
        number
    >;
    totals: ArticleFigures;
    statuses: Option[];
    show: string | null;
    q: string;
    articles: Paginated<Row>;
}>();

const create = () => router.post('/practice/articles');
const filter = (show: string | number | null | undefined, q: string) =>
    router.get(
        '/practice/articles',
        { ...(show ? { show } : {}), ...(q ? { q } : {}) },
        { preserveState: true, preserveScroll: true },
    );
const duplicate = (row: Row) =>
    router.post(`/practice/articles/${row.id}/duplicate`);
const archive = (row: Row) =>
    window.confirm(
        row.status === 'published'
            ? `Take "${row.title}" offline and archive it? Our editors have to publish it again if you change your mind.`
            : `Archive "${row.title}"?`,
    ) && router.post(`/practice/articles/${row.id}/archive`);
const restore = (row: Row) =>
    router.post(`/practice/articles/${row.id}/restore`);
const remove = (row: Row) =>
    window.confirm(`Delete the draft "${row.title}"?`) &&
    router.delete(`/practice/articles/${row.id}`);
</script>

<template>
    <PageShell title="My articles">
        <template #actions>
            <Button as-child variant="outline"
                ><Link href="/practice/articles/statistics"
                    >Statistics</Link
                ></Button
            >
            <Button v-if="canWrite" type="button" @click="create"
                ><Plus /> Create article</Button
            >
        </template>
        <UpgradeNotice
            v-if="!canWrite && !isPaused"
            class="mb-6"
            title="Share your knowledge with readers across South Africa"
            text="Writing articles is part of our larger packages. Every article links to your profile and booking page."
        />
        <div
            v-if="isPaused"
            class="mb-6 rounded-xl bg-warn-soft px-5 py-4 text-sm"
        >
            <p class="font-semibold">Your access to articles is paused</p>
            <p class="mt-1">{{ pauseReason }}</p>
        </div>
        <p
            v-else-if="canWrite && !isVerified"
            class="mb-6 rounded-xl bg-info-soft px-5 py-4 text-sm"
        >
            You can write drafts now. To submit one, your profile must be
            verified first.
            <Link href="/practice/verification" class="link"
                >Go to verification</Link
            >
        </p>
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
            <StatTile label="Articles" :value="overview.total" />
            <StatTile label="Published" :value="overview.published" />
            <StatTile label="Drafts" :value="overview.draft" />
            <StatTile label="With our editors" :value="overview.submitted" />
            <StatTile
                label="Changes needed"
                :value="overview.changes_requested"
            />
            <StatTile label="Not accepted" :value="overview.rejected" />
        </div>
        <dl
            class="panel mt-4 grid grid-cols-2 gap-x-6 gap-y-4 text-sm sm:grid-cols-4"
        >
            <div>
                <dt class="text-muted-foreground">Views</dt>
                <dd class="text-xl font-semibold tabular-nums">
                    {{ totals.views.toLocaleString('en-ZA') }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Saved by readers</dt>
                <dd class="text-xl font-semibold tabular-nums">
                    {{ totals.bookmarks }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Shares</dt>
                <dd class="text-xl font-semibold tabular-nums">
                    {{ totals.shares }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Average reading time</dt>
                <dd class="text-xl font-semibold tabular-nums">
                    {{ totals.average_time ?? 'None yet' }}
                </dd>
            </div>
        </dl>
        <div class="mt-8 mb-4 flex flex-wrap items-end justify-between gap-3">
            <SearchBox
                url="/practice/articles"
                label="Search my articles"
                :value="q"
                :keep="{ show }"
            />
            <SelectField
                :model-value="show"
                label="Status"
                hide-label
                placeholder="All except archived"
                class="w-56"
                :options="statuses"
                @update:model-value="filter($event, q)"
            />
        </div>
        <TableBox v-if="articles.data.length">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Category</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Updated</th>
                    <th>Submitted</th>
                    <th>Published</th>
                    <th class="text-right">Views</th>
                    <th><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in articles.data" :key="row.id">
                    <td class="min-w-64">
                        <Link
                            :href="`/practice/articles/${row.id}`"
                            class="link"
                            >{{ row.title }}</Link
                        >
                    </td>
                    <td>{{ row.category ?? 'None yet' }}</td>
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
                        </div>
                    </td>
                    <td class="whitespace-nowrap">{{ row.created }}</td>
                    <td class="whitespace-nowrap">{{ row.updated }}</td>
                    <td class="whitespace-nowrap">
                        {{ row.submitted ?? '–' }}
                    </td>
                    <td class="whitespace-nowrap">
                        {{ row.scheduled ?? row.published ?? '–' }}
                    </td>
                    <td class="text-right tabular-nums">{{ row.views }}</td>
                    <td class="text-right">
                        <DropdownMenu>
                            <DropdownMenuTrigger
                                class="rounded-lg p-1.5 hover:bg-accent"
                                :aria-label="`Actions for ${row.title}`"
                                ><MoreHorizontal class="size-5"
                            /></DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="min-w-44">
                                <DropdownMenuItem as-child
                                    ><Link
                                        :href="`/practice/articles/${row.id}`"
                                        class="w-full cursor-pointer"
                                        >{{
                                            !row.can.update
                                                ? 'Open'
                                                : row.status === 'published'
                                                  ? 'Edit published article'
                                                  : 'Edit draft'
                                        }}</Link
                                    ></DropdownMenuItem
                                >
                                <DropdownMenuItem v-if="row.slug" as-child
                                    ><a
                                        :href="`/articles/${row.slug}`"
                                        class="w-full cursor-pointer"
                                        >View article</a
                                    ></DropdownMenuItem
                                >
                                <DropdownMenuItem v-else as-child
                                    ><a
                                        :href="`/practice/articles/${row.id}/preview`"
                                        target="_blank"
                                        class="w-full cursor-pointer"
                                        >Preview</a
                                    ></DropdownMenuItem
                                >
                                <DropdownMenuItem as-child
                                    ><Link
                                        :href="`/practice/articles/statistics?article=${row.id}`"
                                        class="w-full cursor-pointer"
                                        >Statistics</Link
                                    ></DropdownMenuItem
                                >
                                <DropdownMenuItem
                                    v-if="canWrite"
                                    @select="duplicate(row)"
                                    >Duplicate</DropdownMenuItem
                                >
                                <DropdownMenuItem
                                    v-if="row.can.archive"
                                    @select="archive(row)"
                                    >Archive</DropdownMenuItem
                                >
                                <DropdownMenuItem
                                    v-if="row.can.restore"
                                    @select="restore(row)"
                                    >Restore</DropdownMenuItem
                                >
                                <DropdownMenuItem
                                    v-if="row.can.delete"
                                    class="text-destructive"
                                    @select="remove(row)"
                                    >Delete draft</DropdownMenuItem
                                >
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState
            v-else
            :title="show || q ? 'No articles match' : 'No articles yet'"
            :text="
                show || q
                    ? undefined
                    : 'Write about a question your clients often ask. Drafts save by themselves, and our editors help before anything is published.'
            "
        >
            <Button v-if="canWrite && !show && !q" type="button" @click="create"
                >Create article</Button
            >
            <Link href="/contribute" class="link self-center"
                >Read the guidelines</Link
            >
        </EmptyState>
        <Pager :page="articles" class="mt-8" />
    </PageShell>
</template>
