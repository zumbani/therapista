<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import KnowledgeTile from '@/components/articles/KnowledgeTile.vue';
import CategoryIcon from '@/components/marketplace/CategoryIcon.vue';
import Crumbs from '@/components/site/Crumbs.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import type { KnowledgeCard, Paginated, Seo } from '@/types';

type Topic = { name: string; slug: string };
defineProps<{
    category: Topic & {
        description: string | null;
        icon: string | null;
        image: string | null;
        image_alt: string;
        parent: Topic | null;
    };
    topics: Topic[];
    articles: Paginated<KnowledgeCard>;
    seo: Seo;
}>();
</script>

<template>
    <SeoHead :seo="seo" />
    <section class="bg-mist">
        <div class="shell flex items-center justify-between gap-10 py-10">
            <div>
                <Crumbs :items="seo.breadcrumbs" />
                <h1 class="display mt-5 text-4xl sm:text-5xl">
                    {{ category.name }}
                </h1>
                <p
                    v-if="category.description"
                    class="mt-3 max-w-2xl text-lg leading-relaxed text-muted-foreground"
                >
                    {{ category.description }}
                </p>
            </div>
            <img
                v-if="category.image"
                :src="category.image"
                :alt="category.image_alt"
                class="hidden aspect-[4/3] w-72 rounded-2xl object-cover md:block"
            />
            <CategoryIcon
                v-else
                :name="category.icon"
                class="hidden size-24 shrink-0 text-primary md:block"
                stroke-width="1.25"
            />
        </div>
    </section>
    <div class="shell pt-8">
        <nav
            v-if="topics.length"
            class="flex flex-wrap gap-2"
            aria-label="Topics"
        >
            <Link
                v-for="item in [
                    category.parent
                        ? { name: 'All', slug: category.parent.slug }
                        : { name: 'All', slug: category.slug },
                    ...topics,
                ]"
                :key="item.slug"
                :href="`/articles/${item.slug}`"
                class="rounded-lg px-4 py-2 text-sm font-medium"
                :class="
                    category.slug === item.slug
                        ? 'bg-primary text-primary-foreground'
                        : 'bg-secondary text-secondary-foreground hover:bg-primary/20'
                "
                :aria-current="category.slug === item.slug ? 'page' : undefined"
                >{{ item.name }}</Link
            >
        </nav>
        <div
            v-if="articles.data.length"
            class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3"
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
            class="mt-8"
            title="No articles here yet"
            text="Practitioners are writing. Look at another topic meanwhile."
        >
            <Link href="/articles" class="link">To the Knowledge Hub</Link>
        </EmptyState>
        <Pager :page="articles" class="mt-12" />
    </div>
</template>
