<script setup lang="ts">
import { computed, ref } from 'vue';

/** Twelve months of one measure with its total, on the brand colour. */
const props = defineProps<{
    title: string;
    months: { label: string; value: number }[];
    format: (value: number) => string;
}>();

const width = 320;
const height = 110;
const active = ref<number | null>(null);
const shown = computed(
    () => props.months[active.value ?? props.months.length - 1],
);
const total = computed(() =>
    props.months.reduce((sum, month) => sum + month.value, 0),
);
const highest = computed(() =>
    Math.max(...props.months.map((month) => month.value), 1),
);
const x = (index: number) => (index / (props.months.length - 1)) * width;
const y = (value: number) =>
    height - 6 - (value / highest.value) * (height - 20);
const line = computed(() =>
    props.months
        .map(
            (month, index) =>
                `${index ? 'L' : 'M'}${x(index)} ${y(month.value)}`,
        )
        .join(''),
);

function move(event: PointerEvent) {
    const box = (event.currentTarget as SVGElement).getBoundingClientRect();
    active.value = Math.min(
        Math.max(
            Math.round(
                ((event.clientX - box.left) / box.width) *
                    (props.months.length - 1),
            ),
            0,
        ),
        props.months.length - 1,
    );
}
function step(count: number) {
    active.value = Math.min(
        Math.max((active.value ?? props.months.length - 1) + count, 0),
        props.months.length - 1,
    );
}
</script>

<template>
    <div
        class="bg-primary text-primary-foreground"
        tabindex="0"
        role="group"
        :aria-label="`Chart: ${title}. Use the left and right arrow keys to read each month.`"
        @keydown.left.prevent="step(-1)"
        @keydown.right.prevent="step(1)"
        @blur="active = null"
    >
        <div class="flex items-start justify-between gap-3 p-5 sm:p-6">
            <div>
                <p class="text-2xl font-bold tabular-nums">
                    {{ format(total) }}
                </p>
                <p class="text-sm">{{ title }}</p>
            </div>
            <p
                class="rounded-md bg-card px-2 py-1 text-right text-xs font-medium whitespace-nowrap text-card-foreground"
                role="status"
            >
                {{ shown.label }}: {{ format(shown.value) }}
            </p>
        </div>
        <svg
            :viewBox="`0 0 ${width} ${height}`"
            class="block w-full touch-pan-y"
            aria-hidden="true"
            @pointermove="move"
            @pointerleave="active = null"
        >
            <path
                :d="`${line}L${width} ${height}L0 ${height}Z`"
                fill="currentColor"
                opacity=".18"
            />
            <path
                :d="line"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linejoin="round"
                vector-effect="non-scaling-stroke"
            />
            <circle
                v-if="active !== null"
                :cx="x(active)"
                :cy="y(months[active].value)"
                r="4"
                fill="currentColor"
            />
        </svg>
    </div>
</template>
