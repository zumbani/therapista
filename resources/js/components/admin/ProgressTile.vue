<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import { computed } from 'vue';

/** One figure as a part of a whole, with a bar that shows how much. */
const props = defineProps<{
    icon: LucideIcon;
    value: string;
    label: string;
    detail: string;
    percent: number;
    color: string;
    href: string;
}>();
const share = computed(() => Math.min(Math.max(props.percent, 0), 100));
</script>

<template>
    <Link
        :href="href"
        class="panel flex flex-col justify-between gap-7 transition-shadow hover:shadow-md"
    >
        <span class="flex items-center gap-4">
            <span
                class="flex size-12 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground"
            >
                <component :is="icon" class="size-5" aria-hidden="true" />
            </span>
            <span class="min-w-0">
                <span
                    class="block text-2xl leading-tight font-bold tabular-nums"
                    >{{ value }}</span
                >
                <span class="block text-sm font-medium">{{ label }}</span>
            </span>
        </span>
        <span class="block">
            <span class="flex justify-between gap-3 text-xs">
                <span class="text-muted-foreground">{{ detail }}</span>
                <span class="font-medium tabular-nums">{{ percent }}%</span>
            </span>
            <span
                class="mt-2 block h-1 overflow-hidden rounded-full bg-muted"
                aria-hidden="true"
            >
                <span
                    class="block h-full rounded-full"
                    :style="{ width: `${share}%`, background: color }"
                />
            </span>
        </span>
    </Link>
</template>
