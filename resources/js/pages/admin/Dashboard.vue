<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    ChevronRight,
    CreditCard,
    MousePointerClick,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import ProgressTile from '@/components/admin/ProgressTile.vue';
import RevenueCard from '@/components/admin/RevenueCard.vue';
import BarChart from '@/components/charts/BarChart.vue';
import LineChart from '@/components/charts/LineChart.vue';
import PageShell from '@/components/site/PageShell.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import { Button } from '@/components/ui/button';
import { shortDate, todayInSouthAfrica, addDays } from '@/lib/dates';
import { rand } from '@/lib/money';

const props = defineProps<{
    overview: Record<string, number> | null;
    activity:
        | {
              label: string;
              bookings: number;
              enquiries: number;
              revenue_cents: number;
          }[]
        | null;
    /** Stage, total and percentage of profile views, over 30 days. */
    conversion: [string, number, number][] | null;
    featured:
        | {
              id: number;
              name: string;
              photo: string | null;
              place: string;
              until: string;
          }[]
        | null;
    trend: { rows: [string, number, number][] } | null;
}>();
const waiting = computed(() => usePage().props.waiting ?? []);
const share = (part: number, whole: number) =>
    whole ? Math.round((part / whole) * 100) : 0;

const tiles = computed(() => {
    const o = props.overview;

    if (!o) {
        return [];
    }

    const contacts = (props.conversion ?? []).filter(([stage]) =>
        ['Enquiries', 'Bookings'].includes(stage),
    );
    const reached = contacts.reduce((sum, [, count]) => sum + count, 0);
    const views = props.conversion?.[0]?.[1] ?? 0;

    return [
        {
            icon: Users,
            value: `${o.listed}/${o.therapists}`,
            label: 'Therapists listed',
            detail: `${o.registrations_30d} new in 30 days`,
            percent: share(o.listed, o.therapists),
            color: 'var(--chart-1)',
            href: '/admin/therapists',
        },
        {
            icon: BadgeCheck,
            value: `${o.verified}/${o.therapists}`,
            label: 'Therapists verified',
            detail: `${o.pending} waiting for a check`,
            percent: share(o.verified, o.therapists),
            color: 'var(--chart-5)',
            href: '/admin/therapists?verification=verified',
        },
        {
            icon: CreditCard,
            value: `${o.premium}/${o.active_subscriptions}`,
            label: 'On Premium',
            detail: `${o.basic} on Basic`,
            percent: share(o.premium, o.active_subscriptions),
            color: 'var(--chart-2)',
            href: '/admin/subscriptions',
        },
        {
            icon: MousePointerClick,
            value: reached.toLocaleString('en-ZA'),
            label: 'Enquiries and bookings',
            detail: `From ${views.toLocaleString('en-ZA')} profile views, 30 days`,
            percent: share(reached, views),
            color: 'var(--chart-3)',
            href: '/admin/reports/conversion',
        },
    ];
});
const money = computed(() => {
    const o = props.overview;

    return o
        ? [
              ['Monthly recurring revenue', rand(o.mrr_cents)],
              ['Yearly packages, per year', rand(o.annual_revenue_cents)],
              ['Active subscriptions', o.active_subscriptions],
              ['Cancelled in 30 days', o.cancellations_30d],
              ['Ended', o.expired_subscriptions],
          ]
        : [];
});
const months = computed(() =>
    (props.activity ?? []).map((month) => ({
        label: month.label,
        values: [month.bookings, month.enquiries],
    })),
);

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
</script>

<template>
    <PageShell title="Overview">
        <template v-if="overview" #actions>
            <Button variant="outline" as-child
                ><Link href="/admin/reports">All reports</Link></Button
            >
        </template>
        <div class="grid gap-6">
            <div
                v-if="tiles.length"
                class="grid gap-6 sm:grid-cols-2 xl:grid-cols-4"
            >
                <ProgressTile
                    v-for="tile in tiles"
                    :key="tile.label"
                    v-bind="tile"
                />
            </div>

            <div
                v-if="activity"
                class="grid items-start gap-6 xl:grid-cols-[2fr_1fr]"
            >
                <section class="panel p-0!">
                    <h2 class="border-b px-5 py-4 font-semibold sm:px-6">
                        Bookings and enquiries, last 12 months
                    </h2>
                    <BarChart
                        class="p-5 sm:p-6"
                        label="Bookings and enquiries by month"
                        :series="[
                            { name: 'Bookings', color: 'var(--chart-1)' },
                            { name: 'Enquiries', color: 'var(--chart-2)' },
                        ]"
                        :points="months"
                    />
                </section>
                <section class="panel overflow-hidden p-0!">
                    <h2 class="sr-only">Income</h2>
                    <RevenueCard
                        :months="
                            activity.map((month) => ({
                                label: month.label,
                                cents: month.revenue_cents,
                            }))
                        "
                    />
                    <dl class="divide-y px-5 sm:px-6">
                        <div
                            v-for="[label, value] in money"
                            :key="label"
                            class="flex justify-between gap-4 py-3 text-sm"
                        >
                            <dt class="text-muted-foreground">{{ label }}</dt>
                            <dd class="font-semibold tabular-nums">
                                {{ value }}
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>

            <div class="grid items-start gap-6 lg:grid-cols-2">
                <section v-if="waiting.length" class="panel p-0!">
                    <h2 class="border-b px-5 py-4 font-semibold sm:px-6">
                        Waiting for you
                    </h2>
                    <ul class="divide-y">
                        <li v-for="item in waiting" :key="item.label">
                            <Link
                                :href="item.href"
                                class="flex items-center gap-3 px-5 py-3 text-sm hover:bg-accent sm:px-6"
                            >
                                {{ item.label }}
                                <strong
                                    class="ml-auto min-w-7 rounded-full px-2 py-0.5 text-center tabular-nums"
                                    :class="
                                        item.count
                                            ? 'bg-primary text-primary-foreground'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                    >{{ item.count }}</strong
                                >
                                <ChevronRight
                                    class="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    </ul>
                </section>
                <section v-if="featured" class="panel p-0!">
                    <div
                        class="flex items-center justify-between gap-3 border-b px-5 py-4 sm:px-6"
                    >
                        <h2 class="font-semibold">Featured now</h2>
                        <Link href="/admin/featured" class="link text-sm"
                            >Manage</Link
                        >
                    </div>
                    <ul v-if="featured.length" class="divide-y">
                        <li
                            v-for="item in featured"
                            :key="item.id"
                            class="flex items-center gap-3 px-5 py-2.5 text-sm sm:px-6"
                        >
                            <PersonAvatar
                                :name="item.name"
                                :photo="item.photo"
                                class="w-9 shrink-0 rounded-full! text-sm!"
                            />
                            <span class="min-w-0">
                                <span class="block truncate font-medium">{{
                                    item.name
                                }}</span>
                                <span class="block text-muted-foreground">{{
                                    item.place
                                }}</span>
                            </span>
                            <span
                                class="ml-auto whitespace-nowrap text-muted-foreground"
                                >Until {{ item.until }}</span
                            >
                        </li>
                    </ul>
                    <p v-else class="px-6 py-5 text-sm text-muted-foreground">
                        Nobody is featured. Choose someone, and they appear at
                        the top of the homepage.
                    </p>
                </section>
            </div>

            <section v-if="trend" class="panel p-0!">
                <h2 class="border-b px-5 py-4 font-semibold sm:px-6">
                    Therapist registrations, last 30 days
                </h2>
                <LineChart
                    class="p-5 sm:p-6"
                    label="Registrations"
                    :points="points"
                />
            </section>
        </div>
    </PageShell>
</template>
