<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { SlidersHorizontal, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import SelectField from '@/components/form/SelectField.vue';
import Accordion from '@/components/marketplace/Accordion.vue';
import SearchFilters from '@/components/marketplace/SearchFilters.vue';
import type { Filters } from '@/components/marketplace/SearchFilters.vue';
import TherapistCard from '@/components/marketplace/TherapistCard.vue';
import Crumbs from '@/components/site/Crumbs.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type {
    Option,
    Paginated,
    SchemeOption,
    Seo,
    TherapistCard as Card,
} from '@/types';

const props = defineProps<{
    landing: {
        heading: string;
        intro: string;
        image?: string | null;
        image_alt?: string;
        faqs: { question: string; answer: string }[];
    } | null;
    filters: Filters;
    locationLabel: string | null;
    locationIgnored: boolean;
    options: {
        categories: Option[];
        disciplines: Option[];
        languages: Option[];
        populations: Option[];
        provinces: Option[];
        authorities: Option[];
        schemes: SchemeOption[];
    };
    results: Paginated<Card>;
    featured: Card[];
    favourites: number[];
    seo: Seo;
}>();

const isOpen = ref(false);
const isLoading = ref(false);

function search(filters: Filters) {
    const query = Object.fromEntries(
        Object.entries(filters).filter(
            ([, value]) =>
                value !== null && value !== undefined && value !== '',
        ),
    ) as Record<string, string | number>;

    router.get('/therapists', query, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (isLoading.value = true),
        onFinish: () => (isLoading.value = false),
    });
}

const labels: Record<string, string> = {
    online: 'Online',
    in_person: 'Face-to-face',
    both: 'Online and face-to-face',
    today: 'Open today',
    week: 'Open in the next 7 days',
    female: 'Woman',
    male: 'Man',
    'non-binary': 'Non-binary',
};
const lists: Record<string, keyof typeof props.options> = {
    specialisation: 'categories',
    discipline: 'disciplines',
    language: 'languages',
    for: 'populations',
};

/** Every active filter as a chip that can be removed on its own. */
const chips = computed(() => {
    const f = props.filters;
    const result: { label: string; without: Filters }[] = [];

    for (const [key, source] of Object.entries(lists)) {
        const values = String(f[key] ?? '')
            .split(',')
            .filter(Boolean);

        for (const value of values) {
            result.push({
                label:
                    (props.options[source] as Option[]).find(
                        (item) => item.value === value,
                    )?.label ?? value,
                without: {
                    [key]: values.filter((item) => item !== value).join(','),
                },
            });
        }
    }

    const add = (key: string, label: string, without: Filters = {}) =>
        f[key] && result.push({ label, without: { [key]: null, ...without } });

    add('province', props.locationLabel ?? '', {
        city: null,
        suburb: null,
        radius: null,
    });
    add('radius', `Within ${f.radius} km`);
    add('mode', labels[String(f.mode)]);
    const scheme = props.options.schemes.find((row) => row.value === f.scheme);
    add('scheme', scheme?.label ?? '', { plan: null });
    add(
        'plan',
        scheme?.plans.find((row) => row.value === String(f.plan))?.label ?? '',
    );
    add('medical_aid', 'Accepts medical aid');
    add('min_fee', `From R${f.min_fee}`);
    add('max_fee', `Up to R${f.max_fee}`);
    add('accepting', 'Accepting new clients');
    add('verified', 'Verified');
    add('bookable', 'Book online');
    add('available', labels[String(f.available)]);
    add('gender', labels[String(f.gender)]);
    add('registered_with', `${f.registered_with} registered`);
    add('name', `Name: ${f.name}`);

    return result;
});

