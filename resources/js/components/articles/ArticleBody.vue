<script setup lang="ts">
import type { KnowledgeArticle } from '@/types';

/** The text with its sources. ArticleHtml on the server made it safe to show. */
defineProps<{ article: KnowledgeArticle }>();
</script>

<template>
    <div>
        <div class="prose article-text text-lg" v-html="article.html" />
        <section v-if="article.references.length" class="mt-12 border-t pt-8">
            <h2 class="display text-2xl">Sources</h2>
            <ol class="mt-4 grid gap-3 text-sm leading-relaxed">
                <li
                    v-for="(row, index) in article.references"
                    :id="`reference-${index + 1}`"
                    :key="index"
                    class="flex scroll-mt-24 gap-3 target:rounded-lg target:bg-mist"
                >
                    <a
                        :href="`#cited-${index + 1}`"
                        class="shrink-0 text-muted-foreground tabular-nums"
                        :aria-label="`Back to source ${index + 1} in the text`"
                        >[{{ index + 1 }}]</a
                    >
                    <span class="min-w-0 [overflow-wrap:anywhere]"
                        ><template v-if="row.author"
                            >{{ row.author }}. </template
                        ><cite>{{ row.title }}</cite>.<template
                            v-if="row.publication"
                        >
                            {{ row.publication }}.</template
                        ><template v-if="row.published_on">
                            {{ row.published_on }}.</template
                        >
                        <a
                            v-if="row.url"
                            :href="row.url"
                            class="link"
                            target="_blank"
                            rel="noopener nofollow"
                            >{{ row.doi ? `doi:${row.doi}` : 'Open source' }}</a
                        >
                        <span
                            v-if="row.notes"
                            class="block text-muted-foreground"
                            >{{ row.notes }}</span
                        ></span
                    >
                </li>
            </ol>
        </section>
        <section v-if="article.suggested_reading.length" class="mt-10">
            <h2 class="display text-2xl">Suggested reading</h2>
            <ul class="mt-3 list-disc space-y-1.5 pl-5">
                <li v-for="row in article.suggested_reading" :key="row.url">
                    <a
                        :href="row.url"
                        class="link"
                        :rel="
                            row.url.startsWith('/')
                                ? undefined
                                : 'noopener nofollow ugc'
                        "
                        >{{ row.title }}</a
                    >
                </li>
            </ul>
        </section>
    </div>
</template>
