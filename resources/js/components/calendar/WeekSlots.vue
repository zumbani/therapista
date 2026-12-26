<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    EllipsisVertical,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import Modal from '@/components/site/Modal.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { addDays, longDate, shortDate } from '@/lib/dates';
import type {
    CalendarDay,
    CalendarItem,
    CalendarSlot,
    CalendarWeek,
    SlotState,
} from '@/types/calendar';

/** One week of slots. Choose one or many, then block them or open them again. */
const props = defineProps<{ week: CalendarWeek; hasHours: boolean }>();
defineEmits<{ setUp: [] }>();

const chosen = ref<Record<string, CalendarItem>>({});
const selection = computed(() => Object.values(chosen.value));
const canOpen = computed(() => selection.value.some((item) => item.block));
const change = useForm({ reason: '' });
const isBusy = ref(false);

const initialDay = () =>
    props.week.days.some((day) => day.date === props.week.today)
        ? props.week.today
        : props.week.start;
/** Phones show one day at a time. */
const shownDay = ref(initialDay());

watch(
    () => props.week.start,
    () => {
        chosen.value = {};
        shownDay.value = initialDay();
    },
);

const looks: Record<SlotState, { label: string; class: string }> = {
    open: {
        label: 'Open',
        class: 'border-good/45 bg-good-soft text-foreground',
    },
    appointment: {
        label: 'Client appointment',
        class: 'border-primary bg-primary text-primary-foreground',
    },
    request: {
        label: 'Waiting for your answer',
        class: 'border-warn bg-warn-soft text-foreground',
    },
    booked: {
        label: 'Booked',
        class: 'border-primary/40 bg-secondary text-secondary-foreground',
    },
    unavailable: {
        label: 'Not available',
        class: 'border-dashed border-input bg-muted text-muted-foreground',
    },
    google: {
        label: 'Busy in Google Calendar',
        class: 'border-input bg-muted text-muted-foreground',
    },
    break: {
        label: 'Break after appointment',
        class: 'border-dashed bg-transparent text-muted-foreground',
    },
};
const legend: SlotState[] = ['open', 'appointment', 'booked', 'unavailable'];

const isChangeable = (slot: CalendarSlot) =>
    !slot.is_past && ['open', 'booked', 'unavailable'].includes(slot.state);
const textOf = (item: CalendarItem) => item.label || looks[item.state].label;
const isEditableDay = (day: CalendarDay) => day.date >= props.week.today;
const openCount = (day: CalendarDay) =>
    day.slots.filter((slot) => slot.state === 'open' && !slot.is_past).length;
const summary = (day: CalendarDay) => {
    const open = openCount(day);

    return (
        {
            blocked: 'Blocked',
            holiday: 'Public holiday',
            closed: 'Not working',
        }[day.status as string] ??
        (day.date < props.week.today ? 'Past' : `${open} open`)
    );
};

function choose(item: CalendarItem, on: boolean) {
    if (on) {
        chosen.value[item.starts_at] = item;
    } else {
        delete chosen.value[item.starts_at];
    }
}

// With a mouse, press and drag across slots to choose several at once.
const dragging = ref<{ on: boolean } | null>(null);
let handledByMouse = false;

function press(event: PointerEvent, slot: CalendarSlot) {
    if (event.pointerType !== 'mouse' || event.button !== 0) {
        return;
    }

    handledByMouse = true;
    dragging.value = { on: !chosen.value[slot.starts_at] };
    choose(slot, dragging.value.on);
}

function dragOver(slot: CalendarSlot) {
    if (dragging.value && isChangeable(slot)) {
        choose(slot, dragging.value.on);
    }
}

function click(slot: CalendarSlot) {
    if (!handledByMouse) {
        choose(slot, !chosen.value[slot.starts_at]);
    }
}

function release() {
    dragging.value = null;
    // The click that follows a mouse press has already been dealt with.
    setTimeout(() => (handledByMouse = false));
}

onMounted(() => {
    window.addEventListener('pointerup', release);
    window.addEventListener('pointercancel', release);
});
onBeforeUnmount(() => {
    window.removeEventListener('pointerup', release);
    window.removeEventListener('pointercancel', release);
});

