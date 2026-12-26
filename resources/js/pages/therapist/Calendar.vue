<script setup lang="ts">
import { ref } from 'vue';
import BookingRules from '@/components/calendar/BookingRules.vue';
import DaysOff from '@/components/calendar/DaysOff.vue';
import WeeklySlots from '@/components/calendar/WeeklySlots.vue';
import WeekSlots from '@/components/calendar/WeekSlots.vue';
import PageShell from '@/components/site/PageShell.vue';
import UpgradeNotice from '@/components/site/UpgradeNotice.vue';
import type {
    CalendarSettings,
    CalendarWeek,
    DayChange,
    GoogleStatus,
    Holiday,
    Session,
    WorkingHour,
} from '@/types/calendar';

const props = defineProps<{
    canUse: boolean;
    canUseGoogle: boolean;
    canUseInstant: boolean;
    canUseWaitingList: boolean;
    settings: CalendarSettings;
    week: CalendarWeek;
    hours: WorkingHour[];
    exceptions: DayChange[];
    booked: Record<string, number>;
    sessions: Session[];
    locations: { id: number; name: string }[];
    holidays: Holiday[];
    google: GoogleStatus;
}>();

const tabs = [
    { key: 'calendar', label: 'Calendar' },
    { key: 'slots', label: 'Weekly slots' },
    { key: 'days', label: 'Days off' },
    { key: 'rules', label: 'Booking rules' },
] as const;
const tab = ref<(typeof tabs)[number]['key']>(
    props.hours.length ? 'calendar' : 'slots',
);
</script>

<template>
    <PageShell
        title="Calendar"
        description="Set up your slots, and block the times and days you cannot see clients. All times are South African time."
    >
        <UpgradeNotice
            v-if="!canUse"
            title="Open your calendar for bookings"
            text="Set up your slots, days off and booking rules, and clients see only times that really are open."
        />
        <template v-else>
            <div
                class="mb-8 flex gap-1 overflow-x-auto border-b"
                role="group"
                aria-label="Part of the calendar"
            >
                <button
                    v-for="item in tabs"
                    :key="item.key"
                    type="button"
                    class="-mb-px shrink-0 cursor-pointer border-b-2 px-3 py-2.5 text-sm font-medium"
                    :class="
                        tab === item.key
                            ? 'border-primary text-primary'
                            : 'border-transparent text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="tab === item.key"
                    @click="tab = item.key"
                >
                    {{ item.label }}
                </button>
            </div>
            <!-- Kept in place while hidden, so that switching never loses unsaved changes. -->
            <WeekSlots
                v-show="tab === 'calendar'"
                :week="week"
                :has-hours="hours.length > 0"
                @set-up="tab = 'slots'"
            />
            <WeeklySlots
                v-show="tab === 'slots'"
                :hours="hours"
                :settings="settings"
                :locations="locations"
                :sessions="sessions"
                @saved="tab = 'calendar'"
            />
            <DaysOff
                v-show="tab === 'days'"
                :today="week.today"
                :hours="hours"
                :changes="exceptions"
                :holidays="holidays"
                :closed-on-holidays="settings.closed_on_public_holidays"
                :booked="booked"
            />
            <BookingRules
                v-show="tab === 'rules'"
                :settings="settings"
                :holidays="holidays"
                :google="google"
                :can-use-google="canUseGoogle"
                :can-use-instant="canUseInstant"
                :can-use-waiting-list="canUseWaitingList"
            />
        </template>
    </PageShell>
</template>
