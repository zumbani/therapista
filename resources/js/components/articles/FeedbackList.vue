<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import type { ArticleFeedback } from '@/types';

/** What our editors wrote. Only the author and staff ever see this. */
defineProps<{ items: ArticleFeedback[] }>();
</script>

<template>
    <section class="panel">
        <h2 class="font-semibold">Editors’ comments</h2>
        <ul class="mt-3 max-h-96 divide-y overflow-y-auto text-sm">
            <li v-for="item in items" :key="item.id" class="py-3">
                <p class="font-medium">{{ item.label }}</p>
                <RichText class="mt-1" :text="item.comments" />
                <p class="mt-1.5 text-xs text-muted-foreground">
                    {{ item.who }}, {{ item.when }}
                </p>
            </li>
        </ul>
    </section>
</template>