function clearChoice() {
    chosen.value = {};
    change.reset();
    change.clearErrors();
}

function send(as: 'booked' | 'unavailable' | 'open', items = selection.value) {
    change
        .transform((data) => ({
            as,
            reason: data.reason,
            slots: items.map(({ starts_at, ends_at }) => ({
                starts_at,
                ends_at,
            })),
        }))
        .put('/practice/calendar/slots', {
            preserveScroll: true,
            onSuccess: clearChoice,
        });
}

function setDay(day: CalendarDay, isClosed: boolean) {
    router.put(
        '/practice/calendar/days',
        { dates: [day.date], is_closed: isClosed },
        {
            preserveScroll: true,
            onStart: () => (isBusy.value = true),
            onFinish: () => (isBusy.value = false),
            onSuccess: clearChoice,
        },
    );
}

function chooseDay(day: CalendarDay) {
    day.slots.filter(isChangeable).forEach((slot) => choose(slot, true));
}

const hours = useForm({ date: '', start_time: '09:00', end_time: '17:00' });
const isChangingHours = ref(false);

function changeHours(day: CalendarDay) {
    hours.clearErrors();
    hours.date = day.date;
    hours.start_time = day.special?.start_time ?? day.slots[0]?.from ?? '09:00';
    hours.end_time =
        day.special?.end_time ?? day.slots.at(-1)?.until ?? '17:00';
    isChangingHours.value = true;
}

const saveHours = () =>
    hours.post('/practice/calendar/exceptions', {
        preserveScroll: true,
        onSuccess: () => {
            isChangingHours.value = false;
            clearChoice();
        },
    });
const goTo = (date: string) =>
    router.get(
        '/practice/calendar',
        { week: date },
        { only: ['week'], preserveScroll: true, preserveState: true },
    );
</script>

