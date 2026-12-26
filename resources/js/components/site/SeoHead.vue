<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import type { Seo } from '@/types';

defineProps<{ seo: Seo }>();
</script>

<template>
    <Head>
        <title>{{ seo.title }}</title>
        <meta
            head-key="description"
            name="description"
            :content="seo.description"
        />
        <meta
            v-if="!seo.index"
            head-key="robots"
            name="robots"
            content="noindex,follow"
        />
        <link head-key="canonical" rel="canonical" :href="seo.canonical" />
        <meta
            head-key="og:type"
            property="og:type"
            :content="seo.article ? 'article' : 'website'"
        />
        <meta
            v-if="seo.article?.published"
            head-key="article:published_time"
            property="article:published_time"
            :content="seo.article.published"
        />
        <meta
            v-if="seo.article?.modified"
            head-key="article:modified_time"
            property="article:modified_time"
            :content="seo.article.modified"
        />
        <meta
            v-if="seo.article?.section"
            head-key="article:section"
            property="article:section"
            :content="seo.article.section"
        />
        <meta
            v-if="seo.article"
            head-key="author"
            name="author"
            :content="seo.article.author"
        />
        <meta
            head-key="og:site_name"
            property="og:site_name"
            content="Therapista"
        />
        <meta head-key="og:locale" property="og:locale" content="en_ZA" />
        <meta head-key="og:title" property="og:title" :content="seo.title" />
        <meta
            head-key="og:description"
            property="og:description"
            :content="seo.description"
        />
        <meta head-key="og:url" property="og:url" :content="seo.canonical" />
        <meta head-key="og:image" property="og:image" :content="seo.image" />
        <meta
            v-if="seo.image_alt"
            head-key="og:image:alt"
            property="og:image:alt"
            :content="seo.image_alt"
        />
        <meta
            head-key="twitter:card"
            name="twitter:card"
            content="summary_large_image"
        />
        <component
            :is="'script'"
            v-for="(item, index) in seo.schema"
            :key="index"
            :head-key="`schema-${index}`"
            type="application/ld+json"
            v-html="item"
        />
    </Head>
</template>
