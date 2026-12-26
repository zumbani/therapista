<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import ArticleStatistics from '@/components/articles/ArticleStatistics.vue';
import SelectField from '@/components/form/SelectField.vue';
import PageShell from '@/components/site/PageShell.vue';
import TableBox from '@/components/site/TableBox.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import type { ArticleFigures, Option } from '@/types';

type Figures = ArticleFigures & {
    other_profile_clicks: number;
    other_enquiries: number;
    other_bookings: number;
};
const props = defineProps<{
    days: number;
    by: string;
    groups: Option[];
    totals: Figures;
    series: { date: string; views: number }[];
    sources: { label: string; value: number }[];
    best: ({ id: number; title: string } & ArticleFigures)[];
    rows: ({ label: string; articles: number } & Figures)[];
}>();
const address = (days: number, by: string) =>
    `/admin/articles/statistics?days=${days}&by=${by}`;
</script>

<template>
    <PageShell
        title="Article statistics"
        description="Totals for every article. Visits by authors and staff are not counted, and nobody can be recognised from these figures."
    >
        <TabLinks
            label="Period"
            class="mb-6"
            :items="
                [7, 30, 90, 365].map((value) => ({
                    label: value === 365 ? '12 months' : `${value} days`,
                    href: address(value, by),
                    active: days === value,
                }))
            "
        />
        <ArticleStatistics
            :totals="totals"
            :series="series"
            :sources="sources"
        />
        <p class="mt-4 text-sm text-muted-foreground">
            Articles also led to {{ totals.other_profile_clicks }} profile
            visits, {{ totals.other_enquiries }} enquiries and
            {{ totals.other_bookings }} bookings with practitioners other than
            the author. Authors do not see these.
        </p>
        <section class="mt-8">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                <h2 class="font-semibold">Compare</h2>
                <SelectField
                    :model-value="props.by"
                    label="Compare by"
                    class="w-56"
                    :options="groups"
                    @update:model-value="
                        router.get(
                            address(days, String($event)),
                            {},
                            { preserveScroll: true },
                        )
                    "
                />
            </div>
            <TableBox>
                <thead>
                    <tr>
                        <th>
                            {{
                                groups.find((item) => item.value === by)?.label
                            }}
                        </th>
                        <th class="text-right">Articles read</th>
                        <th class="text-right">Views</th>
                        <th class="text-right">Reading time</th>
                        <th class="text-right">Shares</th>
                        <th class="text-right">Saved</th>
                        <th class="text-right">Profile visits</th>
                        <th class="text-right">Enquiries</th>
                        <th class="text-right">Bookings</th>
                    </tr>
                </thead>
                <tbody class="tabular-nums">
                    <tr v-for="row in rows" :key="row.label">
                        <td>{{ row.label }}</td>
                        <td class="text-right">{{ row.articles }}</td>
                        <td class="text-right">{{ row.views }}</td>
                        <td class="text-right">
                            {{ row.average_time ?? '–' }}
                        </td>
                        <td class="text-right">{{ row.shares }}</td>
                        <td class="text-right">{{ row.bookmarks }}</td>
                        <td class="text-right">
                            {{ row.profile_clicks + row.other_profile_clicks }}
                        </td>
                        <td class="text-right">
                            {{ row.enquiries + row.other_enquiries }}
                        </td>
                        <td class="text-right">
                            {{ row.bookings + row.other_bookings }}
                        </td>
                    </tr>
                    <tr v-if="!rows.length">
                        <td colspan="9" class="text-muted-foreground">
                            No readers in this period.
                        </td>
                    </tr>
                </tbody>
            </TableBox>
        </section>
        <section v-if="best.length" class="panel mt-8">
            <h2 class="font-semibold">Most read</h2>
            <ol class="mt-3 divide-y text-sm">
                <li
                    v-for="row in best"
                    :key="row.id"
                    class="flex justify-between gap-4 py-2.5"
                >
                    <Link :href="`/admin/articles/${row.id}`" class="link">{{
                        row.title
                    }}</Link>
                    <span class="tabular-nums">{{ row.views }} views</span>
                </li>
            </ol>
        </section>
    </PageShell>
</template>