const sorts = computed(() =>
    [
        { value: 'nearest', label: 'Nearest' },
        { value: 'fee_low', label: 'Lowest fee' },
        { value: 'fee_high', label: 'Highest fee' },
        { value: 'newest', label: 'Recently joined' },
        { value: 'verified', label: 'Verified first' },
        { value: 'available', label: 'Next open time' },
    ].filter((item) => item.value !== 'nearest' || props.filters.city),
);
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-8">
        <Crumbs :items="seo.breadcrumbs" />
        <h1 class="display mt-3 text-4xl">
            {{ landing?.heading ?? 'Find a therapist' }}
        </h1>
        <div
            v-if="landing?.intro"
            class="prose mt-3 max-w-3xl text-muted-foreground"
            v-html="landing.intro"
        />
        <img
            v-if="landing?.image"
            :src="landing.image"
            :alt="landing.image_alt"
            class="mt-6 max-h-80 w-full rounded-2xl object-cover"
        />

        <div class="mt-8 grid gap-10 lg:grid-cols-[17.5rem_minmax(0,1fr)]">
            <aside class="hidden lg:block" aria-label="Filters">
                <SearchFilters
                    :filters="filters"
                    :options="options"
                    :location-label="locationLabel"
                    @change="search"
                />
            </aside>

            <div>
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b pb-4"
                >
                    <p class="font-medium" role="status">
                        {{
                            results.total === 1
                                ? '1 therapist'
                                : `${results.total} therapists`
                        }}
                    </p>
                    <div class="flex items-center gap-2">
                        <Button
                            variant="outline"
                            class="lg:hidden"
                            @click="isOpen = true"
                            ><SlidersHorizontal aria-hidden="true" />Filters
                            <template v-if="chips.length"
                                >({{ chips.length }})</template
                            ></Button
                        >
                        <SelectField
                            label="Sort by"
                            hide-label
                            class="w-44"
                            placeholder="Best match"
                            :model-value="filters.sort ?? null"
                            :options="sorts"
                            @update:model-value="
                                search({ ...filters, sort: $event })
                            "
                        />
                    </div>
                </div>

                <ul
                    v-if="chips.length"
                    class="mt-4 flex flex-wrap items-center gap-2"
                    aria-label="Active filters"
                >
                    <li v-for="chip in chips" :key="chip.label">
                        <button
                            type="button"
                            class="flex items-center gap-1.5 rounded-lg bg-secondary px-3 py-1.5 text-sm text-secondary-foreground hover:bg-primary/20"
                            @click="search({ ...filters, ...chip.without })"
                        >
                            {{ chip.label }}<X class="size-3.5" />
                            <span class="sr-only">Remove filter</span>
                        </button>
                    </li>
                    <li>
                        <Link
                            href="/therapists"
                            class="link px-2 py-1.5 text-sm"
                            >Clear all</Link
                        >
                    </li>
                </ul>

                <p
                    v-if="locationIgnored"
                    class="mt-4 rounded-lg bg-mist p-3 text-sm"
                >
                    Online sessions are available countrywide, so these results
                    are not limited to {{ locationLabel }}.
                </p>
                <p
                    v-if="filters.scheme"
                    class="mt-4 rounded-lg bg-mist p-3 text-sm leading-relaxed"
                >
                    <strong>Confirm before you book.</strong> Practitioners
                    supply this information. Benefits and networks depend on
                    your own plan, so please check with your medical aid first.
                </p>

                <div
                    class="mt-6 grid gap-5 transition-opacity"
                    :class="{ 'opacity-50': isLoading }"
                    :aria-busy="isLoading"
                >
                    <section
                        v-if="featured.length"
                        class="grid gap-4 rounded-2xl bg-clay-soft/50 p-4"
                        aria-label="Featured practitioners"
                    >
                        <h2 class="sr-only">Featured practitioners</h2>
                        <p class="text-sm text-muted-foreground">
                            Featured practitioners pay for this position. It
                            does not change the order of the results below.
                        </p>
                        <TherapistCard
                            v-for="item in featured"
                            :key="item.id"
                            :therapist="item"
                            :favourite="favourites.includes(item.id)"
                            featured
                        />
                    </section>
                    <h2 class="sr-only">Results</h2>
                    <TherapistCard
                        v-for="item in results.data"
                        :key="item.id"
                        :therapist="item"
                        :favourite="favourites.includes(item.id)"
                    />
                    <EmptyState
                        v-if="!results.data.length"
                        title="Nobody matches all of these yet"
                        text="Remove a filter, widen the distance or include online sessions. New practitioners join regularly."
                    >
                        <Button variant="outline" as-child
                            ><Link href="/therapists"
                                >Clear all filters</Link
                            ></Button
                        >
                        <Button
                            v-if="filters.mode !== 'online'"
                            @click="search({ ...filters, mode: 'online' })"
                            >Search online therapists</Button
                        >
                    </EmptyState>
                </div>
                <Pager :page="results" class="mt-8" />

                <section v-if="landing?.faqs.length" class="mt-14">
                    <h2 class="display text-2xl">Common questions</h2>
                    <Accordion :items="landing.faqs" class="mt-4" />
                </section>
            </div>
        </div>
    </div>

    <Sheet v-model:open="isOpen">
        <SheetContent side="left" class="w-full overflow-y-auto sm:max-w-sm">
            <SheetHeader>
                <SheetTitle>Filters</SheetTitle>
                <SheetDescription class="sr-only"
                    >Narrow the list of practitioners</SheetDescription
                >
            </SheetHeader>
            <div class="px-4">
                <SearchFilters
                    :filters="filters"
                    :options="options"
                    :location-label="locationLabel"
                    @change="search"
                />
            </div>
            <div class="sticky bottom-0 border-t bg-background p-4">
                <Button class="w-full" @click="isOpen = false"
                    >Show {{ results.total }}
                    {{
                        results.total === 1 ? 'therapist' : 'therapists'
                    }}</Button
                >
            </div>
        </SheetContent>
    </Sheet>
</template>
