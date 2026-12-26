<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CalendarCheck,
    ExternalLink,
    Inbox,
    ListChecks,
    MousePointerClick,
    Phone,
} from '@lucide/vue';
import { computed } from 'vue';
import BarChart from '@/components/charts/BarChart.vue';
import LineChart from '@/components/charts/LineChart.vue';
import TrendCard from '@/components/charts/TrendCard.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import PageShell from '@/components/site/PageShell.vue';
import ProgressTile from '@/components/site/ProgressTile.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import WaitingCard from '@/components/site/WaitingCard.vue';
import { Button } from '@/components/ui/button';
import { shortDate } from '@/lib/dates';
import { rand } from '@/lib/money';
import type { Setup, TherapistBooking } from '@/types';

type Totals = Record<
    'profile_views' | 'contact_clicks' | 'enquiries' | 'bookings',
    number
>;
const props = defineProps<{
    name: string;
    isListed: boolean;
    publicUrl: string | null;
    blockers: string[];
    setup: Setup;
    resumeStep: string | null;
    verification: { status: string; label: string };
    subscription: {
        plan: string;
        status: string;
        status_label: string;
    } | null;
    /** Enquiries of the last 30 days, and appointments still to come. */
    counts: {
        enquiries: number;
        unread: number;
        upcoming: number | null;
        confirmed: number | null;
    };
    stats: {
        totals: Totals;
        previous: Totals;
        series: ({ date: string } & Totals)[];
    } | null;
    months:
        | {
              label: string;
              profile_views: number;
              enquiries: number;
              bookings: number;
              value_cents: number;
          }[]
        | null;
    enquiries: {
        is_unread: boolean;
        uuid: string;
        name: string;
        status: string;
        status_label: string;
        ago: string;
    }[];
    upcoming: TherapistBooking[] | null;
}>();

const nextStep = computed(
    () => props.setup.steps.find((item) => !item.done) ?? props.setup.steps[0],
);
const number = (value: number) => value.toLocaleString('en-ZA');
const share = (part: number, whole: number) =>
    whole ? Math.round((part / whole) * 100) : 0;

const tiles = computed(() => {
    const { counts, setup, stats } = props;
    const done = setup.steps.filter((item) => item.done).length;
    const answered = counts.enquiries - counts.unread;
    const list = [
        {
            icon: ListChecks,
            value: `${done}/${setup.steps.length}`,
            label: 'Profile steps done',
            detail: props.isListed ? 'Your profile is live' : 'Not live yet',
            percent: share(done, setup.steps.length),
            color: 'var(--chart-1)',
            href: nextStep.value.href,
        },
        {
            icon: Inbox,
            value: `${answered}/${counts.enquiries}`,
            label: 'Enquiries opened',
            detail: `${counts.unread} unread in 30 days`,
            percent: share(answered, counts.enquiries),
            color: 'var(--chart-5)',
            href: '/practice/enquiries',
        },
    ];

    if (counts.upcoming !== null && counts.confirmed !== null) {
        list.push({
            icon: CalendarCheck,
            value: `${counts.confirmed}/${counts.upcoming}`,
            label: 'Appointments confirmed',
            detail: `${counts.upcoming - counts.confirmed} waiting for an answer`,
            percent: share(counts.confirmed, counts.upcoming),
            color: 'var(--chart-2)',
            href: '/practice/bookings',
        });
    } else if (stats) {
        list.push({
            icon: Phone,
            value: number(stats.totals.contact_clicks),
            label: 'Opened your contact details',
            detail: `From ${number(stats.totals.profile_views)} views, 30 days`,
            percent: share(
                stats.totals.contact_clicks,
                stats.totals.profile_views,
            ),
            color: 'var(--chart-2)',
            href: '/practice/analytics',
        });
    }

    if (stats) {
        const reached = stats.totals.enquiries + stats.totals.bookings;
        list.push({
            icon: MousePointerClick,
            value: number(reached),
            label: props.upcoming ? 'Enquiries and bookings' : 'Enquiries sent',
            detail: `From ${number(stats.totals.profile_views)} views, 30 days`,
            percent: share(reached, stats.totals.profile_views),
            color: 'var(--chart-3)',
            href: '/practice/analytics',
        });
    }

    return list;
});

/** Without online booking there are no sessions to add up, so views take their place. */
const canBook = computed(() => props.upcoming !== null);
const series = computed(() => [
    ...(canBook.value ? [{ name: 'Bookings', color: 'var(--chart-1)' }] : []),
    { name: 'Enquiries', color: 'var(--chart-2)' },
]);
const change = (key: keyof Totals) => {
    const difference = props.stats!.totals[key] - props.stats!.previous[key];

    return difference === 0
        ? 'same as before'
        : `${number(Math.abs(difference))} ${difference > 0 ? 'more' : 'fewer'}`;
};
</script>

