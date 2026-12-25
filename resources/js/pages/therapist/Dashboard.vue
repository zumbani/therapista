<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/site/EmptyState.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatTile from '@/components/site/StatTile.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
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
    counts: { enquiries: number; requests: number | null };
    stats: { totals: Totals; previous: Totals } | null;
    enquiries: {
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
</script>

<template>
    <PageShell :title="`Hello, ${name}`">
        <template #actions>
            <Button v-if="publicUrl" variant="outline" as-child
                ><a :href="publicUrl" target="_blank"
                    >See my profile<ExternalLink aria-hidden="true" /></a
            ></Button>
        </template>
        <div class="grid gap-8">
            <section
                v-if="!setup.submitted"
                class="rounded-2xl bg-mist p-6 sm:p-8"
            >
                <h2 class="display text-2xl">Finish your profile</h2>
                <p class="mt-1 text-muted-foreground">
                    Everything saves as you go, so you can stop at any point.
                </p>
                <div
                    class="mt-5 h-2.5 max-w-md overflow-hidden rounded-full bg-card"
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
                class="rounded-2xl bg-warn-soft p-6"
            >
                <h2 class="font-display text-xl">
                    Your profile is not listed yet
                </h2>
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

            <dl class="flex flex-wrap gap-x-10 gap-y-3 text-sm">
                <div class="flex items-center gap-2">
                    <dt class="text-muted-foreground">Listing</dt>
                    <dd>
                        <StatusBadge
                            :status="isListed ? 'active' : 'draft'"
                            :label="isListed ? 'Live' : 'Not live'"
                        />
                    </dd>
                </div>
                <div class="flex items-center gap-2">
                    <dt class="text-muted-foreground">Verification</dt>
                    <dd>
                        <Link href="/practice/verification"
                            ><StatusBadge v-bind="verification"
                        /></Link>
                    </dd>
                </div>
                <div class="flex items-center gap-2">
                    <dt class="text-muted-foreground">Package</dt>
                    <dd class="flex items-center gap-2">
                        <template v-if="subscription"
                            >{{ subscription.plan }}
                            <StatusBadge
                                :status="subscription.status"
                                :label="subscription.status_label"
                        /></template>
                        <Link v-else href="/practice/subscription" class="link"
                            >Choose a package</Link
                        >
                    </dd>
                </div>
            </dl>

            <section v-if="stats && setup.submitted">
                <h2 class="font-semibold">Last 30 days</h2>
                <div class="mt-3 grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <StatTile
                        label="Profile views"
                        :value="stats.totals.profile_views"
                        :previous="stats.previous.profile_views"
                    />
                    <StatTile
                        label="Contact clicks"
                        :value="stats.totals.contact_clicks"
                        :previous="stats.previous.contact_clicks"
                    />
                    <StatTile
                        label="Enquiries"
                        :value="stats.totals.enquiries"
                        :previous="stats.previous.enquiries"
                    />
                    <StatTile
                        v-if="upcoming"
                        label="Bookings"
                        :value="stats.totals.bookings"
                        :previous="stats.previous.bookings"
                    />
                </div>
            </section>

            <div v-if="setup.submitted" class="grid gap-8 lg:grid-cols-2">
                <section>
                    <div class="flex items-baseline justify-between">
                        <h2 class="font-semibold">
                            Enquiries<template v-if="counts.enquiries"
                                >: {{ counts.enquiries }} new</template
                            >
                        </h2>
                        <Link href="/practice/enquiries" class="link text-sm"
                            >All enquiries</Link
                        >
                    </div>
                    <ul v-if="enquiries.length" class="mt-3 divide-y border-y">
                        <li v-for="item in enquiries" :key="item.uuid">
                            <Link
                                :href="`/practice/enquiries/${item.uuid}`"
                                class="flex items-center justify-between gap-3 py-3 hover:text-primary"
                            >
                                <span>
                                    <span class="block font-medium">{{
                                        item.name
                                    }}</span>
                                    <span
                                        class="text-sm text-muted-foreground"
                                        >{{ item.ago }}</span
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
                        v-else
                        class="mt-3"
                        title="No enquiries yet"
                        text="A photo, clear fees and your medical aid plans help clients choose you."
                    />
                </section>
                <section>
                    <div class="flex items-baseline justify-between">
                        <h2 class="font-semibold">
                            Next appointments<template v-if="counts.requests"
                                >: {{ counts.requests }}
                                {{
                                    counts.requests === 1
                                        ? 'needs an answer'
                                        : 'need an answer'
                                }}</template
                            >
                        </h2>
                        <Link
                            v-if="upcoming"
                            href="/practice/bookings"
                            class="link text-sm"
                            >All appointments</Link
                        >
                    </div>
                    <template v-if="upcoming">
                        <ul
                            v-if="upcoming.length"
                            class="mt-3 divide-y border-y"
                        >
                            <li v-for="item in upcoming" :key="item.reference">
                                <Link
                                    :href="`/practice/bookings/${item.reference}`"
                                    class="flex items-center justify-between gap-3 py-3 hover:text-primary"
                                >
                                    <span>
                                        <span class="block font-medium">{{
                                            item.client
                                        }}</span>
                                        <span
                                            class="text-sm text-muted-foreground"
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
                            v-else
                            class="mt-3"
                            title="No appointments yet"
                            text="Clients can only book times you have opened."
                        >
                            <Button variant="outline" size="sm" as-child
                                ><Link href="/practice/calendar"
                                    >Set your availability</Link
                                ></Button
                            >
                        </EmptyState>
                    </template>
                    <p
                        v-else
                        class="mt-3 rounded-xl bg-muted p-5 text-sm leading-relaxed"
                    >
                        Online booking is part of Premium. Clients then choose
                        an open time themselves, and reminders go out for you.
                        <Link href="/practice/subscription" class="link"
                            >Compare packages</Link
                        >
                    </p>
                </section>
            </div>
        </div>
    </PageShell>
</template>
