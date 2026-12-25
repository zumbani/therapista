<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import PageShell from '@/components/site/PageShell.vue';
import UpgradeNotice from '@/components/site/UpgradeNotice.vue';
import { Button } from '@/components/ui/button';
import { weekdays } from '@/lib/weekdays';

type Hour = {
    weekday: number;
    start_time: string;
    end_time: string;
    mode: string | null;
    practice_location_id: number | null;
};
const props = defineProps<{
    canUse: boolean;
    canUseGoogle: boolean;
    canUseInstant: boolean;
    canUseWaitingList: boolean;
    isSetUp: boolean;
    settings: {
        confirmation_mode: string;
        slot_interval_minutes: number;
        buffer_minutes: number;
        min_notice_hours: number;
        max_window_days: number;
        cancel_notice_hours: number;
        reschedule_notice_hours: number;
        cancellation_policy: string | null;
        online_instructions: string | null;
        closed_on_public_holidays: boolean;
        waiting_list_enabled: boolean;
    };
    hours: Hour[];
    exceptions: {
        id: number;
        label: string;
        is_closed: boolean;
        hours: string | null;
        reason: string | null;
    }[];
    blocks: { id: number; reason: string | null; label: string }[];
    locations: { id: number; name: string }[];
    holidays: { name: string; date: string }[];
    google: {
        configured: boolean;
        status: string | null;
        account: string | null;
        error: string | null;
        synced: string | null;
    };
}>();

const hours = useForm({ hours: props.hours.map((row) => ({ ...row })) });
const settings = useForm({ ...props.settings });
const dayOff = useForm({
    date: '',
    until: '' as string | null,
    is_closed: true,
    start_time: null as string | null,
    end_time: null as string | null,
    reason: '',
});
const block = useForm({ starts_at: '', ends_at: '', reason: '' });

const hourErrors = computed(() => [
    ...new Set(Object.values(hours.errors as Record<string, string>)),
]);
const onDay = (day: number) => hours.hours.filter((row) => row.weekday === day);

function addHours(day: number) {
    const last = onDay(day).at(-1);
    hours.hours.push({
        weekday: day,
        start_time: last ? last.end_time : '09:00',
        end_time: last && last.end_time >= '16:00' ? '20:00' : '17:00',
        mode: null,
        practice_location_id: null,
    });
}

