<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Copy, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { weekdays } from '@/lib/weekdays';
import type { CalendarSettings, Session, WorkingHour } from '@/types/calendar';

/** The weekly pattern: how long a slot is, and when each day's slots run. */
const props = defineProps<{
    hours: WorkingHour[];
    settings: CalendarSettings;
    locations: { id: number; name: string }[];
    sessions: Session[];
}>();
const emit = defineEmits<{ saved: [] }>();

const form = useForm({
    slot_interval_minutes: props.settings.slot_interval_minutes,
    buffer_minutes: props.settings.buffer_minutes,
    hours: props.hours.map((row) => ({ ...row })),
});
const onDay = (day: number) => form.hours.filter((row) => row.weekday === day);

const lengths = [30, 45, 50, 60, 90, 120];
const isOther = ref(!lengths.includes(form.slot_interval_minutes));
const lengthOf = (minutes: number) => {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return [
        hours ? `${hours} ${hours === 1 ? 'hour' : 'hours'}` : '',
        rest || !hours ? `${rest} minutes` : '',
    ]
        .filter(Boolean)
        .join(' ');
};
const lengthChoice = computed({
    get: () => (isOther.value ? 'other' : form.slot_interval_minutes),
    set: (value: string | number | null) => {
        isOther.value = value === 'other';

        if (!isOther.value) {
            form.slot_interval_minutes = Number(value);
        }
    },
});

const length = computed(() => Number(form.slot_interval_minutes) || 0);
const gap = computed(() => Number(form.buffer_minutes) || 0);
const toMinutes = (time: string) =>
    Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
