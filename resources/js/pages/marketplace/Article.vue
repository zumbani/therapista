<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import DraftNotice from '@/components/content/DraftNotice.vue';
import ArticleTile from '@/components/marketplace/ArticleTile.vue';
import Crumbs from '@/components/site/Crumbs.vue';
import EmergencyNotice from '@/components/site/EmergencyNotice.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import type { ArticleCard, Seo } from '@/types';

defineProps<{
    post: ArticleCard & {
        body: string;
        reviewed_by: string | null;
        author_slug: string | null;
        image_alt: string;
        is_draft: boolean;
    };
    more: ArticleCard[];
    seo: Seo;
}>();
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-8">
        <article class="mx-auto max-w-2xl">
            <DraftNotice v-if="post.is_draft" />
            <Crumbs :items="seo.breadcrumbs" />
            <h1 class="display mt-4 text-4xl leading-tight sm:text-5xl">
                {{ post.title }}
            </h1>
            <p class="mt-4 text-sm text-muted-foreground">
                By
                <Link
                    v-if="post.author_slug"
                    :href="`/therapists/${post.author_slug}`"
                    class="link"
                    >{{ post.author }}</Link
                ><template v-else>{{ post.author }}</template>, {{ post.date }},
                {{ post.minutes }} min read<template v-if="post.reviewed_by"
                    >. Reviewed by {{ post.reviewed_by }}</template
                >
            </p>
            <img
                v-if="post.image"
                :src="post.image"
                :alt="post.image_alt"
                class="mt-8 rounded-2xl"
            />
            <div class="prose mt-8 text-lg" v-html="post.body" />
            <EmergencyNotice class="mt-12" />
        </article>
        <section v-if="more.length" class="mt-16 border-t pt-10">
            <h2 class="display text-2xl">Keep reading</h2>
            <div class="mt-6 grid gap-10 md:grid-cols-3">
                <ArticleTile
                    v-for="item in more"
                    :key="item.slug"
                    :article="item"
                />
            </div>
        </section>
    </div>
</template>
