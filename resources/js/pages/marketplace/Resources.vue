<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { Link } from '@inertiajs/vue3';
import ArticleTile from '@/components/marketplace/ArticleTile.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { useContent } from '@/composables/useContent';
import type { ArticleCard, Paginated, Seo, SiteContent } from '@/types';

const props = defineProps<{
    content: SiteContent;
    categories: { name: string; slug: string }[];
    category: string | null;
    posts: Paginated<ArticleCard>;
    seo: Seo;
}>();
const { text } = useContent(() => props.content);
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-10">
        <h1 class="display text-4xl">{{ text('intro.heading') }}</h1>
        <RichText
            class="mt-3 max-w-2xl leading-relaxed text-muted-foreground"
            :text="text('intro.text')"
        />
        <nav class="mt-6 flex flex-wrap gap-2" aria-label="Article topics">
            <Link
                v-for="item in [{ name: 'All', slug: null }, ...categories]"
                :key="item.name"
                :href="
                    item.slug
                        ? `/resources?category=${item.slug}`
                        : '/resources'
                "
                class="rounded-lg px-4 py-2 text-sm font-medium"
                :class="
                    category === item.slug
                        ? 'bg-primary text-primary-foreground'
                        : 'bg-secondary text-secondary-foreground hover:bg-primary/20'
                "
                :aria-current="category === item.slug ? 'page' : undefined"
                >{{ item.name }}</Link
            >
        </nav>
        <div
            v-if="posts.data.length"
            class="mt-10 grid gap-x-10 gap-y-12 sm:grid-cols-2 lg:grid-cols-3"
        >
            <h2 class="sr-only">Articles</h2>
            <ArticleTile
                v-for="item in posts.data"
                :key="item.slug"
                :article="item"
            />
        </div>
        <EmptyState v-else class="mt-10" title="No articles here yet" />
        <Pager :page="posts" class="mt-12" />
    </div>
</template>
