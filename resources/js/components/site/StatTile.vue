<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    label: string;
    value: string | number;
    /** The same measure for the period before, to show the change. */
    previous?: number;
    note?: string;
}>();

const change = computed(() => {
    if (props.previous === undefined) {
        return props.note;
    }

    const difference = Number(props.value) - props.previous;

    return difference === 0
        ? 'Same as the period before'
        : `${Math.abs(difference)} ${difference > 0 ? 'more' : 'fewer'} than the period before`;
});
</script>

<template>
    <div class="rounded-xl border bg-card p-5 shadow-xs">
        <p class="text-sm text-muted-foreground">{{ label }}</p>
        <p class="mt-1 text-3xl font-semibold tabular-nums">{{ value }}</p>
        <p v-if="change" class="mt-1 text-xs text-muted-foreground">
            {{ change }}
        </p>
    </div>
</template>
