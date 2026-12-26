<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    addDays,
    addMonths,
    daysInMonth,
    longDate,
    monthName,
    shortDate,
    weekday,
} from '@/lib/dates';
import type { DayChange, Holiday, WorkingHour } from '@/types/calendar';

/** A month to choose days from, a way to block a longer period, and the list of days off. */
const props = defineProps<{
    today: string;
    hours: WorkingHour[];
    changes: DayChange[];
    holidays: Holiday[];
    closedOnHolidays: boolean;
    booked: Record<string, number>;
}>();

const month = ref(props.today.slice(0, 7));
const days = computed(() => daysInMonth(month.value));
const chosen = ref<string[]>([]);
const form = useForm({ reason: '' });
const period = ref({ from: '', until: '' });

const changeOn = (date: string) =>
    props.changes.find((row) => row.date === date);
const isBlocked = (date: string) => changeOn(date)?.is_closed === true;
const holidayOn = (date: string) =>
    props.holidays.find((row) => row.date === date);
const works = (date: string) =>
    props.hours.some((row) => row.weekday === weekday(date) + 1);

function describe(date: string) {
    const change = changeOn(date);
    const count = props.booked[date] ?? 0;

    return [
        change?.is_closed
            ? 'blocked'
            : change
              ? `open ${change.hours}`
              : holidayOn(date) && props.closedOnHolidays
                ? `closed, ${holidayOn(date)?.name}`
                : works(date)
                  ? 'working day'
                  : 'not working',
        count ? `${count} ${count === 1 ? 'appointment' : 'appointments'}` : '',
    ]
        .filter(Boolean)
        .join(', ');
}

const lookOf = (date: string) =>
    isBlocked(date)
        ? 'border-dashed border-input bg-muted text-muted-foreground line-through'
        : changeOn(date) ||
            (works(date) && !(holidayOn(date) && props.closedOnHolidays))
          ? 'border-good/45 bg-good-soft'
          : 'border-transparent text-muted-foreground';

function toggle(date: string) {
    chosen.value = chosen.value.includes(date)
        ? chosen.value.filter((item) => item !== date)
        : [...chosen.value, date].sort();
}

const chosenAppointments = computed(() =>
    chosen.value.reduce((sum, date) => sum + (props.booked[date] ?? 0), 0),
);

function choosePeriod() {
    const { from, until } = period.value;
    const dates: string[] = [];

    for (
        let date = from;
        date <= until && dates.length < 366;
        date = addDays(date, 1)
    ) {
        dates.push(date);
    }

    chosen.value = [...new Set([...chosen.value, ...dates])].sort();
    month.value = from.slice(0, 7);
    period.value = { from: '', until: '' };
}

function clear() {
    chosen.value = [];
    form.reset();
    form.clearErrors();
}

const save = (isClosed: boolean) =>
    form
        .transform((data) => ({
            ...data,
            dates: isClosed
                ? chosen.value
                : chosen.value.filter((date) => changeOn(date)),
            is_closed: isClosed,
        }))
        .put('/practice/calendar/days', {
            preserveScroll: true,
            onSuccess: clear,
        });

/** Days in a row with the same note read as one entry. */
const groups = computed(() => {
    const result: (DayChange & { until: string; dates: string[] })[] = [];

    for (const row of props.changes) {
        const last = result.at(-1);

        if (
            last &&
            last.is_closed === row.is_closed &&
            last.hours === row.hours &&
            last.reason === row.reason &&
            addDays(last.until, 1) === row.date
        ) {
            last.until = row.date;
            last.dates.push(row.date);
        } else {
            result.push({ ...row, until: row.date, dates: [row.date] });
        }
    }

    return result;
});
const restore = (dates: string[]) =>
    router.put(
        '/practice/calendar/days',
        { dates, is_closed: false },
        { preserveScroll: true },
    );
</script>

