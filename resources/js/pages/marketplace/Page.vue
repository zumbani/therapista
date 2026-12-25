<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import DraftNotice from '@/components/content/DraftNotice.vue';
import Accordion from '@/components/marketplace/Accordion.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import type { Seo } from '@/types';

const props = defineProps<{
    page: {
        title: string;
        slug: string;
        body: string;
        updated: string | null;
        image: string | null;
        image_alt: string;
        is_draft: boolean;
    };
    faqs: { question: string; answer: string; audience: string }[];
    seo: Seo;
}>();

const groups = computed(() =>
    [
        { key: 'clients', title: 'For people looking for support' },
        { key: 'therapists', title: 'For practitioners' },
    ]
        .map((group) => ({
            ...group,
            items: props.faqs.filter((item) => item.audience === group.key),
        }))
        .filter((group) => group.items.length),
);
const isLegal = computed(() =>
    ['terms', 'privacy', 'cookies'].includes(props.page.slug),
);
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-12">
        <article class="mx-auto max-w-3xl">
            <DraftNotice v-if="page.is_draft" />
            <h1 class="display text-4xl sm:text-5xl">{{ page.title }}</h1>
            <p
                v-if="isLegal && page.updated"
                class="mt-2 text-sm text-muted-foreground"
            >
                Last updated {{ page.updated }}
            </p>
            <img
                v-if="page.image"
                :src="page.image"
                :alt="page.image_alt"
                class="mt-8 w-full rounded-2xl"
            />
            <div class="prose mt-8" v-html="page.body" />
            <section v-for="group in groups" :key="group.key" class="mt-12">
                <h2 class="display text-2xl">{{ group.title }}</h2>
                <Accordion :items="group.items" class="mt-4" />
            </section>
            <div v-if="!isLegal" class="mt-12 flex flex-wrap gap-3">
                <Button as-child
                    ><Link href="/therapists">Find a therapist</Link></Button
                >
                <Button variant="outline" as-child
                    ><Link href="/contact">Contact us</Link></Button
                >
            </div>
        </article>
    </div>
</template>
