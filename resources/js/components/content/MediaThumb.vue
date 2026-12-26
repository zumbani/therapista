<script setup lang="ts">
import { FileText, Film } from '@lucide/vue';
import type { MediaItem } from '@/types';

defineProps<{ item: MediaItem }>();
</script>

<template>
    <span
        class="relative flex aspect-[4/3] items-center justify-center overflow-hidden rounded-lg bg-mist"
    >
        <img
            v-if="item.kind === 'image'"
            :src="item.url"
            alt=""
            loading="lazy"
            class="size-full object-cover"
        />
        <component
            :is="item.kind === 'video' ? Film : FileText"
            v-else
            class="size-9 text-primary"
            aria-hidden="true"
        />
        <span
            v-if="item.kind !== 'image'"
            class="absolute right-2 bottom-2 rounded bg-card px-1.5 py-0.5 text-xs font-medium"
            >{{ item.type }}</span
        >
    </span>
</template>
