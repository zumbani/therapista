<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import KnowledgeTile from '@/components/articles/KnowledgeTile.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type { KnowledgeCard, Paginated } from '@/types';

defineProps<{ articles: Paginated<KnowledgeCard> }>();
</script>

<template>
    <PageShell
        title="Saved articles"
        description="Only you can see this list. The authors are not told."
    >
        <div
            v-if="articles.data.length"
            class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3"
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
            title="Nothing saved yet"
            text="Choose Save on an article to keep it here."
        >
            <Button as-child
                ><Link href="/articles">Read articles</Link></Button
            >
        </EmptyState>
        <Pager :page="articles" class="mt-8" />
    </PageShell>
</template>
