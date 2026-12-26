<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import type { KnowledgeCard } from '@/types';

/** An article in a list. "wide" is the large one at the top of the Knowledge Hub. */
withDefaults(
    defineProps<{
        article: KnowledgeCard;
        wide?: boolean;
        heading?: 'h2' | 'h3';
        eager?: boolean;
    }>(),
    { heading: 'h3' },
);
</script>

<template>
    <article
        class="group relative flex h-full flex-col overflow-hidden rounded-2xl border bg-card transition-shadow hover:shadow-md"
        :class="{ 'lg:grid lg:grid-cols-[1.15fr_1fr]': wide }"
    >
        <img
            v-if="article.image"
            :src="article.image.src"
            :srcset="article.image.srcset ?? undefined"
            :sizes="
                wide
                    ? '(min-width: 1024px) 660px, 100vw'
                    : '(min-width: 1024px) 400px, (min-width: 640px) 50vw, 100vw'
            "
            :alt="article.image.alt"
            :width="article.image.width ?? undefined"
            :height="article.image.height ?? undefined"
            :loading="eager ? 'eager' : 'lazy'"
            :fetchpriority="eager ? 'high' : undefined"
            class="aspect-[16/10] w-full bg-mist object-cover"
            :class="{ 'lg:aspect-auto lg:h-full lg:min-h-80': wide }"
        />
        <div
            v-else
            class="aspect-[16/10] w-full bg-mist"
            :class="{ 'lg:aspect-auto lg:h-full': wide }"
            aria-hidden="true"
        />
        <div
            class="flex flex-1 flex-col p-5"
            :class="{ 'sm:p-8 lg:justify-center lg:p-10': wide }"
        >
            <p v-if="article.category" class="text-sm font-medium text-clay">
                {{ article.category.name }}
            </p>
            <component
                :is="heading"
                class="mt-1.5 font-display leading-snug font-medium text-balance"
                :class="wide ? 'text-2xl sm:text-3xl' : 'text-xl'"
            >
                <Link
                    :href="`/articles/${article.slug}`"
                    class="group-hover:text-primary after:absolute after:inset-0"
                    >{{ article.title }}</Link
                >
            </component>
            <p
                class="mt-2.5 line-clamp-3 leading-relaxed text-muted-foreground"
                :class="{ 'text-sm': !wide }"
            >
                {{ article.excerpt }}
            </p>
            <div
                class="mt-auto flex items-center gap-3 pt-5"
                :class="{ 'lg:mt-4': wide }"
            >
                <PersonAvatar
                    :name="article.author.name"
                    :photo="article.author.photo"
                    class="size-10 shrink-0 rounded-full! text-sm!"
                />
                <p class="min-w-0 text-sm leading-snug">
                    <span class="block truncate font-medium">{{
                        article.author.name
                    }}</span>
                    <span class="block truncate text-muted-foreground">{{
                        article.author.title
                    }}</span>
                </p>
            </div>
            <p
                class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t pt-3.5 text-xs text-muted-foreground"
            >
                <span>{{ article.date }}, {{ article.minutes }} min read</span>
                <span
                    class="flex items-center gap-1 text-sm font-medium text-primary"
                    aria-hidden="true"
                    >Read article <ArrowRight class="size-4"
                /></span>
            </p>
        </div>
    </article>
</template>
