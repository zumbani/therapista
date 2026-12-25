<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import Combobox from '@/components/form/Combobox.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import Modal from '@/components/site/Modal.vue';
import { Button } from '@/components/ui/button';
import SetupFrame from '@/layouts/SetupFrame.vue';
import { weekdays } from '@/lib/weekdays';
import type { Setup } from '@/types';

type Online = {
    fee: number | string | null;
    duration_minutes: number | string;
    video: boolean;
    telephone: boolean;
    other: boolean;
};
type InPerson = {
    fee: number | string | null;
    duration_minutes: number | string;
    locations: number[];
};
type Period = {
    weekday: number;
    start_time: string;
    end_time: string;
    mode: string | null;
};
type ServiceData = {
    name: string;
    description: string | null;
    accepts_medical_aid: boolean;
    accepts_new_clients: boolean;
    is_bookable: boolean;
    is_active: boolean;
    buffer_minutes: number | null;
    min_notice_hours: number | null;
    max_window_days: number | null;
    populations: number[];
    online: Online | null;
    in_person: InPerson | null;
    availability: Period[];
};
type Row = ServiceData & { id: number };

const props = defineProps<{
    setup: Setup;
    services: Row[];
    limit: number | null;
    locations: { id: number; name: string; area: string }[];
    populations: {
        id: number;
        name: string;
        kind: string;
        age_range: string | null;
    }[];
    canUseBooking: boolean;
}>();

const blank = (): ServiceData => ({
    name: '',
    description: '',
    accepts_medical_aid: false,
    accepts_new_clients: true,
    is_bookable: props.canUseBooking,
    is_active: true,
    buffer_minutes: null,
    min_notice_hours: null,
    max_window_days: null,
    populations: [],
    online: null,
    in_person: null,
    availability: [],
});
const form = useForm(blank());
const editing = ref<Row | null>(null);
const isOpen = ref(false);
const isFull = computed(
    () =>
        props.limit !== null &&
        props.services.filter((item) => item.is_active).length >= props.limit,
);
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);
const firstError = (prefix: string) =>
    Object.entries(errors.value).find(([key]) => key.startsWith(prefix))?.[1];

function open(row: Row | null) {
    editing.value = row;
    form.clearErrors();
    // A copy, so closing the window without saving leaves the list as it was.
    Object.assign(
        form,
        row
            ? (({ id: _, ...rest }) => rest)(JSON.parse(JSON.stringify(row)))
            : blank(),
    );
    isOpen.value = true;
}

const setOnline = (isOn?: boolean) =>
    (form.online = isOn
        ? {
              fee: form.in_person?.fee ?? null,
              duration_minutes: form.in_person?.duration_minutes ?? 60,
              video: true,
              telephone: false,
              other: false,
          }
        : null);
const setInPerson = (isOn?: boolean) =>
    (form.in_person = isOn
        ? {
              fee: form.online?.fee ?? null,
              duration_minutes: form.online?.duration_minutes ?? 60,
              locations: props.locations.map((item) => item.id),
          }
        : null);

function toggleLocation(id: number, isOn?: boolean) {
    if (form.in_person) {
        form.in_person.locations = isOn
            ? [...form.in_person.locations, id]
            : form.in_person.locations.filter((item) => item !== id);
    }
}

const save = () =>
    form.post(
        `/practice/setup/services${editing.value ? `/${editing.value.id}` : ''}`,
        { preserveScroll: true, onSuccess: () => (isOpen.value = false) },
    );
</script>

