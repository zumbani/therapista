<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import KnowledgeTile from '@/components/articles/KnowledgeTile.vue';
import type { KnowledgeCard } from '@/types';

/** A titled row of articles. */
defineProps<{
    title: string;
    articles: KnowledgeCard[];
    more?: { label: string; href: string };
}>();
</script>

<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h2 class="display text-3xl">{{ title }}</h2>
            <Link v-if="more" :href="more.href" class="link">{{
                more.label
            }}</Link>
        </div>
        <div class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <KnowledgeTile
                v-for="item in articles"
                :key="item.id"
                :article="item"
            />
        </div>
    </section>
</template>
