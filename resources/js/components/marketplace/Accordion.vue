<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { ChevronDown } from '@lucide/vue';

defineProps<{ items: { question: string; answer: string }[] }>();
</script>

<template>
    <div class="divide-y border-y">
        <details v-for="item in items" :key="item.question" class="group">
            <summary
                class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 font-medium [&::-webkit-details-marker]:hidden"
            >
                {{ item.question }}
                <ChevronDown
                    class="size-5 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
                    aria-hidden="true"
                />
            </summary>
            <RichText
                class="max-w-3xl pb-5 leading-relaxed text-muted-foreground"
                :text="item.answer"
            />
        </details>
    </div>
</template>
