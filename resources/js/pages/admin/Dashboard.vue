<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import LineChart from '@/components/charts/LineChart.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatTile from '@/components/site/StatTile.vue';
import { shortDate, todayInSouthAfrica, addDays } from '@/lib/dates';
import { rand } from '@/lib/money';

const props = defineProps<{
    overview: Record<string, number> | null;
    queue: { label: string; count: number; href: string }[];
    trend: { rows: [string, number, number][] } | null;
}>();

// Days without a registration are missing from the report, but belong on the line as zero.
const points = computed(() => {
    const counts = new Map(
        props.trend?.rows.map((row) => [row[0], row[1]]) ?? [],
    );
    const today = todayInSouthAfrica();

    return Array.from({ length: 30 }, (_, index) => {
        const date = addDays(today, index - 29);

        return { label: shortDate(date), value: counts.get(date) ?? 0 };
    });
});
const tiles = computed(() => {
    const o = props.overview;

    return o
        ? [
              {
                  title: 'Practitioners',
                  items: [
                      ['All therapists', o.therapists],
                      ['Listed', o.listed],
                      ['Verified', o.verified],
                      ['Not verified', o.unverified],
                      ['Waiting for verification', o.pending],
                      ['New in 30 days', o.registrations_30d],
                  ],
              },
              {
                  title: 'Subscriptions',
                  items: [
                      ['Monthly recurring revenue', rand(o.mrr_cents)],
                      [
                          'Yearly packages, per year',
                          rand(o.annual_revenue_cents),
                      ],
                      ['Active subscriptions', o.active_subscriptions],
                      ['Basic', o.basic],
                      ['Premium', o.premium],
                      ['Ended', o.expired_subscriptions],
                      ['Cancelled in 30 days', o.cancellations_30d],
                  ],
              },
              {
                  title: 'Activity',
                  items: [
                      ['Enquiries in 30 days', o.enquiries_30d],
                      ['Bookings so far', o.bookings_total],
                  ],
              },
          ]
        : [];
});
</script>

<template>
    <PageShell title="Overview">
        <div class="grid gap-10">
            <section v-if="queue.length">
                <h2 class="font-semibold">Waiting for you</h2>
                <ul class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="item in queue" :key="item.label">
                        <Link
                            :href="item.href"
                            class="flex items-center justify-between rounded-xl border p-4 hover:border-primary"
                            :class="item.count ? 'bg-clay-soft' : 'bg-card'"
                        >
                            {{ item.label }}
                            <strong class="text-xl tabular-nums">{{
                                item.count
                            }}</strong>
                        </Link>
                    </li>
                </ul>
            </section>
            <section v-if="trend" class="panel">
                <h2 class="mb-4 font-semibold">
                    Therapist registrations, last 30 days
                </h2>
                <LineChart label="Registrations" :points="points" />
            </section>
            <section v-for="group in tiles" :key="group.title">
                <h2 class="font-semibold">{{ group.title }}</h2>
                <div class="mt-3 grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <StatTile
                        v-for="item in group.items"
                        :key="item[0]"
                        :label="String(item[0])"
                        :value="item[1]"
                    />
                </div>
            </section>
        </div>
    </PageShell>
</template>