<template>
    <PageShell title="Overview">
        <template #actions>
            <Button v-if="publicUrl" variant="outline" as-child
                ><a :href="publicUrl" target="_blank"
                    >See my profile<ExternalLink aria-hidden="true" /></a
            ></Button>
            <Button v-if="canBook" as-child
                ><Link href="/practice/calendar">My calendar</Link></Button
            >
        </template>
        <div class="grid gap-6">
            <section v-if="!setup.submitted" class="panel">
                <h2 class="display text-2xl">
                    Welcome, {{ name }}. Finish your profile
                </h2>
                <p class="mt-1 text-muted-foreground">
                    Everything saves as you go, so you can stop at any point.
                </p>
                <div
                    class="mt-5 h-2.5 max-w-md overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    :aria-valuenow="setup.percent"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-label="Profile progress"
                >
                    <div
                        class="h-full bg-primary"
                        :style="{ width: `${setup.percent}%` }"
                    />
                </div>
                <p class="mt-2 text-sm">{{ setup.percent }}% done</p>
                <Button class="mt-5" as-child
                    ><Link :href="nextStep.href"
                        >Continue with {{ nextStep.label.toLowerCase() }}</Link
                    ></Button
                >
            </section>
            <section
                v-else-if="blockers.length"
                class="rounded-xl bg-warn-soft p-6"
            >
                <h2 class="font-semibold">Your profile is not listed yet</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li v-for="item in blockers" :key="item">{{ item }}</li>
                </ul>
                <div class="mt-4 flex flex-wrap gap-3">
                    <Button variant="outline" size="sm" as-child
                        ><Link href="/practice/verification"
                            >Verification</Link
                        ></Button
                    >
                    <Button variant="outline" size="sm" as-child
                        ><Link href="/practice/subscription"
                            >Package</Link
                        ></Button
                    >
                    <Button variant="outline" size="sm" as-child
                        ><Link href="/practice/setup/profile"
                            >Profile</Link
                        ></Button
                    >
                </div>
            </section>

            <template v-if="setup.submitted">
                <div
                    class="grid gap-6 sm:grid-cols-2"
                    :class="{ 'xl:grid-cols-4': tiles.length === 4 }"
                >
                    <ProgressTile
                        v-for="tile in tiles"
                        :key="tile.label"
                        v-bind="tile"
                    />
                </div>

                <div
                    v-if="months && stats"
                    class="grid items-start gap-6 xl:grid-cols-[2fr_1fr]"
                >
                    <section class="panel p-0!">
                        <h2 class="border-b px-5 py-4 font-semibold sm:px-6">
                            {{
                                canBook
                                    ? 'Bookings and enquiries'
                                    : 'Enquiries'
                            }}, last 12 months
                        </h2>
                        <BarChart
                            class="p-5 sm:p-6"
                            label="Your months"
                            :series="series"
                            :points="
                                months.map((month) => ({
                                    label: month.label,
                                    values: canBook
                                        ? [month.bookings, month.enquiries]
                                        : [month.enquiries],
                                }))
                            "
                        />
                    </section>
                    <section class="panel overflow-hidden p-0!">
                        <h2 class="sr-only">Your practice</h2>
                        <TrendCard
                            :title="
                                canBook
                                    ? 'Value of booked sessions, 12 months'
                                    : 'Profile views, 12 months'
                            "
                            :format="canBook ? rand : number"
                            :months="
                                months.map((month) => ({
                                    label: month.label,
                                    value: canBook
                                        ? month.value_cents
                                        : month.profile_views,
                                }))
                            "
                        />
                        <dl
                            class="divide-y px-5 text-sm sm:px-6 [&_dt]:text-muted-foreground [&>div]:flex [&>div]:items-center [&>div]:justify-between [&>div]:gap-4 [&>div]:py-3"
                        >
                            <div>
                                <dt>Listing</dt>
                                <dd>
                                    <StatusBadge
                                        :status="isListed ? 'active' : 'draft'"
                                        :label="isListed ? 'Live' : 'Not live'"
                                    />
                                </dd>
                            </div>
                            <div>
                                <dt>Verification</dt>
                                <dd>
                                    <Link href="/practice/verification"
                                        ><StatusBadge v-bind="verification"
                                    /></Link>
                                </dd>
                            </div>
                            <div>
                                <dt>Package</dt>
                                <dd class="flex items-center gap-2">
                                    <template v-if="subscription"
                                        ><strong>{{
                                            subscription.plan
                                        }}</strong>
                                        <StatusBadge
                                            :status="subscription.status"
                                            :label="subscription.status_label"
                                    /></template>
                                    <Link
                                        v-else
                                        href="/practice/subscription"
                                        class="link"
                                        >Choose a package</Link
                                    >
                                </dd>
                            </div>
                            <div>
                                <dt>Profile views, 30 days</dt>
                                <dd class="text-right">
                                    <strong>{{
                                        number(stats.totals.profile_views)
                                    }}</strong>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ change('profile_views') }}</span
                                    >
                                </dd>
                            </div>
                            <div>
                                <dt>Contact clicks, 30 days</dt>
                                <dd class="text-right">
                                    <strong>{{
                                        number(stats.totals.contact_clicks)
                                    }}</strong>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ change('contact_clicks') }}</span
                                    >
                                </dd>
                            </div>
                        </dl>
                    </section>
                </div>

                <div class="grid items-start gap-6 lg:grid-cols-2">
                    <section class="panel p-0!">
                        <div
                            class="flex items-center justify-between gap-3 border-b px-5 py-4 sm:px-6"
                        >
                            <h2 class="font-semibold">Next appointments</h2>
                            <Link
                                v-if="upcoming"
                                href="/practice/bookings"
                                class="link text-sm"
                                >All appointments</Link
                            >
                        </div>
                        <ul v-if="upcoming?.length" class="divide-y">
                            <li v-for="item in upcoming" :key="item.reference">
                                <Link
                                    :href="`/practice/bookings/${item.reference}`"
                                    class="flex items-center justify-between gap-3 px-5 py-3 text-sm hover:bg-accent sm:px-6"
                                >
                                    <span>
                                        <span class="block font-medium">{{
                                            item.client
                                        }}</span>
                                        <span class="text-muted-foreground"
                                            >{{ item.date_label }},
                                            {{ item.time }},
                                            {{ item.mode_label }}</span
                                        >
                                    </span>
                                    <StatusBadge
                                        :status="item.status"
                                        :label="item.status_label"
                                    />
                                </Link>
                            </li>
                        </ul>
                        <EmptyState
                            v-else-if="upcoming"
                            class="m-5"
                            title="No appointments yet"
                            text="Clients can only book times you have opened."
                        >
                            <Button variant="outline" size="sm" as-child
                                ><Link href="/practice/calendar"
                                    >Open your calendar</Link
                                ></Button
                            >
                        </EmptyState>
                        <p v-else class="p-5 text-sm leading-relaxed sm:px-6">
                            Online booking is part of Premium. Clients then
                            choose an open time themselves, and reminders go out
                            for you.
                            <Link href="/practice/subscription" class="link"
                                >Compare packages</Link
                            >
                        </p>
                    </section>
                    <div class="grid gap-6">
                        <WaitingCard />
                        <section class="panel p-0!">
                            <div
                                class="flex items-center justify-between gap-3 border-b px-5 py-4 sm:px-6"
                            >
                                <h2 class="font-semibold">Latest enquiries</h2>
                                <Link
                                    href="/practice/enquiries"
                                    class="link text-sm"
                                    >All enquiries</Link
                                >
                            </div>
                            <ul v-if="enquiries.length" class="divide-y">
                                <li v-for="item in enquiries" :key="item.uuid">
                                    <Link
                                        :href="`/practice/enquiries/${item.uuid}`"
                                        class="flex items-center justify-between gap-3 px-5 py-3 text-sm hover:bg-accent sm:px-6"
                                    >
                                        <span>
                                            <span
                                                class="block"
                                                :class="
                                                    item.is_unread
                                                        ? 'font-bold'
                                                        : 'font-medium'
                                                "
                                                >{{ item.name }}</span
                                            >
                                            <span
                                                class="text-muted-foreground"
                                                >{{ item.ago }}</span
                                            >
                                        </span>
                                        <StatusBadge
                                            :status="
                                                item.is_unread
                                                    ? 'new'
                                                    : item.status
                                            "
                                            :label="
                                                item.is_unread
                                                    ? 'Unread'
                                                    : item.status_label
                                            "
                                        />
                                    </Link>
                                </li>
                            </ul>
                            <EmptyState
                                v-else
                                class="m-5"
                                title="No enquiries yet"
                                text="A photo, clear fees and your medical aid plans help clients choose you."
                            />
                        </section>
                    </div>
                </div>

                <section v-if="stats" class="panel p-0!">
                    <h2 class="border-b px-5 py-4 font-semibold sm:px-6">
                        Profile views, last 30 days
                    </h2>
                    <LineChart
                        class="p-5 sm:p-6"
                        label="Profile views"
                        :points="
                            stats.series.map((day) => ({
                                label: shortDate(day.date),
                                value: day.profile_views,
                            }))
                        "
                    />
                </section>
            </template>
        </div>
    </PageShell>
</template>
