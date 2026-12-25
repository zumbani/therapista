<script setup lang="ts">
import { computed, ref } from 'vue';

/** One measure over time. Hover or use the arrow keys to read a point. */
const props = defineProps<{
    label: string;
    points: { label: string; value: number }[];
    format?: (value: number) => string;
}>();

const width = 720;
const height = 220;
const left = 44;
const bottom = 26;
const top = 12;
const right = 12;
const active = ref<number | null>(null);
const show = (value: number) =>
    props.format ? props.format(value) : value.toLocaleString('en-ZA');

const ticks = computed(() => {
    const highest = Math.max(...props.points.map((point) => point.value), 1);
    const rough = highest / 3;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = Math.max(
        [1, 2, 5, 10].map((n) => n * power).find((n) => n >= rough) ?? rough,
        1,
    );

    return Array.from(
        { length: Math.ceil(highest / step) + 1 },
        (_, index) => index * step,
    );
});
const x = (index: number) =>
    left +
    (props.points.length < 2
        ? (width - left - right) / 2
        : (index / (props.points.length - 1)) * (width - left - right));
const y = (value: number) =>
    top + (1 - value / ticks.value.at(-1)!) * (height - top - bottom);
const line = computed(() =>
    props.points
        .map(
            (point, index) =>
                `${index ? 'L' : 'M'}${x(index).toFixed(1)} ${y(point.value).toFixed(1)}`,
        )
        .join(''),
);
const area = computed(
    () =>
        `${line.value}L${x(props.points.length - 1)} ${y(0)}L${x(0)} ${y(0)}Z`,
);
const labels = computed(() => {
    const last = props.points.length - 1;

    return [...new Set([0, Math.round(last / 2), last])].filter((i) => i >= 0);
});

function move(event: PointerEvent) {
    const box = (event.currentTarget as SVGElement).getBoundingClientRect();
    const position = ((event.clientX - box.left) / box.width) * width;
    const index = Math.round(
        ((position - left) / (width - left - right)) *
            (props.points.length - 1),
    );
    active.value = Math.min(Math.max(index, 0), props.points.length - 1);
}

function step(count: number) {
    active.value = Math.min(
        Math.max((active.value ?? props.points.length - 1) + count, 0),
        props.points.length - 1,
    );
}
</script>

<template>
    <figure>
        <div
            class="relative rounded-lg"
            tabindex="0"
            role="group"
            :aria-label="`Chart: ${label}. Use the left and right arrow keys to read each point.`"
            @keydown.left.prevent="step(-1)"
            @keydown.right.prevent="step(1)"
            @blur="active = null"
        >
            <svg
                :viewBox="`0 0 ${width} ${height}`"
                class="block w-full touch-pan-y"
                aria-hidden="true"
                @pointermove="move"
                @pointerleave="active = null"
            >
                <g v-for="tick in ticks" :key="tick">
                    <line
                        :x1="left"
                        :x2="width - right"
                        :y1="y(tick)"
                        :y2="y(tick)"
                        stroke="var(--border)"
                    />
                    <text
                        :x="left - 8"
                        :y="y(tick) + 4"
                        text-anchor="end"
                        class="fill-muted-foreground text-[11px] tabular-nums"
                    >
                        {{ show(tick) }}
                    </text>
                </g>
                <text
                    v-for="index in labels"
                    :key="index"
                    :x="x(index)"
                    :y="height - 6"
                    :text-anchor="
                        index === 0
                            ? 'start'
                            : index === points.length - 1
                              ? 'end'
                              : 'middle'
                    "
                    class="fill-muted-foreground text-[11px]"
                >
                    {{ points[index]?.label }}
                </text>
                <path :d="area" fill="var(--chart-1)" opacity=".1" />
                <path
                    :d="line"
                    fill="none"
                    stroke="var(--chart-1)"
                    stroke-width="2"
                    stroke-linejoin="round"
                />
                <template v-if="active !== null">
                    <line
                        :x1="x(active)"
                        :x2="x(active)"
                        :y1="top"
                        :y2="y(0)"
                        stroke="var(--muted-foreground)"
                    />
                    <circle
                        :cx="x(active)"
                        :cy="y(points[active].value)"
                        r="5"
                        fill="var(--chart-1)"
                        stroke="var(--card)"
                        stroke-width="2"
                    />
                </template>
            </svg>
            <div
                v-if="active !== null"
                class="pointer-events-none absolute top-0 rounded-lg border bg-popover px-3 py-2 text-sm whitespace-nowrap shadow-md"
                :style="{
                    left: `${(x(active) / width) * 100}%`,
                    transform:
                        active > points.length / 2
                            ? 'translateX(calc(-100% - 10px))'
                            : 'translateX(10px)',
                }"
                role="status"
            >
                <strong>{{ show(points[active].value) }}</strong>
                <span class="ml-2 text-muted-foreground">{{
                    points[active].label
                }}</span>
            </div>
        </div>
        <details class="mt-2 text-sm">
            <summary class="cursor-pointer text-muted-foreground">
                Show as a table
            </summary>
            <div class="mt-2 max-h-64 overflow-y-auto rounded-lg border">
                <table class="w-full text-left">
                    <thead class="bg-muted">
                        <tr>
                            <th class="px-3 py-1.5 font-medium">Date</th>
                            <th class="px-3 py-1.5 text-right font-medium">
                                {{ label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="point in points"
                            :key="point.label"
                            class="border-t"
                        >
                            <td class="px-3 py-1.5">{{ point.label }}</td>
                            <td class="px-3 py-1.5 text-right tabular-nums">
                                {{ show(point.value) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>
    </figure>
</template>