<template>
    <SetupFrame
        :setup="setup"
        step="services"
        title="Services and fees"
        description="For each service, set how you offer it. A service can be online, face-to-face or both, each with its own fee and length."
    >
        <ul v-if="services.length" class="divide-y border-y">
            <li
                v-for="row in services"
                :key="row.id"
                class="flex flex-wrap items-start justify-between gap-4 py-4"
            >
                <div>
                    <p class="font-medium">
                        {{ row.name }}
                        <span
                            v-if="!row.is_active"
                            class="ml-1 text-sm font-normal text-warn"
                            >Hidden</span
                        >
                    </p>
                    <p v-if="row.online" class="text-sm text-muted-foreground">
                        Online: R{{ row.online.fee }} for
                        {{ row.online.duration_minutes }} minutes
                    </p>
                    <p
                        v-if="row.in_person"
                        class="text-sm text-muted-foreground"
                    >
                        Face-to-face: R{{ row.in_person.fee }} for
                        {{ row.in_person.duration_minutes }} minutes at
                        {{
                            locations
                                .filter((item) =>
                                    row.in_person?.locations.includes(item.id),
                                )
                                .map((item) => item.name)
                                .join(', ')
                        }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            row.accepts_medical_aid
                                ? 'Medical aid accepted'
                                : 'Private payment only'
                        }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button variant="outline" size="sm" @click="open(row)"
                        >Edit</Button
                    >
                    <ConfirmButton
                        size="sm"
                        variant="ghost"
                        title="Remove this service?"
                        :description="`${row.name} will no longer show on your profile. Appointments already booked stay as they are.`"
                        confirm="Remove"
                        method="delete"
                        :url="`/practice/setup/services/${row.id}`"
                        >Remove</ConfirmButton
                    >
                </div>
            </li>
        </ul>
        <div class="mt-5 flex flex-wrap items-center gap-4">
            <Button
                :variant="services.length ? 'outline' : 'default'"
                :disabled="isFull"
                @click="open(null)"
                ><Plus aria-hidden="true" />Add service</Button
            >
            <p v-if="isFull" class="text-sm text-muted-foreground">
                Your package includes {{ limit }} services. Premium allows more.
            </p>
        </div>

        <Modal
            v-model:open="isOpen"
            wide
            :title="editing ? 'Edit service' : 'Add service'"
        >
            <form class="grid gap-6" @submit.prevent="save">
                <TextField
                    v-model="form.name"
                    label="Name"
                    placeholder="Individual therapy"
                    required
                    :error="form.errors.name"
                />
                <AreaField
                    v-model="form.description"
                    label="Description"
                    optional
                    :rows="3"
                    :maxlength="1500"
                    :error="form.errors.description"
                />

                <section class="rounded-xl border p-4">
                    <CheckField
                        :model-value="form.online !== null"
                        @update:model-value="setOnline"
                        ><span class="font-medium"
                            >Offer this online</span
                        ></CheckField
                    >
                    <div v-if="form.online" class="mt-4 grid gap-4 sm:pl-8">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <TextField
                                v-model="form.online.fee"
                                label="Fee"
                                prefix="R"
                                type="number"
                                min="0"
                                step="1"
                                required
                                :error="errors['online.fee']"
                            />
                            <TextField
                                v-model="form.online.duration_minutes"
                                label="Length in minutes"
                                type="number"
                                min="10"
                                step="5"
                                required
                                :error="errors['online.duration_minutes']"
                            />
                        </div>
                        <div class="flex flex-wrap gap-x-6 gap-y-3">
                            <CheckField
                                v-model="form.online.video"
                                label="Video call"
                            />
                            <CheckField
                                v-model="form.online.telephone"
                                label="Telephone call"
                            />
                            <CheckField
                                v-model="form.online.other"
                                label="Another way"
                            />
                        </div>
                        <p
                            v-if="errors['online.video']"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ errors['online.video'] }}
                        </p>
                    </div>
                </section>

                <section class="rounded-xl border p-4">
                    <CheckField
                        :model-value="form.in_person !== null"
                        :disabled="!locations.length"
                        @update:model-value="setInPerson"
                        ><span class="font-medium"
                            >Offer this face-to-face</span
                        ></CheckField
                    >
                    <p
                        v-if="!locations.length"
                        class="mt-1 pl-8 text-sm text-muted-foreground"
                    >
                        <Link href="/practice/setup/locations" class="link"
                            >Add a practice location</Link
                        >
                        first.
                    </p>
                    <div v-if="form.in_person" class="mt-4 grid gap-4 sm:pl-8">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <TextField
                                v-model="form.in_person.fee"
                                label="Fee"
                                prefix="R"
                                type="number"
                                min="0"
                                step="1"
                                required
                                :error="errors['in_person.fee']"
                            />
                            <TextField
                                v-model="form.in_person.duration_minutes"
                                label="Length in minutes"
                                type="number"
                                min="10"
                                step="5"
                                required
                                :error="errors['in_person.duration_minutes']"
                            />
                        </div>
                        <fieldset class="grid gap-3">
                            <legend class="mb-2 text-sm font-medium">
                                Offered at
                            </legend>
                            <CheckField
                                v-for="item in locations"
                                :key="item.id"
                                :label="`${item.name}, ${item.area}`"
                                :model-value="
                                    form.in_person.locations.includes(item.id)
                                "
                                @update:model-value="
                                    toggleLocation(item.id, $event)
                                "
                            />
                        </fieldset>
                        <p
                            v-if="errors['in_person.locations']"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ errors['in_person.locations'] }}
                        </p>
                    </div>
                </section>
                <p
                    v-if="errors.modes"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    {{ errors.modes }}
                </p>

                <Combobox
                    v-model="form.populations"
                    multiple
                    optional
                    label="Who is it for?"
                    :options="
                        populations.map((item) => ({
                            value: item.id,
                            label: item.age_range
                                ? `${item.name} (${item.age_range})`
                                : item.name,
                        }))
                    "
                    placeholder="Everyone you work with"
                />
                <div class="grid gap-3 sm:grid-cols-2">
                    <CheckField
                        v-model="form.accepts_medical_aid"
                        label="Medical aid accepted for this service"
                    />
                    <CheckField
                        v-model="form.accepts_new_clients"
                        label="Open to new clients"
                    />
                    <CheckField
                        v-model="form.is_active"
                        label="Show on my profile"
                    />
                    <CheckField
                        v-if="canUseBooking"
                        v-model="form.is_bookable"
                        label="Clients can book it online"
                    />
                </div>

                <details
                    v-if="canUseBooking && form.is_bookable"
                    class="rounded-xl border p-4"
                    :open="form.availability.length > 0"
                >
                    <summary class="cursor-pointer font-medium">
                        Different booking rules for this service
                    </summary>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Leave these empty to use the rules on your availability
                        page.
                    </p>
                    <div class="mt-4 grid gap-4 sm:grid-cols-3">
                        <TextField
                            v-model="form.buffer_minutes"
                            label="Break after, in minutes"
                            type="number"
                            min="0"
                            :error="form.errors.buffer_minutes"
                        />
                        <TextField
                            v-model="form.min_notice_hours"
                            label="Notice needed, in hours"
                            type="number"
                            min="0"
                            :error="form.errors.min_notice_hours"
                        />
                        <TextField
                            v-model="form.max_window_days"
                            label="Book ahead, in days"
                            type="number"
                            min="1"
                            :error="form.errors.max_window_days"
                        />
                    </div>
                    <p class="mt-5 text-sm font-medium">
                        Only offer it at these times
                    </p>
                    <div
                        v-for="(period, index) in form.availability"
                        :key="index"
                        class="mt-3 grid grid-cols-2 gap-3 border-b pb-3 sm:grid-cols-[1.2fr_1fr_1fr_1.2fr_auto] sm:items-end sm:border-0 sm:pb-0"
                    >
                        <SelectField
                            v-model="period.weekday"
                            label="Day"
                            :options="weekdays"
                        />
                        <SelectField
                            v-model="period.mode"
                            label="Consultation"
                            placeholder="Either"
                            :options="[
                                { value: 'online', label: 'Online' },
                                { value: 'in_person', label: 'Face-to-face' },
                            ]"
                        />
                        <TextField
                            v-model="period.start_time"
                            label="From"
                            type="time"
                        />
                        <TextField
                            v-model="period.end_time"
                            label="Until"
                            type="time"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Remove this time"
                            @click="form.availability.splice(index, 1)"
                            ><Trash2
                        /></Button>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="mt-3"
                        @click="
                            form.availability.push({
                                weekday: 1,
                                start_time: '09:00',
                                end_time: '12:00',
                                mode: null,
                            })
                        "
                        ><Plus aria-hidden="true" />Add time</Button
                    >
                    <p
                        v-if="firstError('availability')"
                        class="mt-2 text-sm text-destructive"
                        role="alert"
                    >
                        Check the times. Each one must end after it starts.
                    </p>
                </details>
                <Button type="submit" :disabled="form.processing"
                    >Save service</Button
                >
            </form>
        </Modal>
    </SetupFrame>
</template>
