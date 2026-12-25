<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import Accordion from '@/components/marketplace/Accordion.vue';
import ArticleTile from '@/components/marketplace/ArticleTile.vue';
import CategoryIcon from '@/components/marketplace/CategoryIcon.vue';
import Newsletter from '@/components/marketplace/Newsletter.vue';
import SearchPanel from '@/components/marketplace/SearchPanel.vue';
import TherapistCard from '@/components/marketplace/TherapistCard.vue';
import WindingPath from '@/components/marketplace/WindingPath.vue';
import EmergencyNotice from '@/components/site/EmergencyNotice.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import type {
    ArticleCard,
    Challenge,
    Option,
    Seo,
    TherapistCard as Card,
} from '@/types';

const props = defineProps<{
    headline: string;
    subheading: string;
    categories: Option[];
    popularCategories: {
        name: string;
        slug: string;
        icon: string | null;
        description: string | null;
    }[];
    specialisations: {
        name: string;
        slug: string;
        therapists_count: number;
    }[];
    disciplines: {
        plural_name: string;
        slug: string;
        group: string;
        description: string | null;
    }[];
    provinces: { name: string; slug: string; count: number }[];
    schemes: { short_name: string; slug: string }[];
    featured: Card[];
    online: Card[];
    inPerson: Card[];
    medicalAid: Card[];
    faqs: { question: string; answer: string }[];
    articles: ArticleCard[];
    challenge: Challenge;
    seo: Seo;
}>();

const rows = [
    {
        title: 'Featured therapists',
        note: 'These practitioners pay for this position. Every one is listed in the ordinary results too.',
        items: props.featured,
        featured: true,
        link: { label: 'See all therapists', href: '/therapists' },
    },
    {
        title: 'Online therapists',
        note: 'Video or telephone sessions, wherever you are in the country.',
        items: props.online,
        link: { label: 'See online therapists', href: '/online-therapy' },
    },
    {
        title: 'Face-to-face therapists',
        note: 'Rooms, clinics and hospitals, with parking and access details.',
        items: props.inPerson,
        link: {
            label: 'See face-to-face therapists',
            href: '/face-to-face-therapy',
        },
    },
];
</script>

