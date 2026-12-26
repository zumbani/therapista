<script setup lang="ts">
import { computed, ref } from 'vue';

/** Two or three counts side by side for each period. Hover or use the arrow keys to read them. */
const props = defineProps<{
    label: string;
    series: { name: string; color: string }[];
    points: { label: string; values: number[] }[];
}>();

const width = 720;
const height = 300;
const left = 40;
const bottom = 28;
const top = 12;
const right = 8;
const bar = 9;
const active = ref<number | null>(null);

const ticks = computed(() => {
    const highest = Math.max(
        ...props.points.flatMap((point) => point.values),
        4,
    );
    const rough = highest / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = [1, 2, 5, 10]
        .map((n) => n * power)
        .find((n) => n >= rough && n >= 1)!;

    return Array.from(
        { length: Math.ceil(highest / step) + 1 },
        (_, index) => index * step,
    );
});
const slot = computed(() => (width - left - right) / props.points.length);
const middle = (index: number) => left + slot.value * (index + 0.5);
const y = (value: number) =>
    top + (1 - value / ticks.value.at(-1)!) * (height - top - bottom);

/** A bar with a rounded top, standing on the line. */
function shape(index: number, order: number, value: number) {
    const total = props.series.length * bar + (props.series.length - 1) * 2;
    const x = middle(index) - total / 2 + order * (bar + 2);
    const base = y(0);
    const radius = Math.min(4, base - y(value));

    return `M${x} ${base}V${y(value) + radius}q0 -${radius} ${radius} -${radius}h${bar - 2 * radius}q${radius} 0 ${radius} ${radius}V${base}Z`;
}

function move(event: PointerEvent) {
    const box = (event.currentTarget as SVGElement).getBoundingClientRect();
    const position = ((event.clientX - box.left) / box.width) * width;
    const index = Math.floor((position - left) / slot.value);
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
        <figcaption class="mb-3 flex flex-wrap gap-x-5 gap-y-1 text-sm">
            <span
                v-for="item in series"
                :key="item.name"
                class="flex items-center gap-2"
            >
                <span
                    class="size-2.5 rounded-sm"
                    :style="{ background: item.color }"
                    aria-hidden="true"
                />{{ item.name }}
            </span>
        </figcaption>
        <div
            class="relative rounded-lg"
            tabindex="0"
            role="group"
            :aria-label="`Chart: ${label}. Use the left and right arrow keys to read each month.`"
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
                <rect
                    v-if="active !== null"
                    :x="middle(active) - slot / 2"
                    :y="top"
                    :width="slot"
                    :height="height - top - bottom"
                    fill="var(--muted)"
                />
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
                        {{ tick.toLocaleString('en-ZA') }}
                    </text>
                </g>
                <g v-for="(point, index) in points" :key="point.label">
                    <template v-for="(value, order) in point.values">
                        <path
                            v-if="value"
                            :key="order"
                            :d="shape(index, order, value)"
                            :fill="series[order].color"
                        />
                    </template>
                    <text
                        :x="middle(index)"
                        :y="height - 8"
                        text-anchor="middle"
                        class="fill-muted-foreground text-[11px]"
                    >
                        {{ point.label.split(' ')[0] }}
                    </text>
                </g>
            </svg>
            <div
                v-if="active !== null"
                class="pointer-events-none absolute top-0 rounded-lg border bg-popover px-3 py-2 text-sm whitespace-nowrap shadow-md"
                :style="{
                    left: `${(middle(active) / width) * 100}%`,
                    transform:
                        active >= points.length / 2
                            ? 'translateX(calc(-100% - 24px))'
                            : 'translateX(24px)',
                }"
                role="status"
            >
                <p class="text-muted-foreground">{{ points[active].label }}</p>
                <p
                    v-for="(item, order) in series"
                    :key="item.name"
                    class="mt-0.5 flex items-center gap-2"
                >
                    <span
                        class="h-0.5 w-3"
                        :style="{ background: item.color }"
                        aria-hidden="true"
                    />
                    <strong>{{ points[active].values[order] }}</strong>
                    {{ item.name.toLowerCase() }}
                </p>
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
                            <th class="px-3 py-1.5 font-medium">Month</th>
                            <th
                                v-for="item in series"
                                :key="item.name"
                                class="px-3 py-1.5 text-right font-medium"
                            >
                                {{ item.name }}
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
                            <td
                                v-for="(value, order) in point.values"
                                :key="order"
                                class="px-3 py-1.5 text-right tabular-nums"
                            >
                                {{ value }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>
    </figure>
</template>
