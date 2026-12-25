<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    addMonths,
    daysInMonth,
    longDate,
    monthName,
    todayInSouthAfrica,
    weekday,
} from '@/lib/dates';

type Slot = { value: string; label: string };

/** A month of open days and the open times on the chosen day. */
const props = defineProps<{
    /** Address that returns the open times, without the month. */
    source: string;
    initial?: string | null;
}>();
const start = defineModel<string | null>({ required: true });

const today = todayInSouthAfrica();
const firstMonth = today.slice(0, 7);
const month = ref(props.initial?.slice(0, 7) ?? firstMonth);
const date = ref<string | null>(props.initial?.slice(0, 10) ?? null);
const dates = ref<Record<string, Slot[]>>({});
const state = ref<'loading' | 'ready' | 'failed'>('loading');
const days = computed(() => daysInMonth(month.value));
const times = computed(() => (date.value && dates.value[date.value]) || []);
const hasDates = computed(() => Object.keys(dates.value).length > 0);
let request = 0;

async function load(skipEmpty = 0) {
    const current = ++request;
    state.value = 'loading';

    try {
        const join = props.source.includes('?') ? '&' : '?';
        const response = await fetch(
            `${props.source}${join}month=${month.value}`,
            { headers: { Accept: 'application/json' } },
        );

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        const body = await response.json();

        if (current !== request) {
            return;
        }

        // PHP sends an empty list, not an empty object, when nothing is open.
        dates.value = Array.isArray(body.dates) ? {} : body.dates;

        if (!hasDates.value && skipEmpty > 0) {
            month.value = addMonths(month.value, 1);
            await load(skipEmpty - 1);

            return;
        }

        if (date.value && !dates.value[date.value]) {
            date.value = null;
            start.value = null;
        }

        date.value ??= Object.keys(dates.value)[0] ?? null;
        state.value = 'ready';
    } catch {
        if (current === request) {
            state.value = 'failed';
        }
    }
}

function turn(count: number) {
    month.value = addMonths(month.value, count);
    date.value = null;
    start.value = null;
    void load();
}

function choose(day: string) {
    date.value = day;
    start.value = null;
}

onMounted(() => load(2));
watch(
    () => props.source,
    () => {
        date.value = null;
        start.value = null;
        month.value = firstMonth;
        void load(2);
    },
);
defineExpose({ reload: () => load() });
</script>

<template>
    <div class="grid gap-6 sm:grid-cols-[minmax(0,20rem)_1fr]">
        <div>
            <div class="flex items-center justify-between">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label="Previous month"
                    :disabled="month <= firstMonth"
                    @click="turn(-1)"
                    ><ChevronLeft
                /></Button>
                <p class="text-sm font-semibold" aria-live="polite">
                    {{ monthName(month) }}
                </p>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label="Next month"
                    @click="turn(1)"
                    ><ChevronRight
                /></Button>
            </div>
            <div
                class="mt-2 grid grid-cols-7 gap-1 text-center text-xs text-muted-foreground"
                aria-hidden="true"
            >
                <span
                    v-for="name in [
                        'Mon',
                        'Tue',
                        'Wed',
                        'Thu',
                        'Fri',
                        'Sat',
                        'Sun',
                    ]"
                    :key="name"
                    class="py-1"
                    >{{ name }}</span
                >
            </div>
            <div
                class="grid grid-cols-7 gap-1 transition-opacity"
                :class="{ 'opacity-40': state === 'loading' }"
                role="group"
                :aria-label="`Open days in ${monthName(month)}`"
                :aria-busy="state === 'loading'"
            >
                <button
                    v-for="(day, index) in days"
                    :key="day"
                    type="button"
                    class="aspect-square rounded-lg text-sm tabular-nums"
                    :class="[
                        day === date
                            ? 'bg-primary font-semibold text-primary-foreground'
                            : dates[day]
                              ? 'bg-secondary font-medium text-secondary-foreground hover:bg-primary/20'
                              : 'text-muted-foreground/60',
                        { 'ring-1 ring-ring ring-inset': day === today },
                    ]"
                    :style="
                        index === 0
                            ? { gridColumnStart: weekday(day) + 1 }
                            : undefined
                    "
                    :disabled="!dates[day]"
                    :aria-pressed="day === date"
                    :aria-label="`${longDate(day)}${dates[day] ? `, ${dates[day].length} open times` : ', no open times'}`"
                    @click="choose(day)"
                >
                    {{ Number(day.slice(8)) }}
                </button>
            </div>
        </div>

        <div aria-live="polite">
            <p v-if="state === 'loading'" class="text-sm text-muted-foreground">
                Looking for open times…
            </p>
            <div v-else-if="state === 'failed'" class="text-sm">
                <p>We could not load the open times.</p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="mt-3"
                    @click="load()"
                    >Try again</Button
                >
            </div>
            <p v-else-if="!hasDates" class="text-sm text-muted-foreground">
                There are no open times in {{ monthName(month) }}. Try the next
                month, or send an enquiry instead.
            </p>
            <template v-else-if="date">
                <p class="text-sm font-semibold">{{ longDate(date) }}</p>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    South African time
                </p>
                <div
                    class="mt-3 flex max-h-72 flex-wrap gap-2 overflow-y-auto p-0.5"
                    role="group"
                    aria-label="Open times"
                >
                    <button
                        v-for="time in times"
                        :key="time.value"
                        type="button"
                        class="rounded-lg border px-4 py-2 text-sm tabular-nums"
                        :class="
                            start === time.value
                                ? 'border-primary bg-primary font-semibold text-primary-foreground'
                                : 'border-input/60 bg-card hover:border-primary'
                        "
                        :aria-pressed="start === time.value"
                        @click="start = time.value"
                    >
                        {{ time.label }}
                    </button>
                </div>
            </template>
        </div>
    </div>
</template>
