<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BarList from '@/components/charts/BarList.vue';
import LineChart from '@/components/charts/LineChart.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatTile from '@/components/site/StatTile.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import { shortDate } from '@/lib/dates';

type Metric = 'profile_views' | 'contact_clicks' | 'enquiries' | 'bookings';
const props = defineProps<{
    isAvailable: boolean;
    isAdvanced: boolean;
    days: number;
    stats: {
        series: ({ date: string } & Record<Metric, number>)[];
        totals: Record<Metric, number>;
        previous: Record<Metric, number>;
    };
    bookings: { service: string; mode: string; total: number }[] | null;
}>();

const metrics: { key: Metric; label: string }[] = [
    { key: 'profile_views', label: 'Profile views' },
    { key: 'contact_clicks', label: 'Contact clicks' },
    { key: 'enquiries', label: 'Enquiries' },
    { key: 'bookings', label: 'Bookings' },
];
const metric = ref<Metric>('profile_views');
const label = computed(
    () => metrics.find((item) => item.key === metric.value)!.label,
);
const points = computed(() =>
    props.stats.series.map((row) => ({
        label: shortDate(row.date),
        value: row[metric.value],
    })),
);
</script>

<template>
    <PageShell
        title="Statistics"
        description="How people find and contact you. Your own visits are not counted, and we never show who visited."
    >
        <div class="grid gap-8">
            <TabLinks
                v-if="isAdvanced"
                label="Period"
                :items="
                    [7, 30, 90, 365].map((value) => ({
                        label: value === 365 ? '12 months' : `${value} days`,
                        href: `/practice/analytics?days=${value}`,
                        active: days === value,
                    }))
                "
            />
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <button
                    v-for="item in metrics"
                    :key="item.key"
                    type="button"
                    class="rounded-xl text-left"
                    :class="{ 'ring-2 ring-primary': metric === item.key }"
                    :aria-pressed="metric === item.key"
                    @click="metric = item.key"
                >
                    <StatTile
                        :label="item.label"
                        :value="stats.totals[item.key]"
                        :previous="stats.previous[item.key]"
                    />
                </button>
            </div>
            <section class="panel">
                <h2 class="mb-4 font-semibold">{{ label }} per day</h2>
                <LineChart :label="label" :points="points" />
            </section>
            <section v-if="bookings?.length" class="panel max-w-2xl">
                <h2 class="mb-4 font-semibold">Bookings by service</h2>
                <BarList
                    :items="
                        bookings.map((row) => ({
                            label: `${row.service}, ${row.mode.toLowerCase()}`,
                            value: row.total,
                        }))
                    "
                />
            </section>
            <p v-if="!isAdvanced" class="text-sm text-muted-foreground">
                Premium adds longer periods and bookings by service.
                <Link href="/practice/subscription" class="link"
                    >Compare packages</Link
                >
            </p>
        </div>
    </PageShell>
</template>
