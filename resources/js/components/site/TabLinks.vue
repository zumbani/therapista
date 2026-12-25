<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    label: string;
    items: { label: string; href: string; active: boolean; count?: number }[];
}>();
</script>

<template>
    <nav class="flex gap-1 overflow-x-auto border-b" :aria-label="label">
        <Link
            v-for="item in items"
            :key="item.href"
            :href="item.href"
            preserve-scroll
            class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-sm"
            :class="
                item.active
                    ? 'border-primary font-medium text-primary'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
            :aria-current="item.active ? 'page' : undefined"
            >{{ item.label
            }}<span v-if="item.count" class="ml-1.5 tabular-nums"
                >({{ item.count }})</span
            ></Link
        >
    </nav>
</template>
