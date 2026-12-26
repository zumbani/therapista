<script setup lang="ts">
import { computed, ref } from 'vue';
import { rand } from '@/lib/money';

/** What practitioners paid over twelve months, on the brand colour. */
const props = defineProps<{ months: { label: string; cents: number }[] }>();

const width = 320;
const height = 110;
const active = ref<number | null>(null);
const shown = computed(
    () => props.months[active.value ?? props.months.length - 1],
);
const total = computed(() =>
    props.months.reduce((sum, month) => sum + month.cents, 0),
);
const highest = computed(() =>
    Math.max(...props.months.map((month) => month.cents), 1),
);
const x = (index: number) => (index / (props.months.length - 1)) * width;
const y = (cents: number) =>
    height - 6 - (cents / highest.value) * (height - 20);
const line = computed(() =>
    props.months
        .map(
            (month, index) =>
                `${index ? 'L' : 'M'}${x(index)} ${y(month.cents)}`,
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
        aria-label="Chart: package income in the last 12 months. Use the left and right arrow keys to read each month."
        @keydown.left.prevent="step(-1)"
        @keydown.right.prevent="step(1)"
        @blur="active = null"
    >
        <div class="flex items-start justify-between gap-3 p-5 sm:p-6">
            <div>
                <p class="text-2xl font-bold tabular-nums">{{ rand(total) }}</p>
                <p class="text-sm">Package income, last 12 months</p>
            </div>
            <p
                class="rounded-md bg-card px-2 py-1 text-right text-xs font-medium whitespace-nowrap text-card-foreground"
                role="status"
            >
                {{ shown.label }}: {{ rand(shown.cents) }}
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
                :cy="y(months[active].cents)"
                r="4"
                fill="currentColor"
            />
        </svg>
    </div>
</template>
