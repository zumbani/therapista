<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { ArticleCard } from '@/types';

defineProps<{ article: ArticleCard }>();
</script>

<template>
    <article class="relative flex h-full flex-col">
        <img
            v-if="article.image"
            :src="article.image"
            alt=""
            loading="lazy"
            class="mb-4 aspect-video rounded-xl object-cover"
        />
        <p v-if="article.category" class="text-sm font-medium text-clay">
            {{ article.category }}
        </p>
        <h3 class="mt-1 font-display text-xl leading-snug font-medium">
            <Link
                :href="`/resources/${article.slug}`"
                class="after:absolute after:inset-0 hover:text-primary"
                >{{ article.title }}</Link
            >
        </h3>
        <p
            class="mt-2 line-clamp-3 text-sm leading-relaxed text-muted-foreground"
        >
            {{ article.excerpt }}
        </p>
        <p class="mt-3 text-xs text-muted-foreground">
            {{ article.date }}, {{ article.minutes }} min read
        </p>
    </article>
</template>