const toTime = (minutes: number) =>
    `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

/** The same rule as the server: a shorter last slot counts if a session fits in it. */
const shortest = computed(() =>
    Math.min(length.value, ...props.sessions.map((item) => item.minutes)),
);

function slotsOn(day: number): string[] {
    if (length.value < 5) {
        return [];
    }

    return onDay(day)
        .filter((row) => row.start_time && row.end_time)
        .flatMap((row) => {
            const starts: string[] = [];
            const end = toMinutes(row.end_time);

            for (
                let start = toMinutes(row.start_time);
                start + shortest.value <= end;
                start += length.value + gap.value
            ) {
                starts.push(toTime(start));
            }

            return starts;
        })
        .sort();
}

/** Sessions that do not fit in one slot take the next ones too, which is worth knowing. */
const longSessions = computed(() =>
    length.value < 5
        ? []
        : props.sessions
              .filter((item) => item.minutes > length.value)
              .map((item) => ({
                  ...item,
                  slots: Math.ceil(
                      (item.minutes + gap.value) / (length.value + gap.value),
                  ),
              })),
);

function addHours(day: number) {
    const last = onDay(day).at(-1);
    const start = last ? Math.min(toMinutes(last.end_time) + 60, 1380) : 540;
    form.hours.push({
        weekday: day,
        start_time: toTime(start),
        end_time: toTime(last ? Math.min(start + 180, 1439) : 1020),
        mode: null,
        practice_location_id: null,
    });
}

function copyTo(day: number, days: number[]) {
    const source = onDay(day);
    form.hours = [
        ...form.hours.filter(
            (row) => row.weekday === day || !days.includes(row.weekday),
        ),
        ...days
            .filter((weekday) => weekday !== day)
            .flatMap((weekday) => source.map((row) => ({ ...row, weekday }))),
    ];
}

function useUsualWeek() {
    form.hours = [1, 2, 3, 4, 5].flatMap((weekday) =>
        [
            ['09:00', '13:00'],
            ['14:00', '17:00'],
        ].map(([start_time, end_time]) => ({
            weekday,
            start_time,
            end_time,
            mode: null,
            practice_location_id: null,
        })),
    );
}

const kinds = computed(() => [
    { value: 'any', label: 'Online or face-to-face' },
    { value: 'online', label: 'Online only' },
    ...(props.locations.length > 1
        ? props.locations.map((item) => ({
              value: `in_person:${item.id}`,
              label: `Only at ${item.name}`,
          }))
        : [{ value: 'in_person', label: 'Face-to-face only' }]),
]);
const kindOf = (row: WorkingHour) =>
    row.practice_location_id
        ? `in_person:${row.practice_location_id}`
        : (row.mode ?? 'any');

function setKind(row: WorkingHour, value: unknown) {
    const [mode, location] = String(value).split(':');
    row.mode = mode === 'any' ? null : mode;
    row.practice_location_id = location ? Number(location) : null;
}

const errors = computed(() => [
    ...new Set(
        Object.entries(form.errors as Record<string, string>)
            .filter(([key]) => key.startsWith('hours'))
            .map(([, message]) => message),
    ),
]);
const save = () =>
    form.put('/practice/calendar/hours', {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults();
            emit('saved');
        },
    });
</script>

<template>
    <form class="grid gap-6" @submit.prevent="save">
        <section class="panel">
            <h2 class="display text-2xl">Slot length</h2>
            <div class="mt-4 grid items-start gap-5 sm:grid-cols-3">
                <SelectField
                    v-model="lengthChoice"
                    label="Each slot is"
                    :options="[
                        ...lengths.map((value) => ({
                            value,
                            label: lengthOf(value),
                        })),
                        { value: 'other', label: 'Another length' },
                    ]"
                    :error="
                        isOther ? undefined : form.errors.slot_interval_minutes
                    "
                />
                <TextField
                    v-if="isOther"
                    v-model="form.slot_interval_minutes"
                    type="number"
                    min="5"
                    max="480"
                    label="Length in minutes"
                    required
                    :error="form.errors.slot_interval_minutes"
                />
                <TextField
                    v-model="form.buffer_minutes"
                    type="number"
                    min="0"
                    max="240"
                    label="Break between slots, in minutes"
                    required
                    :error="form.errors.buffer_minutes"
                />
            </div>
            <ul
                v-if="longSessions.length"
                class="mt-4 grid gap-1 rounded-lg bg-warn-soft p-3 text-sm"
            >
                <li v-for="item in longSessions" :key="item.name + item.mode">
                    {{ item.name }}, {{ item.mode.toLowerCase() }}, is
                    {{ lengthOf(item.minutes) }} long, so one booking takes
                    {{ item.slots }} slots in a row.
                </li>
            </ul>
        </section>

        <section class="panel">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="display text-2xl">Weekly slots</h2>
                <Button
                    v-if="!form.hours.length"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="useUsualWeek"
                    >Start with Monday to Friday, 9 to 5</Button
                >
            </div>
            <ul class="mt-4 divide-y border-y">
                <li
                    v-for="day in weekdays"
                    :key="day.value"
                    class="grid gap-3 py-4 sm:grid-cols-[11rem_1fr]"
                >
                    <div>
                        <h3 class="font-medium sm:pt-2">{{ day.label }}</h3>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="!onDay(day.value).length"
                                >Not working</template
                            >
                            <template v-else-if="slotsOn(day.value).length"
                                >{{ slotsOn(day.value).length }}
                                {{
                                    slotsOn(day.value).length === 1
                                        ? 'slot'
                                        : 'slots'
                                }}, starting {{ slotsOn(day.value)[0]
                                }}<template v-if="slotsOn(day.value).length > 1"
                                    >, last at
                                    {{ slotsOn(day.value).at(-1) }}</template
                                ></template
                            >
                            <template v-else>Too short for one slot</template>
                        </p>
                    </div>
                    <div class="grid gap-3">
                        <div
                            v-for="(row, index) in onDay(day.value)"
                            :key="index"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <TextField
                                v-model="row.start_time"
                                type="time"
                                :label="`${day.label} from`"
                                hide-label
                                class="w-32"
                            />
                            <span class="text-sm">to</span>
                            <TextField
                                v-model="row.end_time"
                                type="time"
                                :label="`${day.label} until`"
                                hide-label
                                class="w-32"
                            />
                            <SelectField
                                class="min-w-48 flex-1 sm:max-w-72"
                                :label="`${day.label} consultation`"
                                hide-label
                                :model-value="kindOf(row)"
                                :options="kinds"
                                @update:model-value="setKind(row, $event)"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove ${day.label} ${row.start_time}`"
                                @click="
                                    form.hours.splice(
                                        form.hours.indexOf(row),
                                        1,
                                    )
                                "
                                ><Trash2
                            /></Button>
                        </div>
                        <div class="flex flex-wrap items-center gap-1">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                :aria-label="`Add hours on ${day.label}`"
                                @click="addHours(day.value)"
                                ><Plus aria-hidden="true" />{{
                                    onDay(day.value).length
                                        ? 'Add more hours'
                                        : 'Work on this day'
                                }}</Button
                            >
                            <DropdownMenu v-if="onDay(day.value).length">
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        :aria-label="`Copy ${day.label} to other days`"
                                        ><Copy aria-hidden="true" />Copy</Button
                                    >
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="start">
                                    <DropdownMenuItem
                                        @select="
                                            copyTo(day.value, [1, 2, 3, 4, 5])
                                        "
                                        >To Monday to Friday</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        @select="
                                            copyTo(
                                                day.value,
                                                [1, 2, 3, 4, 5, 6, 7],
                                            )
                                        "
                                        >To every day</DropdownMenuItem
                                    >
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </div>
                </li>
            </ul>
            <p class="mt-3 text-sm text-muted-foreground">
                For lunch, end the morning and add more hours for the afternoon.
                Each service is only offered online or face-to-face as you set
                it up under
                <a href="/practice/setup/services" class="link">services</a>.
            </p>
            <p
                v-for="error in errors"
                :key="error"
                class="mt-3 text-sm text-destructive"
                role="alert"
            >
                {{ error }}
            </p>
        </section>

        <div class="flex flex-wrap items-center gap-4">
            <Button type="submit" :disabled="form.processing"
                >Save slots</Button
            >
            <p class="text-sm text-muted-foreground">
                {{
                    form.isDirty
                        ? 'You have changes that are not saved.'
                        : 'Appointments you already have stay as they are.'
                }}
            </p>
        </div>
    </form>
</template>
