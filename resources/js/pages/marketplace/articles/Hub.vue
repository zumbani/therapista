<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ContributorTile from '@/components/articles/ContributorTile.vue';
import KnowledgeGrid from '@/components/articles/KnowledgeGrid.vue';
import KnowledgeSearch from '@/components/articles/KnowledgeSearch.vue';
import KnowledgeTile from '@/components/articles/KnowledgeTile.vue';
import CategoryIcon from '@/components/marketplace/CategoryIcon.vue';
import RichText from '@/components/site/RichText.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import { useContent } from '@/composables/useContent';
import type {
    Contributor,
    HubCategory,
    KnowledgeCard,
    Seo,
    SiteContent,
} from '@/types';

const props = defineProps<{
    content: SiteContent;
    hero: KnowledgeCard | null;
    featured: KnowledgeCard[];
    latest: KnowledgeCard[];
    popular: KnowledgeCard[];
    trending: KnowledgeCard[];
    editorsPicks: KnowledgeCard[];
    seasonal: KnowledgeCard[];
    categories: HubCategory[];
    professions: { name: string; slug: string }[];
    contributors: Contributor[];
    seo: Seo;
}>();
const { text } = useContent(() => props.content);
const rows: Record<string, KnowledgeCard[]> = {
    featured: props.featured,
    latest: props.latest,
    editors: props.editorsPicks,
    trending: props.trending,
    seasonal: props.seasonal,
};
const all = { label: 'All articles', href: '/articles/search' };
</script>

<template>
    <SeoHead :seo="seo" />
    <section class="bg-mist pb-24 sm:pb-32">
        <div class="shell pt-12 sm:pt-16">
            <p v-if="text('intro.eyebrow')" class="font-medium text-clay">
                {{ text('intro.eyebrow') }}
            </p>
            <h1
                class="display mt-2 max-w-4xl text-4xl leading-tight sm:text-5xl"
            >
                {{ text('intro.heading') }}
            </h1>
            <RichText
                class="mt-4 max-w-2xl text-lg leading-relaxed text-muted-foreground"
                :text="text('intro.text')"
            />
            <KnowledgeSearch
                class="mt-8 max-w-3xl"
                :categories="
                    categories.map((item) => ({
                        value: item.slug,
                        label: item.name,
                    }))
                "
            />
        </div>
    </section>
    <div v-if="hero" class="shell -mt-14 sm:-mt-20">
        <KnowledgeTile :article="hero" heading="h2" wide eager />
    </div>
    <div v-else class="shell -mt-12">
        <div class="rounded-2xl border bg-card p-8">
            <h2 class="display text-2xl">
                The first articles are on their way
            </h2>
            <p class="mt-2 text-muted-foreground">
                Meanwhile, read our own
                <Link href="/resources" class="link"
                    >guides to finding and starting therapy</Link
                >.
            </p>
        </div>
    </div>

    <template v-for="section in content.order" :key="section">
        <section v-if="section === 'categories'" class="shell pt-20">
            <h2 class="display text-3xl">{{ text('categories.heading') }}</h2>
            <ul class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="item in categories"
                    :key="item.slug"
                    class="relative flex gap-4 rounded-2xl border bg-card p-5 hover:border-primary/50 hover:shadow-sm"
                >
                    <img
                        v-if="item.image"
                        :src="item.image"
                        alt=""
                        loading="lazy"
                        class="size-14 shrink-0 rounded-xl object-cover"
                    />
                    <span
                        v-else
                        class="flex size-14 shrink-0 items-center justify-center rounded-xl bg-secondary text-secondary-foreground"
                        ><CategoryIcon :name="item.icon" class="size-6"
                    /></span>
                    <span class="min-w-0">
                        <Link
                            :href="`/articles/${item.slug}`"
                            class="font-medium after:absolute after:inset-0"
                            >{{ item.name }}</Link
                        >
                        <span
                            class="mt-1 block text-sm leading-relaxed text-muted-foreground"
                            >{{ item.description }}</span
                        >
                        <span v-if="item.count" class="mt-1.5 block text-sm"
                            >{{ item.count }}
                            {{
                                item.count === 1 ? 'article' : 'articles'
                            }}</span
                        >
                    </span>
                </li>
            </ul>
        </section>
        <KnowledgeGrid
            v-else-if="rows[section]?.length"
            class="shell pt-20"
            :title="text(`${section}.heading`)"
            :articles="rows[section]"
            :more="section === 'latest' ? all : undefined"
        />
        <section
            v-else-if="section === 'popular' && popular.length"
            class="shell pt-20"
        >
            <h2 class="display text-3xl">{{ text('popular.heading') }}</h2>
            <ol class="mt-4 divide-y border-y">
                <li
                    v-for="(item, index) in popular"
                    :key="item.id"
                    class="relative flex items-baseline gap-5 py-5 hover:text-primary"
                >
                    <span
                        class="font-display text-3xl text-primary tabular-nums"
                        aria-hidden="true"
                        >{{ index + 1 }}</span
                    >
                    <span class="min-w-0">
                        <Link
                            :href="`/articles/${item.slug}`"
                            class="font-display text-xl font-medium after:absolute after:inset-0"
                            >{{ item.title }}</Link
                        >
                        <span class="mt-1 block text-sm text-muted-foreground"
                            >{{ item.author.name }}, {{ item.minutes }} min
                            read</span
                        >
                    </span>
                </li>
            </ol>
        </section>
        <section
            v-else-if="section === 'professions' && professions.length"
            class="shell pt-20"
        >
            <h2 class="display text-3xl">{{ text('professions.heading') }}</h2>
            <ul class="mt-6 flex flex-wrap gap-2.5">
                <li v-for="item in professions" :key="item.slug">
                    <Link
                        :href="`/articles/search?profession=${item.slug}`"
                        class="block rounded-lg bg-secondary px-4 py-2.5 text-sm font-medium text-secondary-foreground hover:bg-primary/20"
                        >{{ item.name }}</Link
                    >
                </li>
            </ul>
        </section>
        <section
            v-else-if="section === 'contributors' && contributors.length"
            class="shell pt-20"
        >
            <h2 class="display text-3xl">{{ text('contributors.heading') }}</h2>
            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <ContributorTile
                    v-for="person in contributors"
                    :key="person.slug"
                    :person="person"
                />
            </div>
        </section>
        <section v-else-if="section === 'contribute'" class="shell pt-20">
            <div
                class="flex flex-col items-start justify-between gap-6 rounded-2xl bg-deep p-8 text-deep-foreground sm:p-12 lg:flex-row lg:items-center"
            >
                <div>
                    <h2 class="display max-w-xl text-3xl">
                        {{ text('contribute.heading') }}
                    </h2>
                    <RichText
                        class="mt-3 max-w-xl text-lg opacity-85"
                        :text="text('contribute.text')"
                    />
                </div>
                <Button size="lg" as-child
                    ><Link href="/contribute">{{
                        text('contribute.button')
                    }}</Link></Button
                >
            </div>
        </section>
    </template>
</template>
