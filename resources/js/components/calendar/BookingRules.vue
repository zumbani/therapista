<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import { Button } from '@/components/ui/button';
import { shortDate } from '@/lib/dates';
import type { CalendarSettings, GoogleStatus, Holiday } from '@/types/calendar';

const props = defineProps<{
    settings: CalendarSettings;
    holidays: Holiday[];
    google: GoogleStatus;
    canUseGoogle: boolean;
    canUseInstant: boolean;
    canUseWaitingList: boolean;
}>();
const settings = useForm({ ...props.settings });
const saveSettings = () =>
    settings.put('/practice/calendar/settings', { preserveScroll: true });
</script>

<template>
    <div class="grid gap-6">
        <form class="panel grid gap-6" @submit.prevent="saveSettings">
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
                        description: 'Bookings go straight into your calendar.',
                        disabled: !canUseInstant,
                    },
                ]"
                :error="settings.errors.confirmation_mode"
            />
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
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
                            ? `Next: ${holidays[0].name}, ${shortDate(holidays[0].date)}.`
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
                    The last update failed: {{ google.error }} Connecting again
                    usually fixes this.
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
                    Appointments appear in your Google Calendar, and times that
                    are busy there are not offered to clients. Client names and
                    reasons are left out of the calendar.
                </p>
                <Button
                    class="mt-4"
                    @click="router.post('/practice/calendar/google')"
                    >Connect Google Calendar</Button
                >
            </template>
        </section>
    </div>
</template>