function copyMonday() {
    const monday = onDay(1);
    hours.hours = [
        ...hours.hours.filter((row) => row.weekday === 1 || row.weekday > 5),
        ...[2, 3, 4, 5].flatMap((weekday) =>
            monday.map((row) => ({ ...row, weekday })),
        ),
    ];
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
const kindOf = (row: Hour) =>
    row.practice_location_id
        ? `in_person:${row.practice_location_id}`
        : (row.mode ?? 'any');

function setKind(row: Hour, value: unknown) {
    const [mode, location] = String(value).split(':');
    row.mode = mode === 'any' ? null : mode;
    row.practice_location_id = location ? Number(location) : null;
}

const saveHours = () =>
    hours.put('/practice/calendar/hours', { preserveScroll: true });
const saveSettings = () =>
    settings.put('/practice/calendar/settings', { preserveScroll: true });
const saveDayOff = () =>
    dayOff.post('/practice/calendar/exceptions', {
        preserveScroll: true,
        onSuccess: () => dayOff.reset(),
    });
const saveBlock = () =>
    block.post('/practice/calendar/blocks', {
        preserveScroll: true,
        onSuccess: () => block.reset(),
    });
</script>

<template>
    <PageShell
        title="Availability"
        description="Set the hours clients can book. We only offer times that suit the service, the consultation mode and the location. All times are South African time."
    >
        <UpgradeNotice
            v-if="!canUse"
            title="Open your calendar for bookings"
            text="Set your weekly hours, days off and booking rules, and clients see only times that really are open."
        />
        <div v-else class="grid gap-12">
            <section>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="display text-2xl">Weekly hours</h2>
                    <Button
                        v-if="onDay(1).length"
                        variant="outline"
                        size="sm"
                        @click="copyMonday"
                        >Copy Monday to all weekdays</Button
                    >
                </div>
                <form class="mt-4" @submit.prevent="saveHours">
                    <ul class="divide-y border-y">
                        <li
                            v-for="day in weekdays"
                            :key="day.value"
                            class="grid gap-3 py-4 sm:grid-cols-[8rem_1fr]"
                        >
                            <h3 class="pt-2 font-medium">{{ day.label }}</h3>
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
                                        class="min-w-52 flex-1 sm:max-w-72"
                                        :label="`${day.label} consultation`"
                                        hide-label
                                        :model-value="kindOf(row)"
                                        :options="kinds"
                                        @update:model-value="
                                            setKind(row, $event)
                                        "
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Remove ${day.label} ${row.start_time}`"
                                        @click="
                                            hours.hours.splice(
                                                hours.hours.indexOf(row),
                                                1,
                                            )
                                        "
                                        ><Trash2
                                    /></Button>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span
                                        v-if="!onDay(day.value).length"
                                        class="text-sm text-muted-foreground"
                                        >Closed</span
                                    >
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        :aria-label="`Add hours on ${day.label}`"
                                        @click="addHours(day.value)"
                                        ><Plus aria-hidden="true" />Add
                                        hours</Button
                                    >
                                </div>
                            </div>
                        </li>
                    </ul>
                    <p
                        v-for="error in hourErrors"
                        :key="error"
                        class="mt-3 text-sm text-destructive"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <Button
                        type="submit"
                        class="mt-5"
                        :disabled="hours.processing"
                        >Save hours</Button
                    >
                </form>
            </section>

            <section class="grid gap-10 lg:grid-cols-2">
                <div>
                    <h2 class="display text-2xl">Days off</h2>
                    <ul v-if="exceptions.length" class="mt-3 divide-y border-y">
                        <li
                            v-for="row in exceptions"
                            :key="row.id"
                            class="flex items-center justify-between gap-3 py-2.5 text-sm"
                        >
                            <span
                                ><span class="font-medium">{{ row.label }}</span
                                >,
                                {{
                                    row.is_closed
                                        ? 'closed'
                                        : `open ${row.hours}`
                                }}<template v-if="row.reason"
                                    >, {{ row.reason }}</template
                                ></span
                            >
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove ${row.label}`"
                                @click="
                                    router.delete(
                                        `/practice/calendar/exceptions/${row.id}`,
                                        { preserveScroll: true },
                                    )
                                "
                                ><Trash2
                            /></Button>
                        </li>
                    </ul>
                    <form
                        class="mt-4 grid gap-4 sm:grid-cols-2"
                        @submit.prevent="saveDayOff"
                    >
                        <TextField
                            v-model="dayOff.date"
                            type="date"
                            label="First day"
                            required
                            :error="dayOff.errors.date"
                        />
                        <TextField
                            v-model="dayOff.until"
                            type="date"
                            label="Last day"
                            optional
                            :error="dayOff.errors.until"
                        />
                        <CheckField
                            class="sm:col-span-2"
                            label="Open at different hours instead of closed"
                            :model-value="!dayOff.is_closed"
                            @update:model-value="
                                dayOff.is_closed = !$event;
                                dayOff.start_time = $event ? '09:00' : null;
                                dayOff.end_time = $event ? '13:00' : null;
                            "
                        />
                        <template v-if="!dayOff.is_closed">
                            <TextField
                                v-model="dayOff.start_time"
                                type="time"
                                label="From"
                                :error="dayOff.errors.start_time"
                            />
                            <TextField
                                v-model="dayOff.end_time"
                                type="time"
                                label="Until"
                                :error="dayOff.errors.end_time"
                            />
                        </template>
                        <TextField
                            v-model="dayOff.reason"
                            class="sm:col-span-2"
                            label="Note to yourself"
                            optional
                            :error="dayOff.errors.reason"
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            class="justify-self-start"
                            :disabled="dayOff.processing || !dayOff.date"
                            >Add</Button
                        >
                    </form>
                </div>
                <div>
                    <h2 class="display text-2xl">Blocked times</h2>
                    <ul v-if="blocks.length" class="mt-3 divide-y border-y">
                        <li
                            v-for="row in blocks"
                            :key="row.id"
                            class="flex items-center justify-between gap-3 py-2.5 text-sm"
                        >
                            <span
                                >{{ row.label
                                }}<template v-if="row.reason"
                                    >, {{ row.reason }}</template
                                ></span
                            >
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove ${row.label}`"
                                @click="
                                    router.delete(
                                        `/practice/calendar/blocks/${row.id}`,
                                        { preserveScroll: true },
                                    )
                                "
                                ><Trash2
                            /></Button>
                        </li>
                    </ul>
                    <form
                        class="mt-4 grid gap-4 sm:grid-cols-2"
                        @submit.prevent="saveBlock"
                    >
                        <TextField
                            v-model="block.starts_at"
                            type="datetime-local"
                            label="From"
                            required
                            :error="block.errors.starts_at"
                        />
                        <TextField
                            v-model="block.ends_at"
                            type="datetime-local"
                            label="Until"
                            required
                            :error="block.errors.ends_at"
                        />
                        <TextField
                            v-model="block.reason"
                            class="sm:col-span-2"
                            label="Note to yourself"
                            optional
                            :error="block.errors.reason"
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            class="justify-self-start"
                            :disabled="block.processing || !block.starts_at"
                            >Block this time</Button
                        >
                    </form>
                </div>
            </section>

            <form class="grid gap-6" @submit.prevent="saveSettings">
                <h2 class="display text-2xl">Booking rules</h2>
                <ChoiceCards
                    v-model="settings.confirmation_mode"
                    legend="When someone books"
                    :options="[
                        {
                            value: 'approval',
                            label: 'I approve each request',
                            description: 'The time is held until you answer.',
                        },
                        {
                            value: 'instant',
                            label: 'Confirm at once',
                            description:
                                'Bookings go straight into your calendar.',
                            disabled: !canUseInstant,
                        },
                    ]"
                    :error="settings.errors.confirmation_mode"
                />
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <SelectField
                        v-model="settings.slot_interval_minutes"
                        label="Offer a start time every"
                        :options="
                            [15, 20, 30, 45, 60].map((value) => ({
                                value,
                                label: `${value} minutes`,
                            }))
                        "
                        :error="settings.errors.slot_interval_minutes"
                    />
                    <TextField
                        v-model="settings.buffer_minutes"
                        type="number"
                        min="0"
                        label="Break after each session, in minutes"
                        :error="settings.errors.buffer_minutes"
                    />
                    <TextField
                        v-model="settings.min_notice_hours"
                        type="number"
                        min="0"
                        label="Notice you need, in hours"
                        :error="settings.errors.min_notice_hours"
                    />
                    <TextField
                        v-model="settings.max_window_days"
                        type="number"
                        min="1"
                        label="Clients can book ahead, in days"
                        :error="settings.errors.max_window_days"
                    />
                    <TextField
                        v-model="settings.cancel_notice_hours"
                        type="number"
                        min="0"
                        label="Notice to cancel, in hours"
                        :error="settings.errors.cancel_notice_hours"
                    />
                    <TextField
                        v-model="settings.reschedule_notice_hours"
                        type="number"
                        min="0"
                        label="Notice to move, in hours"
                        :error="settings.errors.reschedule_notice_hours"
                    />
                </div>
                <div class="grid gap-5 lg:grid-cols-2">
                    <AreaField
                        v-model="settings.cancellation_policy"
                        label="Cancellation policy"
                        optional
                        hint="Clients see this before they book."
                        :rows="3"
                        :maxlength="1500"
                        :error="settings.errors.cancellation_policy"
                    />
                    <AreaField
                        v-model="settings.online_instructions"
                        label="How to join an online session"
                        optional
                        hint="Sent once an online booking is confirmed. Therapista does not host the call."
                        :rows="3"
                        :maxlength="1500"
                        :error="settings.errors.online_instructions"
                    />
                </div>
                <div class="grid gap-3">
                    <CheckField
                        v-model="settings.closed_on_public_holidays"
                        :hint="
                            holidays.length
                                ? `Next: ${holidays[0].name}, ${holidays[0].date}.`
                                : undefined
                        "
                        label="Closed on South African public holidays"
                    />
                    <CheckField
                        v-if="canUseWaitingList"
                        v-model="settings.waiting_list_enabled"
                        label="Let people join a waiting list from my profile"
                    />
                </div>
                <Button
                    type="submit"
                    class="justify-self-start"
                    :disabled="settings.processing"
                    >Save rules</Button
                >
            </form>

            <section
                v-if="canUseGoogle && google.configured"
                class="panel max-w-2xl"
            >
                <h2 class="display text-2xl">Google Calendar</h2>
                <template v-if="google.status">
                    <p class="mt-2">
                        Connected{{
                            google.account ? ` to ${google.account}` : ''
                        }}.
                        <template v-if="google.synced"
                            >Last updated {{ google.synced }}.</template
                        >
                    </p>
                    <p
                        v-if="google.error"
                        class="mt-2 rounded-lg bg-warn-soft p-3 text-sm"
                    >
                        The last update failed: {{ google.error }} Connecting
                        again usually fixes this.
                    </p>
                    <div class="mt-4 flex gap-3">
                        <Button
                            v-if="google.error"
                            @click="router.post('/practice/calendar/google')"
                            >Connect again</Button
                        >
                        <ConfirmButton
                            title="Disconnect Google Calendar?"
                            description="Busy times from Google will no longer block bookings."
                            confirm="Disconnect"
                            method="delete"
                            url="/practice/calendar/google"
                            >Disconnect</ConfirmButton
                        >
                    </div>
                </template>
                <template v-else>
                    <p class="mt-2 leading-relaxed text-muted-foreground">
                        Appointments appear in your Google Calendar, and times
                        that are busy there are not offered to clients. Client
                        names and reasons are left out of the calendar.
                    </p>
                    <Button
                        class="mt-4"
                        @click="router.post('/practice/calendar/google')"
                        >Connect Google Calendar</Button
                    >
                </template>
            </section>
        </div>
    </PageShell>
</template>
