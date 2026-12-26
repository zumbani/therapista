<script setup lang="ts">
import { plainText } from '@/lib/richText';
import RichText from '@/components/site/RichText.vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import KnowledgeGrid from '@/components/articles/KnowledgeGrid.vue';
import SmartLink from '@/components/content/SmartLink.vue';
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
import { useContent } from '@/composables/useContent';
import type {
    ArticleCard,
    Challenge,
    KnowledgeCard,
    Option,
    Seo,
    SiteContent,
    TherapistCard as Card,
} from '@/types';

const props = defineProps<{
    content: SiteContent;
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
    knowledge: KnowledgeCard[];
    challenge: Challenge;
    seo: Seo;
}>();
const { text, rows: list } = useContent(() => props.content);

const rows: Record<
    string,
    { items: Card[]; label: string; href: string; featured?: boolean }
> = {
    featured: {
        items: props.featured,
        label: 'See all therapists',
        href: '/therapists',
        featured: true,
    },
    online: {
        items: props.online,
        label: 'See online therapists',
        href: '/online-therapy',
    },
    in_person: {
        items: props.inPerson,
        label: 'See face-to-face therapists',
        href: '/face-to-face-therapy',
    },
};
</script>

<template>
    <SeoHead :seo="seo" />

    <section class="relative">
        <div
            class="pointer-events-none absolute inset-0 overflow-hidden"
            aria-hidden="true"
        >
            <WindingPath
                v-if="!text('hero.image')"
                class="absolute -top-10 right-0 hidden h-[34rem] sm:block sm:translate-x-16 xl:right-[calc(50%-40rem)] xl:translate-x-0"
            />
        </div>
        <div class="shell relative pt-14 sm:pt-24">
            <div
                :class="{
                    'items-center gap-12 lg:grid lg:grid-cols-[1.5fr_1fr]':
                        text('hero.image'),
                }"
            >
                <div>
                    <h1
                        class="display max-w-2xl text-4xl leading-[1.08] sm:text-6xl"
                    >
                        {{ text('hero.headline') }}
                    </h1>
                    <RichText
                        class="mt-5 max-w-xl text-lg leading-relaxed text-muted-foreground"
                        :text="text('hero.text')"
                    />
                </div>
                <img
                    v-if="text('hero.image')"
                    :src="text('hero.image')"
                    :alt="text('hero.image_alt')"
                    class="hidden aspect-[4/3] w-full rounded-2xl object-cover lg:block"
                />
            </div>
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

    <template v-for="section in content.order" :key="section">
        <section v-if="section === 'concerns'" class="shell pt-20">
            <h2 class="display text-3xl">{{ text('concerns.heading') }}</h2>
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
        <section v-else-if="section === 'professions'" class="shell pt-20">
            <h2 class="display text-3xl">{{ text('professions.heading') }}</h2>
            <RichText
                class="mt-2 max-w-2xl text-muted-foreground"
                :text="text('professions.text')"
            />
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
                        {{ plainText(item.description) }}
                    </p>
                </li>
            </ul>
        </section>
        <section
            v-else-if="section === 'medical_aid'"
            class="mt-20 bg-mist py-16"
        >
            <div class="shell grid gap-10 lg:grid-cols-[1fr_1.1fr]">
                <div>
                    <h2 class="display text-3xl">
                        {{ text('medical_aid.heading') }}
                    </h2>
                    <RichText
                        class="mt-3 max-w-xl leading-relaxed text-muted-foreground"
                        :text="text('medical_aid.text')"
                    />
                    <Button class="mt-6" as-child
                        ><Link href="/medical-aid">{{
                            text('medical_aid.button')
                        }}</Link></Button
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
        <template v-else-if="rows[section]">
            <section
                v-if="rows[section].items.length"
                :class="{
                    'mt-20 -mb-4 bg-mist pb-16': rows[section].featured,
                }"
            >
                <div
                    class="shell"
                    :class="rows[section].featured ? 'pt-14' : 'pt-20'"
                >
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <h2 class="display text-3xl">
                                {{ text(`${section}.heading`) }}
                            </h2>
                            <RichText
                                class="mt-2 text-muted-foreground"
                                :text="text(`${section}.text`)"
                            />
                        </div>
                        <Link :href="rows[section].href" class="link">{{
                            rows[section].label
                        }}</Link>
                    </div>
                    <div class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                        <TherapistCard
                            v-for="item in rows[section].items"
                            :key="item.id"
                            :therapist="item"
                            :featured="rows[section].featured"
                            compact
                        />
                    </div>
                </div>
            </section>
        </template>
        <section
            v-else-if="section === 'places'"
            class="shell grid gap-12 pt-20 lg:grid-cols-2"
        >
            <div>
                <h2 class="display text-3xl">{{ text('places.heading') }}</h2>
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
                <h2 class="display text-3xl">
                    {{ text('places.specialisations') }}
                </h2>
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
        <section v-else-if="section === 'steps'" class="shell pt-20">
            <h2 class="display text-3xl">{{ text('steps.heading') }}</h2>
            <ol class="mt-8 grid gap-8 md:grid-cols-3">
                <li
                    v-for="(step, index) in list('steps.items')"
                    :key="index"
                    class="border-t-2 border-primary pt-5"
                >
                    <p class="font-display text-2xl text-primary">
                        {{ index + 1 }}
                    </p>
                    <h3 class="mt-2 text-lg font-semibold">{{ step.title }}</h3>
                    <RichText
                        class="mt-1 leading-relaxed text-muted-foreground"
                        :text="step.text"
                    />
                </li>
            </ol>
            <Link href="/how-it-works" class="link mt-6 inline-block"
                >More about how it works</Link
            >
        </section>
        <section v-else-if="section === 'reasons'" class="shell pt-20">
            <h2 class="display text-3xl">{{ text('reasons.heading') }}</h2>
            <dl class="mt-6 grid gap-x-12 gap-y-6 md:grid-cols-2">
                <div
                    v-for="(reason, index) in list('reasons.items')"
                    :key="index"
                >
                    <dt class="text-lg font-semibold">{{ reason.title }}</dt>
                    <dd class="mt-1 leading-relaxed text-muted-foreground">
                        <RichText :text="reason.text" />
                    </dd>
                </div>
            </dl>
            <EmergencyNotice class="mt-10 max-w-3xl" />
        </section>
        <section v-else-if="section === 'custom'" class="shell pt-20">
            <div
                :class="{
                    'items-center gap-12 lg:grid lg:grid-cols-2':
                        text('custom.image'),
                }"
            >
                <div>
                    <h2 v-if="text('custom.heading')" class="display text-3xl">
                        {{ text('custom.heading') }}
                    </h2>
                    <div
                        class="prose mt-3 max-w-2xl"
                        v-html="text('custom.body')"
                    />
                    <Button
                        v-if="text('custom.button') && text('custom.url')"
                        class="mt-6"
                        as-child
                        ><SmartLink :href="text('custom.url')">{{
                            text('custom.button')
                        }}</SmartLink></Button
                    >
                </div>
                <img
                    v-if="text('custom.image')"
                    :src="text('custom.image')"
                    :alt="text('custom.image_alt')"
                    class="mt-8 w-full rounded-2xl lg:mt-0"
                    loading="lazy"
                />
            </div>
        </section>
        <section v-else-if="section === 'practitioners'" class="shell pt-20">
            <div
                class="grid items-center gap-8 rounded-2xl bg-deep px-6 py-12 text-deep-foreground sm:px-12 lg:grid-cols-[1.4fr_1fr]"
            >
                <div>
                    <h2 class="display text-3xl sm:text-4xl">
                        {{ text('practitioners.heading') }}
                    </h2>
                    <RichText
                        class="mt-3 max-w-xl leading-relaxed text-deep-foreground/85"
                        :text="text('practitioners.text')"
                    />
                </div>
                <Button
                    size="lg"
                    class="justify-self-start lg:justify-self-end"
                    as-child
                    ><Link href="/join"
                        >{{ text('practitioners.button')
                        }}<ArrowRight aria-hidden="true" /></Link
                ></Button>
            </div>
        </section>
        <section
            v-else-if="section === 'faqs' && faqs.length"
            class="shell grid gap-8 pt-20 lg:grid-cols-[1fr_2fr]"
        >
            <div>
                <h2 class="display text-3xl">{{ text('faqs.heading') }}</h2>
                <Link href="/faq" class="link mt-3 inline-block"
                    >All questions</Link
                >
            </div>
            <Accordion :items="faqs" />
        </section>
        <section
            v-else-if="section === 'articles' && articles.length"
            class="shell pt-20"
        >
            <div class="flex flex-wrap items-end justify-between gap-4">
                <h2 class="display text-3xl">{{ text('articles.heading') }}</h2>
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
        <KnowledgeGrid
            v-else-if="section === 'knowledge' && knowledge.length"
            class="shell pt-20"
            :title="text('knowledge.heading')"
            :articles="knowledge"
            :more="{ label: 'All articles', href: '/articles' }"
        />
        <section v-else-if="section === 'newsletter'" class="shell pt-20">
            <div
                class="grid gap-8 rounded-2xl bg-mist p-6 sm:p-10 lg:grid-cols-2"
            >
                <div>
                    <h2 class="display text-3xl">
                        {{ text('newsletter.heading') }}
                    </h2>
                    <RichText
                        class="mt-2 max-w-md leading-relaxed text-muted-foreground"
                        :text="text('newsletter.text')"
                    />
                </div>
                <Newsletter :challenge="challenge" />
            </div>
        </section>
    </template>
</template>
