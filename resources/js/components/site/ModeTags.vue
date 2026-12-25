<script setup lang="ts">
import { MapPin, Video } from '@lucide/vue';

defineProps<{ online: boolean; inPerson: boolean }>();
</script>

<template>
    <span class="flex flex-wrap gap-1.5">
        <span
            v-if="online"
            class="inline-flex items-center gap-1.5 rounded-md bg-secondary px-2 py-1 text-xs font-medium text-secondary-foreground"
            ><Video class="size-3.5" aria-hidden="true" />Online</span
        >
        <span
            v-if="inPerson"
            class="inline-flex items-center gap-1.5 rounded-md bg-clay-soft px-2 py-1 text-xs font-medium text-clay"
            ><MapPin class="size-3.5" aria-hidden="true" />Face-to-face</span
        >
    </span>
</template>
