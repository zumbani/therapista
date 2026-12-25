<script setup lang="ts">
import { computed } from 'vue';

/** Ranked amounts, with the number always in view. */
const props = defineProps<{
    items: { label: string; value: number }[];
    format?: (value: number) => string;
}>();
const highest = computed(() =>
    Math.max(...props.items.map((item) => item.value), 1),
);
</script>

<template>
    <ul class="grid gap-3">
        <li v-for="item in items" :key="item.label">
            <p class="flex justify-between gap-4 text-sm">
                <span class="min-w-0 truncate" :title="item.label">{{
                    item.label
                }}</span>
                <span class="font-medium tabular-nums">{{
                    format
                        ? format(item.value)
                        : item.value.toLocaleString('en-ZA')
                }}</span>
            </p>
            <div class="mt-1 h-2 rounded-r bg-muted" aria-hidden="true">
                <div
                    class="h-full rounded-r bg-chart-1"
                    :style="{ width: `${(item.value / highest) * 100}%` }"
                />
            </div>
        </li>
    </ul>
</template>