<template>
    <SeoHead :seo="seo" />

    <section class="relative">
        <div
            class="pointer-events-none absolute inset-0 overflow-hidden"
            aria-hidden="true"
        >
            <WindingPath
                class="absolute -top-10 right-0 h-[34rem] translate-x-1/3 opacity-60 sm:translate-x-16 sm:opacity-100 xl:right-[calc(50%-40rem)] xl:translate-x-0"
            />
        </div>
        <div class="shell relative pt-14 pb-10 sm:pt-24">
            <h1 class="display max-w-2xl text-4xl leading-[1.08] sm:text-6xl">
                {{ headline }}
            </h1>
            <p
                class="mt-5 max-w-xl text-lg leading-relaxed text-muted-foreground"
            >
                {{ subheading }}
            </p>
            <SearchPanel :categories="categories" class="mt-10" />
            <div
                class="mt-5 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 text-sm"
            >
                <p>
                    Not sure where to start?
                    <Link href="/find-your-match" class="link"
                        >Answer a few questions</Link
                    >
                </p>
                <p>
                    Are you a practitioner?
                    <Link href="/join" class="link">Join as a therapist</Link>
                </p>
            </div>
        </div>
    </section>

    <section class="shell pt-10">
        <h2 class="display text-3xl">What brings you here?</h2>
        <ul class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <li v-for="item in popularCategories" :key="item.slug">
                <Link
                    :href="`/specialisations/${item.slug}`"
                    class="flex h-full items-center gap-3 rounded-xl bg-mist px-4 py-3.5 font-medium transition-colors hover:bg-secondary"
                >
                    <CategoryIcon
                        :name="item.icon"
                        class="size-5 shrink-0 text-primary"
                    />
                    {{ item.name }}
                </Link>
            </li>
        </ul>
        <Link href="/specialisations" class="link mt-5 inline-block"
            >All specialisations</Link
        >
    </section>

    <section class="shell pt-20">
        <h2 class="display text-3xl">Browse by profession</h2>
        <p class="mt-2 max-w-2xl text-muted-foreground">
            Several professions can help with the same concern. What differs is
            their training, what they may do and where they are registered.
        </p>
        <ul class="mt-6 grid gap-x-10 sm:grid-cols-2 lg:grid-cols-3">
            <li
                v-for="item in disciplines"
                :key="item.slug"
                class="border-t py-4"
            >
                <Link
                    :href="`/professionals/${item.slug}`"
                    class="font-medium hover:text-primary hover:underline"
                    >{{ item.plural_name }}</Link
                >
                <p
                    class="mt-1 line-clamp-2 text-sm leading-relaxed text-muted-foreground"
                >
                    {{ item.description }}
                </p>
            </li>
        </ul>
    </section>

    <section class="mt-20 bg-mist py-16">
        <div class="shell grid gap-10 lg:grid-cols-[1fr_1.1fr]">
            <div>
                <h2 class="display text-3xl">
                    Search by medical aid, down to your plan
                </h2>
                <p class="mt-3 max-w-xl leading-relaxed text-muted-foreground">
                    A therapist who accepts a scheme may not accept every plan
                    or network on it. Choose your scheme and plan, and see who
                    has confirmed they accept it.
                </p>
                <Button class="mt-6" as-child
                    ><Link href="/medical-aid"
                        >Search by medical aid</Link
                    ></Button
                >
            </div>
            <ul class="flex flex-wrap content-start gap-2.5">
                <li v-for="scheme in schemes" :key="scheme.slug">
                    <Link
                        :href="`/medical-aid/${scheme.slug}`"
                        class="inline-block rounded-lg border bg-card px-4 py-2.5 text-sm font-medium hover:border-primary"
                        >{{ scheme.short_name }}</Link
                    >
                </li>
            </ul>
        </div>
        <div
            v-if="medicalAid.length"
            class="shell mt-10 grid gap-5 sm:grid-cols-2 xl:grid-cols-4"
        >
            <TherapistCard
                v-for="item in medicalAid"
                :key="item.id"
                :therapist="item"
                compact
            />
        </div>
    </section>

    <template v-for="row in rows" :key="row.title">
        <section v-if="row.items.length" class="shell pt-20">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 class="display text-3xl">{{ row.title }}</h2>
                    <p class="mt-2 text-muted-foreground">{{ row.note }}</p>
                </div>
                <Link :href="row.link.href" class="link">{{
                    row.link.label
                }}</Link>
            </div>
            <div class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                <TherapistCard
                    v-for="item in row.items"
                    :key="item.id"
                    :therapist="item"
                    :featured="row.featured"
                    compact
                />
            </div>
        </section>
    </template>

    <section class="shell grid gap-12 pt-20 lg:grid-cols-2">
        <div>
            <h2 class="display text-3xl">Find someone near you</h2>
            <ul class="mt-6 divide-y border-y">
                <li v-for="province in provinces" :key="province.slug">
                    <Link
                        :href="`/locations/${province.slug}`"
                        class="flex items-center justify-between py-3 hover:text-primary"
                    >
                        <span class="font-medium">{{ province.name }}</span>
                        <span class="text-sm text-muted-foreground">{{
                            province.count === 0
                                ? 'Online only for now'
                                : province.count === 1
                                  ? '1 therapist'
                                  : `${province.count} therapists`
                        }}</span>
                    </Link>
                </li>
            </ul>
        </div>
        <div>
            <h2 class="display text-3xl">Popular specialisations</h2>
            <ul class="mt-6 flex flex-wrap gap-2.5">
                <li v-for="item in specialisations" :key="item.slug">
                    <Link
                        :href="`/specialisations/${item.slug}`"
                        class="inline-block rounded-lg bg-secondary px-3.5 py-2 text-sm text-secondary-foreground hover:bg-primary/20"
                        >{{ item.name }}</Link
                    >
                </li>
            </ul>
        </div>
    </section>

    <section class="shell pt-20">
        <h2 class="display text-3xl">How Therapista works</h2>
        <ol class="mt-8 grid gap-8 md:grid-cols-3">
            <li
                v-for="(step, index) in [
                    [
                        'Search for what matters to you',
                        'Filter by concern, place, fee, language, and your medical aid plan.',
                    ],
                    [
                        'Compare real profiles',
                        'See registrations, services, fees and how each one is offered before you decide.',
                    ],
                    [
                        'Get in touch directly',
                        'Send an enquiry, or book an open time with practitioners who offer online booking.',
                    ],
                ]"
                :key="step[0]"
                class="border-t-2 border-primary pt-5"
            >
                <p class="font-display text-2xl text-primary">
                    {{ index + 1 }}
                </p>
                <h3 class="mt-2 text-lg font-semibold">{{ step[0] }}</h3>
                <p class="mt-1 leading-relaxed text-muted-foreground">
                    {{ step[1] }}
                </p>
            </li>
        </ol>
        <Link href="/how-it-works" class="link mt-6 inline-block"
            >More about how it works</Link
        >
    </section>

    <section class="shell pt-20">
        <h2 class="display text-3xl">Why use Therapista?</h2>
        <dl class="mt-6 grid gap-x-12 gap-y-6 md:grid-cols-2">
            <div
                v-for="reason in [
                    [
                        'Credentials you can check',
                        'We check registrations before we show a verified badge, and we show the council number so you can look it up yourself.',
                    ],
                    [
                        'Fees before you call',
                        'Practitioners list what each service costs, online and face-to-face.',
                    ],
                    [
                        'Payment never decides the order',
                        'Results are ranked by how well they fit your search. Paid positions are always labelled.',
                    ],
                    [
                        'Private by design',
                        'You do not need an account to search or enquire, and your message goes only to the practitioner you choose.',
                    ],
                ]"
                :key="reason[0]"
            >
                <dt class="text-lg font-semibold">{{ reason[0] }}</dt>
                <dd class="mt-1 leading-relaxed text-muted-foreground">
                    {{ reason[1] }}
                </dd>
            </div>
        </dl>
        <EmergencyNotice class="mt-10 max-w-3xl" />
    </section>

    <section class="shell pt-20">
        <div
            class="grid items-center gap-8 rounded-2xl bg-deep px-6 py-12 text-deep-foreground sm:px-12 lg:grid-cols-[1.4fr_1fr]"
        >
            <div>
                <h2 class="display text-3xl sm:text-4xl">
                    Let the right clients find your practice
                </h2>
                <p
                    class="mt-3 max-w-xl leading-relaxed text-deep-foreground/85"
                >
                    Show your registration, services, fees and the exact medical
                    aid plans you accept. Receive enquiries, or let clients book
                    open times. We take no commission on your sessions.
                </p>
            </div>
            <Button
                size="lg"
                variant="secondary"
                class="justify-self-start lg:justify-self-end"
                as-child
                ><Link href="/join"
                    >List your practice<ArrowRight aria-hidden="true" /></Link
            ></Button>
        </div>
    </section>

    <section
        v-if="faqs.length"
        class="shell grid gap-8 pt-20 lg:grid-cols-[1fr_2fr]"
    >
        <div>
            <h2 class="display text-3xl">Common questions</h2>
            <Link href="/faq" class="link mt-3 inline-block"
                >All questions</Link
            >
        </div>
        <Accordion :items="faqs" />
    </section>

    <section v-if="articles.length" class="shell pt-20">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h2 class="display text-3xl">Guides for getting started</h2>
            <Link href="/resources" class="link">All resources</Link>
        </div>
        <div class="mt-6 grid gap-10 md:grid-cols-3">
            <ArticleTile
                v-for="item in articles"
                :key="item.slug"
                :article="item"
            />
        </div>
    </section>

    <section class="shell pt-20">
        <div class="grid gap-8 rounded-2xl bg-mist p-6 sm:p-10 lg:grid-cols-2">
            <div>
                <h2 class="display text-3xl">New guides by email</h2>
                <p class="mt-2 max-w-md leading-relaxed text-muted-foreground">
                    Practical articles about therapy and medical aid, about once
                    a month.
                </p>
            </div>
            <Newsletter :challenge="challenge" />
        </div>
    </section>
</template>
