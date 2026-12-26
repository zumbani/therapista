<script setup lang="ts">
import AuthorCard from '@/components/articles/AuthorCard.vue';
import KnowledgeTile from '@/components/articles/KnowledgeTile.vue';
import Crumbs from '@/components/site/Crumbs.vue';
import Pager from '@/components/site/Pager.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import type { ArticleAuthor, KnowledgeCard, Paginated, Seo } from '@/types';

defineProps<{
    author: ArticleAuthor;
    articles: Paginated<KnowledgeCard>;
    seo: Seo;
}>();
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-8">
        <Crumbs :items="seo.breadcrumbs" />
        <h1 class="display mt-4 text-4xl">Articles by {{ author.name }}</h1>
        <AuthorCard class="mt-6" :author="author" hide-archive />
        <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <KnowledgeTile
                v-for="item in articles.data"
                :key="item.id"
                :article="item"
                heading="h2"
            />
        </div>
        <Pager :page="articles" class="mt-12" />
    </div>
</template>