<template>
    <section class="panel">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="display text-2xl">
                {{ shortDate(week.start) }} to
                {{ shortDate(addDays(week.start, 6)) }}
            </h2>
            <div class="flex items-center gap-1">
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Previous week"
                    @click="goTo(addDays(week.start, -7))"
                    ><ChevronLeft
                /></Button>
                <Button variant="outline" size="sm" @click="goTo(week.today)"
                    >This week</Button
                >
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Next week"
                    @click="goTo(addDays(week.start, 7))"
                    ><ChevronRight
                /></Button>
            </div>
        </div>

        <div
            v-if="!hasHours"
            class="mt-4 flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-mist p-5"
        >
            <p>Your weekly slots are not set up yet, so clients cannot book.</p>
            <Button @click="$emit('setUp')">Set up my slots</Button>
        </div>
        <p v-else class="mt-2 text-sm text-muted-foreground">
            Select one slot or several, then block them or open them again. Use
            the menu next to a date to block the whole day.
        </p>

        <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs">
            <li
                v-for="state in legend"
                :key="state"
                class="flex items-center gap-2"
            >
                <span
                    class="size-3.5 rounded border"
                    :class="looks[state].class"
                    aria-hidden="true"
                />{{ looks[state].label }}
            </li>
        </ul>

        <div
            class="mt-4 grid grid-cols-7 gap-1 lg:hidden"
            role="group"
            aria-label="Day"
        >
            <button
                v-for="day in week.days"
                :key="day.date"
                type="button"
                class="grid justify-items-center gap-0.5 rounded-lg border py-2 text-xs"
                :class="
                    day.date === shownDay
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'bg-card'
                "
                :aria-pressed="day.date === shownDay"
                :aria-label="`${longDate(day.date)}, ${summary(day)}`"
                @click="shownDay = day.date"
            >
                <span>{{ shortDate(day.date).slice(0, 3) }}</span>
                <span class="text-base font-medium tabular-nums">{{
                    Number(day.date.slice(8))
                }}</span>
                <span
                    class="size-1.5 rounded-full"
                    :class="openCount(day) ? 'bg-good' : 'bg-transparent'"
                    aria-hidden="true"
                />
            </button>
        </div>

        <ol
            class="mt-3 grid gap-px overflow-hidden rounded-xl border bg-border lg:mt-4 lg:grid-cols-7"
        >
            <li
                v-for="day in week.days"
                :key="day.date"
                class="min-w-0 bg-card p-3 lg:block lg:min-h-64 lg:p-2"
                :class="{ hidden: day.date !== shownDay }"
            >
                <div class="flex items-start justify-between gap-1">
                    <h3 class="text-sm font-medium">
                        {{ shortDate(day.date) }}
                        <span
                            class="block text-xs font-normal"
                            :class="
                                day.date === week.today
                                    ? 'text-primary'
                                    : 'text-muted-foreground'
                            "
                            >{{ day.date === week.today ? 'Today, ' : ''
                            }}{{ summary(day) }}</span
                        >
                    </h3>
                    <DropdownMenu v-if="isEditableDay(day)">
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="-mt-1 -mr-1 size-8 shrink-0"
                                :disabled="isBusy"
                                :aria-label="`Change ${longDate(day.date)}`"
                                ><EllipsisVertical
                            /></Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem
                                v-if="day.status === 'blocked'"
                                @select="setDay(day, false)"
                                >Open this day again</DropdownMenuItem
                            >
                            <template v-else>
                                <DropdownMenuItem
                                    v-if="
                                        ['open', 'special'].includes(day.status)
                                    "
                                    @select="setDay(day, true)"
                                    >Block the whole day</DropdownMenuItem
                                >
                                <DropdownMenuItem
                                    v-if="day.slots.some(isChangeable)"
                                    @select="chooseDay(day)"
                                    >Select all slots</DropdownMenuItem
                                >
                                <DropdownMenuItem @select="changeHours(day)">{{
                                    ['open', 'special'].includes(day.status)
                                        ? 'Change hours for this day only'
                                        : 'Work on this day only'
                                }}</DropdownMenuItem>
                                <DropdownMenuItem
                                    v-if="day.status === 'special'"
                                    @select="setDay(day, false)"
                                    >Back to weekly hours</DropdownMenuItem
                                >
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <p
                    v-if="day.status === 'blocked' && day.reason"
                    class="mt-2 text-xs text-muted-foreground"
                >
                    {{ day.reason }}
                </p>
                <p
                    v-else-if="day.holiday"
                    class="mt-2 text-xs text-muted-foreground"
                >
                    {{ day.holiday }}
                </p>

                <ul class="mt-2 grid grid-cols-2 gap-1.5 lg:grid-cols-1">
                    <li v-for="slot in day.slots" :key="slot.starts_at">
                        <Link
                            v-if="slot.booking"
                            :href="`/practice/bookings/${slot.booking}`"
                            class="block h-full rounded-lg border px-2.5 py-1.5 text-xs hover:underline"
                            :class="looks[slot.state].class"
                        >
                            <span class="block text-sm font-medium tabular-nums"
                                >{{ slot.from }} to {{ slot.until }}</span
                            >
                            <span class="block truncate">{{
                                textOf(slot)
                            }}</span>
                            <span
                                v-if="slot.state === 'request'"
                                class="block truncate"
                                >Needs your answer</span
                            >
                        </Link>
                        <button
                            v-else
                            type="button"
                            class="relative block h-full w-full rounded-lg border px-2.5 py-1.5 text-left text-xs transition-shadow select-none enabled:cursor-pointer enabled:hover:ring-2 enabled:hover:ring-ring/50 disabled:opacity-60"
                            :class="[
                                looks[slot.state].class,
                                {
                                    'ring-2 ring-primary enabled:hover:ring-primary':
                                        chosen[slot.starts_at],
                                },
                            ]"
                            :disabled="!isChangeable(slot)"
                            :aria-pressed="Boolean(chosen[slot.starts_at])"
                            :aria-label="`${longDate(day.date)}, ${slot.from} to ${slot.until}, ${textOf(slot)}`"
                            @pointerdown="press($event, slot)"
                            @pointerenter="dragOver(slot)"
                            @click="click(slot)"
                        >
                            <span class="block text-sm font-medium tabular-nums"
                                >{{ slot.from }} to {{ slot.until }}</span
                            >
                            <span class="block truncate">{{
                                slot.state === 'open'
                                    ? slot.is_past
                                        ? 'Past'
                                        : (slot.hint ?? slot.only ?? 'Open')
                                    : textOf(slot)
                            }}</span>
                            <Check
                                v-if="chosen[slot.starts_at]"
                                class="absolute top-1 right-1 size-4 rounded-full bg-primary p-0.5 text-primary-foreground"
                                aria-hidden="true"
                            />
                        </button>
                    </li>
                </ul>

                <template v-if="day.extras.length">
                    <h4 class="mt-3 text-xs text-muted-foreground">
                        {{
                            day.status === 'blocked'
                                ? 'Still in your calendar'
                                : 'Outside your slots'
                        }}
                    </h4>
                    <ul class="mt-1 grid gap-1.5">
                        <li
                            v-for="item in day.extras"
                            :key="item.starts_at + item.state"
                            class="rounded-lg border px-2.5 py-1.5 text-xs"
                            :class="looks[item.state].class"
                        >
                            <component
                                :is="item.booking ? Link : 'span'"
                                :href="
                                    item.booking
                                        ? `/practice/bookings/${item.booking}`
                                        : undefined
                                "
                                class="block"
                                :class="{ 'hover:underline': item.booking }"
                                ><span class="font-medium tabular-nums"
                                    >{{ item.from }} to {{ item.until }}</span
                                ><span class="block truncate">{{
                                    textOf(item)
                                }}</span></component
                            >
                            <button
                                v-if="item.block && isEditableDay(day)"
                                type="button"
                                class="link cursor-pointer"
                                :aria-label="`Remove block ${item.from} to ${item.until} on ${longDate(day.date)}`"
                                @click="send('open', [item])"
                            >
                                Remove
                            </button>
                        </li>
                    </ul>
                </template>
            </li>
        </ol>

        <form
            v-if="selection.length"
            class="sticky bottom-3 z-20 mt-4 grid gap-3 rounded-xl border bg-card p-4 shadow-lg"
            aria-label="Change the selected slots"
            @submit.prevent
        >
            <div class="flex flex-wrap items-end gap-3">
                <p class="w-full font-medium sm:w-auto sm:pb-2.5" role="status">
                    {{ selection.length }}
                    {{ selection.length === 1 ? 'slot' : 'slots' }} selected
                </p>
                <TextField
                    v-model="change.reason"
                    class="min-w-48 flex-1"
                    label="Note, only you see it"
                    hide-label
                    placeholder="Note, only you see it (optional)"
                    maxlength="100"
                    :error="change.errors.reason"
                />
                <Button
                    type="button"
                    :disabled="change.processing"
                    @click="send('unavailable')"
                    >Not available</Button
                >
                <Button
                    type="button"
                    variant="outline"
                    :disabled="change.processing"
                    @click="send('booked')"
                    >Booked</Button
                >
                <Button
                    v-if="canOpen"
                    type="button"
                    variant="outline"
                    :disabled="change.processing"
                    @click="send('open')"
                    >Open again</Button
                >
                <Button type="button" variant="ghost" @click="clearChoice"
                    >Cancel</Button
                >
            </div>
            <FormErrors :keys="['form', 'slots']" />
        </form>

        <Modal
            v-model:open="isChangingHours"
            :title="hours.date ? longDate(hours.date) : ''"
            description="These hours replace your weekly slots on this day only."
        >
            <form class="grid gap-4" @submit.prevent="saveHours">
                <div class="grid grid-cols-2 gap-4">
                    <TextField
                        v-model="hours.start_time"
                        type="time"
                        label="From"
                        required
                        :error="hours.errors.start_time"
                    />
                    <TextField
                        v-model="hours.end_time"
                        type="time"
                        label="Until"
                        required
                        :error="hours.errors.end_time"
                    />
                </div>
                <p v-if="hours.errors.date" class="text-sm text-destructive">
                    {{ hours.errors.date }}
                </p>
                <Button
                    type="submit"
                    class="justify-self-end"
                    :disabled="hours.processing"
                    >Save this day</Button
                >
            </form>
        </Modal>
    </section>
</template>
