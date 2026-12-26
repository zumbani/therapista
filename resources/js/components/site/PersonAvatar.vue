<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ name: string; photo?: string | null }>();

const initials = computed(() => {
    const words = props.name.replace(/^(dr|prof)\.?\s/i, '').split(' ');

    return ((words[0]?.[0] ?? '') + (words.at(-1)?.[0] ?? '')).toUpperCase();
});
// A steady colour per person, so cards without photos are still easy to tell apart.
const tone = computed(
    () =>
        [
            'bg-secondary text-secondary-foreground',
            'bg-info-soft text-info',
            'bg-good-soft text-good',
            'bg-warn-soft text-warn',
        ][[...props.name].reduce((sum, c) => sum + c.charCodeAt(0), 0) % 4],
);
</script>

<template>
    <img
        v-if="photo"
        :src="photo"
        :alt="`Photo of ${name}`"
        class="aspect-square rounded-xl object-cover"
        width="640"
        height="640"
        loading="lazy"
    />
    <span
        v-else
        class="flex aspect-square items-center justify-center rounded-xl font-display text-2xl"
        :class="tone"
        aria-hidden="true"
        >{{ initials }}</span
    >
</template>
