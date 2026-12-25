<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import EmptyState from '@/components/site/EmptyState.vue';
import MedicalAidNotice from '@/components/marketplace/MedicalAidNotice.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import VerifiedBadge from '@/components/site/VerifiedBadge.vue';
import { Button } from '@/components/ui/button';
import { useCompare } from '@/composables/useCompare';
import type { Seo, TherapistProfile } from '@/types';

const props = defineProps<{ therapists: TherapistProfile[]; seo: Seo }>();
const { has, toggle } = useCompare();

const none = 'Not stated';
const rows: { label: string; value: (item: TherapistProfile) => string }[] = [
    { label: 'Profession', value: (t) => t.discipline ?? none },
    {
        label: 'Registration',
        value: (t) =>
            t.registrations
                .map((row) => `${row.abbreviation} ${row.number}`)
                .join('\n') || none,
    },
    {
        label: 'Main focus',
        value: (t) => t.specialisations.join(', ') || none,
    },
    {
        label: 'Consultation',
        value: (t) =>
            [t.online && 'Online', t.in_person && 'Face-to-face']
                .filter(Boolean)
                .join(' and '),
    },
    {
        label: 'Services and fees',
        value: (t) =>
            t.services
                .map(
                    (service) =>
                        `${service.name}: ${service.modes
                            .map(
                                (mode) =>
                                    `${mode.fee} ${mode.mode === 'online' ? 'online' : 'face-to-face'} (${mode.duration} min)`,
                            )
                            .join(', ')}`,
                )
                .join('\n') || none,
    },
    {
        label: 'Medical aid',
        value: (t) =>
            t.medical_schemes
                .map(
                    (scheme) =>
                        `${scheme.name}: ${
                            scheme.plan_scope === 'all'
                                ? 'all plans'
                                : scheme.plan_scope === 'selected'
                                  ? scheme.plans.join(', ')
                                  : 'plans not confirmed'
                        }`,
                )
                .join('\n') || 'Private payment only',
    },
    {
        label: 'Locations',
        value: (t) =>
            t.locations.map((place) => place.area).join('\n') || 'Online only',
    },
    { label: 'Languages', value: (t) => t.languages.join(', ') || none },
    {
        label: 'New clients',
        value: (t) =>
            ({
                accepting: 'Accepting',
                limited: 'Limited availability',
                not_accepting: 'Not at the moment',
            })[t.client_status],
    },
    {
        label: 'Next open time',
        value: (t) =>
            t.can_book && t.next_available
                ? t.next_available
                : 'Ask by enquiry',
    },
];

function remove(therapist: TherapistProfile) {
    if (has(therapist.slug)) {
        toggle(therapist);
    }

    router.get(
        '/compare',
        {
            ids: props.therapists
                .filter((item) => item.slug !== therapist.slug)
                .map((item) => item.slug)
                .join(','),
        },
        { preserveScroll: true },
    );
}
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-10">
        <h1 class="display text-4xl">Compare therapists</h1>
        <EmptyState
            v-if="!therapists.length"
            class="mt-8"
            title="Nothing to compare yet"
            text="Choose the scales on up to four search results, then select Compare."
        >
            <Button as-child
                ><Link href="/therapists">Find a therapist</Link></Button
            >
        </EmptyState>
        <template v-else>
            <div
                class="mt-8 overflow-x-auto rounded-xl border bg-card"
                tabindex="0"
            >
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">
                        Practitioners side by side
                    </caption>
                    <thead>
                        <tr class="border-b align-top">
                            <td class="w-36 p-4"></td>
                            <th
                                v-for="item in therapists"
                                :key="item.id"
                                scope="col"
                                class="min-w-56 p-4 font-normal"
                            >
                                <div class="flex items-start justify-between">
                                    <PersonAvatar
                                        :name="item.name"
                                        :photo="item.photo"
                                        class="w-16"
                                    />
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Remove ${item.name}`"
                                        @click="remove(item)"
                                        ><X
                                    /></Button>
                                </div>
                                <Link
                                    :href="`/therapists/${item.slug}`"
                                    class="mt-3 block font-display text-lg font-medium hover:text-primary hover:underline"
                                    >{{ item.name }}</Link
                                >
                                <VerifiedBadge
                                    v-if="item.verified"
                                    short
                                    class="mt-1"
                                />
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="row in rows"
                            :key="row.label"
                            class="align-top"
                        >
                            <th
                                scope="row"
                                class="p-4 font-medium text-muted-foreground"
                            >
                                {{ row.label }}
                            </th>
                            <td
                                v-for="item in therapists"
                                :key="item.id"
                                class="p-4 leading-relaxed whitespace-pre-line"
                            >
                                {{ row.value(item) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <MedicalAidNotice class="mt-6" />
        </template>
    </div>
</template>
