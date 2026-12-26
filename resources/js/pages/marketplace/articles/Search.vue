<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import KnowledgeSearch from '@/components/articles/KnowledgeSearch.vue';
import KnowledgeTile from '@/components/articles/KnowledgeTile.vue';
import SelectField from '@/components/form/SelectField.vue';
import Crumbs from '@/components/site/Crumbs.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import type { KnowledgeCard, Option, Paginated, Seo } from '@/types';

const props = defineProps<{
    articles: Paginated<KnowledgeCard>;
    filters: Partial<
        Record<
            'q' | 'category' | 'profession' | 'specialisation' | 'tag' | 'sort',
            string | null
        >
    >;
    /** The tag or specialisation someone followed to get here. */
    about: string | null;
    categories: Option[];
    professions: Option[];
    seo: Seo;
}>();
const heading = computed(() =>
    props.filters.q
        ? `Articles about “${props.filters.q}”`
        : props.about
          ? `Articles about ${props.about}`
          : 'All articles',
);
const isFiltered = computed(() => Object.values(props.filters).some(Boolean));
const change = (name: string, value: string | number | null | undefined) =>
    router.get(
        '/articles/search',
        Object.fromEntries(
            Object.entries({ ...props.filters, [name]: value }).filter(
                ([, item]) => item,
            ),
        ) as Record<string, string>,
        { preserveScroll: true },
    );
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-8">
        <Crumbs :items="seo.breadcrumbs" />
        <h1 class="display mt-4 text-4xl">{{ heading }}</h1>
        <KnowledgeSearch
            class="mt-6 max-w-3xl"
            :categories="categories"
            :term="filters.q ?? ''"
            :category="filters.category ?? ''"
        />
        <div class="mt-6 flex flex-wrap items-end justify-between gap-4">
            <p role="status">
                {{ articles.total }}
                {{ articles.total === 1 ? 'article' : 'articles' }}
                <Link
                    v-if="isFiltered"
                    href="/articles/search"
                    class="link ml-2"
                    >Clear filters</Link
                >
            </p>
            <div class="flex flex-wrap gap-3">
                <SelectField
                    :model-value="filters.profession"
                    label="Written by"
                    placeholder="Every profession"
                    class="w-56"
                    :options="professions"
                    @update:model-value="change('profession', $event)"
                />
                <SelectField
                    :model-value="filters.sort"
                    label="Order"
                    placeholder="Newest first"
                    class="w-44"
                    :options="[{ value: 'read', label: 'Most read first' }]"
                    @update:model-value="change('sort', $event)"
                />
            </div>
        </div>
        <div
            v-if="articles.data.length"
            class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3"
        >
            <KnowledgeTile
                v-for="item in articles.data"
                :key="item.id"
                :article="item"
                heading="h2"
            />
        </div>
        <EmptyState
            v-else
            class="mt-6"
            title="No articles found"
            text="Try another word, or look through a category."
        >
            <Link href="/articles" class="link">To the Knowledge Hub</Link>
        </EmptyState>
        <Pager :page="articles" class="mt-12" />
    </div>
</template>
