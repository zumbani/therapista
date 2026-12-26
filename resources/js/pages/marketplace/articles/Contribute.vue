<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import RichText from '@/components/site/RichText.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import { useContent } from '@/composables/useContent';
import type { Seo, SiteContent } from '@/types';

const props = defineProps<{ content: SiteContent; start: string; seo: Seo }>();
const { text, rows } = useContent(() => props.content);
/** Everything between the introduction and the last invitation is a heading with text. */
const chapters = computed(() =>
    props.content.order.filter((section) => text(`${section}.body`)),
);
</script>

<template>
    <SeoHead :seo="seo" />
    <section class="bg-mist">
        <div class="shell py-14 sm:py-20">
            <h1 class="display max-w-3xl text-4xl leading-tight sm:text-6xl">
                {{ text('intro.heading') }}
            </h1>
            <RichText
                class="mt-5 max-w-2xl text-lg leading-relaxed text-muted-foreground"
                :text="text('intro.text')"
            />
            <Button size="lg" class="mt-8" as-child
                ><Link :href="start">{{ text('intro.button') }}</Link></Button
            >
        </div>
    </section>
    <div class="shell grid gap-10 pt-14 lg:grid-cols-[16rem_minmax(0,1fr)]">
        <nav class="max-lg:hidden" aria-label="On this page">
            <ul
                class="sticky top-28 grid gap-1 border-l text-sm [&_a]:block [&_a]:py-1.5 [&_a]:pl-4 [&_a:hover]:text-primary"
            >
                <li v-for="section in chapters" :key="section">
                    <a :href="`#${section}`">{{
                        text(`${section}.heading`)
                    }}</a>
                </li>
            </ul>
        </nav>
        <div class="max-w-3xl">
            <section
                v-for="section in chapters"
                :id="section"
                :key="section"
                class="scroll-mt-28 not-first:mt-12"
            >
                <h2 class="display text-2xl sm:text-3xl">
                    {{ text(`${section}.heading`) }}
                </h2>
                <div class="prose mt-4" v-html="text(`${section}.body`)" />
            </section>
        </div>
    </div>
    <section v-if="content.order.includes('start')" class="shell pt-20">
        <h2 class="display text-3xl">{{ text('start.heading') }}</h2>
        <ol class="mt-8 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
            <li
                v-for="(step, index) in rows('start.items')"
                :key="index"
                class="border-t-2 border-primary pt-5"
            >
                <p class="font-display text-2xl text-primary">
                    {{ index + 1 }}
                </p>
                <h3 class="mt-2 font-semibold">{{ step.title }}</h3>
                <RichText
                    class="mt-1 text-sm leading-relaxed text-muted-foreground"
                    :text="step.text"
                />
            </li>
        </ol>
        <Button size="lg" class="mt-10" as-child
            ><Link :href="start">{{ text('start.button') }}</Link></Button
        >
    </section>
</template>