<template>
    <div class="grid items-start gap-6 lg:grid-cols-2">
        <section class="panel">
            <h2 class="display text-2xl">Block days</h2>
            <p class="mt-1.5 text-sm text-muted-foreground">
                Select the days you are not working. Clients cannot book them.
            </p>
            <div class="mt-4 flex items-center justify-between">
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Previous month"
                    :disabled="month <= today.slice(0, 7)"
                    @click="month = addMonths(month, -1)"
                    ><ChevronLeft
                /></Button>
                <h3 class="font-medium" aria-live="polite">
                    {{ monthName(month) }}
                </h3>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Next month"
                    @click="month = addMonths(month, 1)"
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
                    >{{ name }}</span
                >
            </div>
            <div class="mt-1 grid grid-cols-7 gap-1">
                <button
                    v-for="(date, index) in days"
                    :key="date"
                    type="button"
                    class="relative grid h-12 cursor-pointer place-items-center rounded-lg border text-sm tabular-nums hover:ring-2 hover:ring-ring/50 disabled:cursor-default disabled:opacity-40 disabled:hover:ring-0"
                    :class="[
                        lookOf(date),
                        {
                            'ring-2 ring-primary hover:ring-primary':
                                chosen.includes(date),
                            'font-semibold': date === today,
                        },
                    ]"
                    :style="
                        index === 0
                            ? { gridColumnStart: weekday(date) + 1 }
                            : undefined
                    "
                    :disabled="date < today"
                    :aria-pressed="chosen.includes(date)"
                    :aria-label="`${longDate(date)}, ${describe(date)}`"
                    :title="describe(date)"
                    @click="toggle(date)"
                >
                    {{ Number(date.slice(8)) }}
                    <span
                        v-if="booked[date]"
                        class="absolute bottom-1.5 size-1.5 rounded-full bg-primary"
                        aria-hidden="true"
                    />
                </button>
            </div>
            <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs">
                <li class="flex items-center gap-2">
                    <span
                        class="size-3.5 rounded border border-good/45 bg-good-soft"
                        aria-hidden="true"
                    />Working
                </li>
                <li class="flex items-center gap-2">
                    <span
                        class="size-3.5 rounded border border-dashed border-input bg-muted"
                        aria-hidden="true"
                    />Blocked
                </li>
                <li class="flex items-center gap-2">
                    <span
                        class="size-1.5 rounded-full bg-primary"
                        aria-hidden="true"
                    />Has appointments
                </li>
            </ul>

            <form
                v-if="chosen.length"
                class="mt-5 grid gap-3 rounded-xl border bg-card p-4"
                aria-label="Change the selected days"
                @submit.prevent="save(true)"
            >
                <p class="font-medium" role="status">
                    {{
                        chosen.length === 1
                            ? longDate(chosen[0])
                            : `${chosen.length} days selected`
                    }}
                </p>
                <p
                    v-if="chosenAppointments"
                    class="rounded-lg bg-warn-soft p-3 text-sm"
                >
                    You have {{ chosenAppointments }}
                    {{
                        chosenAppointments === 1
                            ? 'appointment that stays'
                            : 'appointments that stay'
                    }}
                    booked until you move or cancel under
                    <a href="/practice/bookings" class="link">Appointments</a>.
                </p>
                <TextField
                    v-model="form.reason"
                    label="Note, only you see it"
                    optional
                    placeholder="Leave, training, conference"
                    maxlength="100"
                    :error="form.errors.reason"
                />
                <FormErrors :keys="['form', 'dates', 'dates.0']" />
                <div class="flex flex-wrap gap-3">
                    <Button type="submit" :disabled="form.processing">{{
                        chosen.length === 1
                            ? 'Block this day'
                            : 'Block these days'
                    }}</Button>
                    <Button
                        v-if="chosen.some((date) => changeOn(date))"
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="save(false)"
                        >Back to weekly slots</Button
                    >
                    <Button type="button" variant="ghost" @click="clear"
                        >Cancel</Button
                    >
                </div>
            </form>
        </section>

        <div class="grid gap-6">
            <section class="panel">
                <h2 class="display text-2xl">Going away?</h2>
                <form
                    class="mt-4 grid items-start gap-4 sm:grid-cols-2"
                    @submit.prevent="choosePeriod"
                >
                    <TextField
                        v-model="period.from"
                        type="date"
                        label="First day off"
                        :min="today"
                        required
                    />
                    <TextField
                        v-model="period.until"
                        type="date"
                        label="Last day off"
                        :min="period.from || today"
                        required
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        class="justify-self-start"
                        :disabled="!period.from || period.until < period.from"
                        >Select these days</Button
                    >
                </form>
            </section>

            <section class="panel">
                <h2 class="display text-2xl">Coming up</h2>
                <ul v-if="groups.length" class="mt-3 divide-y border-y">
                    <li
                        v-for="row in groups"
                        :key="row.id"
                        class="flex items-center justify-between gap-3 py-2.5 text-sm"
                    >
                        <span
                            ><span class="font-medium"
                                >{{ shortDate(row.date)
                                }}<template v-if="row.until !== row.date">
                                    to {{ shortDate(row.until) }}</template
                                ></span
                            >
                            <span class="block text-muted-foreground"
                                >{{
                                    row.is_closed
                                        ? row.dates.length === 1
                                            ? 'Blocked'
                                            : `${row.dates.length} days blocked`
                                        : `Open ${row.hours}`
                                }}<template v-if="row.reason"
                                    >, {{ row.reason }}</template
                                ></span
                            ></span
                        >
                        <Button
                            variant="outline"
                            size="sm"
                            :aria-label="`${row.is_closed ? 'Open again' : 'Back to weekly slots'}, ${longDate(row.date)}`"
                            @click="restore(row.dates)"
                            >{{
                                row.is_closed
                                    ? 'Open again'
                                    : 'Back to weekly slots'
                            }}</Button
                        >
                    </li>
                </ul>
                <p v-else class="mt-2 text-sm text-muted-foreground">
                    No days off planned.
                </p>
                <p
                    v-if="closedOnHolidays && holidays.length"
                    class="mt-4 text-sm text-muted-foreground"
                >
                    Public holidays are closed for you. Next:
                    {{ holidays[0].name }}, {{ shortDate(holidays[0].date) }}.
                </p>
            </section>
        </div>
    </div>
</template>
