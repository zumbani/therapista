<script setup lang="ts">
import BarList from '@/components/charts/BarList.vue';
import LineChart from '@/components/charts/LineChart.vue';
import StatTile from '@/components/site/StatTile.vue';
import type { ArticleFigures } from '@/types';

/** The part of the figures that authors and staff both see. */
defineProps<{
    totals: ArticleFigures;
    series: { date: string; views: number }[];
    sources: { label: string; value: number }[];
}>();
</script>

<template>
    <div class="grid gap-6">
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <StatTile label="Views" :value="totals.views" />
            <StatTile
                label="Readers"
                :value="totals.visitors"
                note="Counted once a day"
            />
            <StatTile
                label="Average reading time"
                :value="totals.average_time ?? 'None yet'"
                note="Minutes and seconds"
            />
            <StatTile label="Shares" :value="totals.shares" />
            <StatTile label="Saved by readers" :value="totals.bookmarks" />
            <StatTile
                label="Helpful"
                :value="totals.helpful"
                :note="`${totals.not_helpful} said not helpful`"
            />
            <StatTile label="Profile visits" :value="totals.profile_clicks" />
            <StatTile label="Booking clicks" :value="totals.booking_clicks" />
            <StatTile label="Service clicks" :value="totals.service_clicks" />
            <StatTile
                label="Enquiries"
                :value="totals.enquiries"
                note="After reading an article"
            />
            <StatTile
                label="Bookings"
                :value="totals.bookings"
                note="After reading an article"
            />
        </div>
        <div class="grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
            <section class="panel min-w-0">
                <h2 class="mb-4 font-semibold">Views per day</h2>
                <LineChart
                    label="Views"
                    :points="
                        series.map((row) => ({
                            label: row.date,
                            value: row.views,
                        }))
                    "
                />
            </section>
            <section class="panel">
                <h2 class="mb-4 font-semibold">Where readers came from</h2>
                <BarList :items="sources" />
            </section>
        </div>
    </div>
</template>
