<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ArticleStatistics from '@/components/articles/ArticleStatistics.vue';
import PageShell from '@/components/site/PageShell.vue';
import TableBox from '@/components/site/TableBox.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import type { ArticleFigures } from '@/types';

const props = defineProps<{
    days: number;
    article: { id: number; title: string } | null;
    totals: ArticleFigures;
    series: { date: string; views: number }[];
    sources: { label: string; value: number }[];
    best: ({ id: number; title: string } & ArticleFigures)[];
}>();
const only = props.article ? `&article=${props.article.id}` : '';
</script>

<template>
    <PageShell
        :title="article ? 'Article statistics' : 'Statistics for my articles'"
        description="How your articles are read. Your own visits are not counted, and we never show who read them."
    >
        <template #above
            ><Link href="/practice/articles">My articles</Link></template
        >
        <p v-if="article" class="mb-4 text-lg font-semibold">
            {{ article.title }}
            <Link
                href="/practice/articles/statistics"
                class="link ml-2 text-sm font-normal"
                >All articles</Link
            >
        </p>
        <TabLinks
            label="Period"
            class="mb-6"
            :items="
                [7, 30, 90, 365].map((value) => ({
                    label: value === 365 ? '12 months' : `${value} days`,
                    href: `/practice/articles/statistics?days=${value}${only}`,
                    active: days === value,
                }))
            "
        />
        <ArticleStatistics
            :totals="totals"
            :series="series"
            :sources="sources"
        />
        <section v-if="!article && best.length" class="mt-8">
            <h2 class="mb-4 font-semibold">Most read</h2>
            <TableBox>
                <thead>
                    <tr>
                        <th>Article</th>
                        <th class="text-right">Views</th>
                        <th class="text-right">Reading time</th>
                        <th class="text-right">Profile visits</th>
                        <th class="text-right">Enquiries</th>
                        <th class="text-right">Bookings</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in best" :key="row.id">
                        <td class="min-w-56">
                            <Link
                                :href="`/practice/articles/statistics?article=${row.id}&days=${days}`"
                                class="link"
                                >{{ row.title }}</Link
                            >
                        </td>
                        <td class="text-right tabular-nums">{{ row.views }}</td>
                        <td class="text-right tabular-nums">
                            {{ row.average_time ?? '–' }}
                        </td>
                        <td class="text-right tabular-nums">
                            {{ row.profile_clicks }}
                        </td>
                        <td class="text-right tabular-nums">
                            {{ row.enquiries }}
                        </td>
                        <td class="text-right tabular-nums">
                            {{ row.bookings }}
                        </td>
                    </tr>
                </tbody>
            </TableBox>
        </section>
    </PageShell>
</template>
