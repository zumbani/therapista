<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import LocationField from '@/components/marketplace/LocationField.vue';
import type { Place } from '@/components/marketplace/LocationField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import Modal from '@/components/site/Modal.vue';
import { Button } from '@/components/ui/button';
import SetupFrame from '@/layouts/SetupFrame.vue';
import type { Option, Setup } from '@/types';

type Row = {
    id: number;
    name: string;
    premises_type: string;
    province_id: number;
    city_id: number;
    suburb_id: number | null;
    street_address: string;
    building: string | null;
    floor_suite: string | null;
    postal_code: string | null;
    telephone: string | null;
    hide_address: boolean;
    has_parking: boolean;
    wheelchair_accessible: boolean;
    near_public_transport: boolean;
    accessibility_notes: string | null;
    directions: string | null;
    is_primary: boolean;
    is_active: boolean;
    area: string;
    premises: string;
};
const props = defineProps<{
    setup: Setup;
    locations: Row[];
    limit: number | null;
    premisesTypes: Option[];
    provinces: { id: number; name: string }[];
}>();

const empty = {
    name: '',
    premises_type: '' as string | null,
    province_id: null as number | null,
    city_id: null as number | null,
    suburb_id: null as number | null,
    street_address: '',
    building: '' as string | null,
    floor_suite: '' as string | null,
    postal_code: '' as string | null,
    telephone: '' as string | null,
    hide_address: false,
    has_parking: false,
    wheelchair_accessible: false,
    near_public_transport: false,
    accessibility_notes: '' as string | null,
    directions: '' as string | null,
    is_primary: false,
    is_active: true,
};
const form = useForm({ ...empty });
const editing = ref<Row | null>(null);
const isOpen = ref(false);
const active = computed(
    () => props.locations.filter((item) => item.is_active).length,
);
const isFull = computed(
    () => props.limit !== null && active.value >= props.limit,
);

function open(row: Row | null) {
    editing.value = row;
    form.clearErrors();
    Object.assign(
        form,
        row
            ? Object.fromEntries(
                  Object.keys(empty).map((key) => [key, row[key as keyof Row]]),
              )
            : { ...empty, premises_type: props.premisesTypes[0]?.value },
    );
    isOpen.value = true;
}

function setPlace(place: Place | null) {
    form.province_id = place?.ids.province_id ?? null;
    form.city_id = place?.ids.city_id ?? null;
    form.suburb_id = place?.ids.suburb_id ?? null;
}

const save = () =>
    form.post(
        `/practice/setup/locations${editing.value ? `/${editing.value.id}` : ''}`,
        { preserveScroll: true, onSuccess: () => (isOpen.value = false) },
    );
</script>

<template>
    <SetupFrame
        :setup="setup"
        step="locations"
        title="Practice locations"
        description="Add every place where you see clients. If you only work online, skip this step."
        :error-keys="['location']"
    >
        <ul v-if="locations.length" class="divide-y border-y">
            <li
                v-for="row in locations"
                :key="row.id"
                class="flex flex-wrap items-start justify-between gap-4 py-4"
            >
                <div>
                    <p class="font-medium">
                        {{ row.name }}
                        <span
                            v-if="row.is_primary && locations.length > 1"
                            class="ml-1 text-sm font-normal text-muted-foreground"
                            >Main location</span
                        >
                        <span
                            v-if="!row.is_active"
                            class="ml-1 text-sm font-normal text-warn"
                            >Hidden</span
                        >
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ row.premises }}, {{ row.street_address }},
                        {{ row.area }}
                    </p>
                    <p
                        v-if="row.hide_address"
                        class="text-sm text-muted-foreground"
                    >
                        The street address is only shared after a booking.
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button variant="outline" size="sm" @click="open(row)"
                        >Edit</Button
                    >
                    <ConfirmButton
                        size="sm"
                        variant="ghost"
                        title="Remove this location?"
                        :description="`Services will no longer be offered at ${row.name}.`"
                        confirm="Remove"
                        method="delete"
                        :url="`/practice/setup/locations/${row.id}`"
                        >Remove</ConfirmButton
                    >
                </div>
            </li>
        </ul>
        <div class="mt-5 flex flex-wrap items-center gap-4">
            <Button
                :variant="locations.length ? 'outline' : 'default'"
                :disabled="isFull"
                @click="open(null)"
                ><Plus aria-hidden="true" />Add location</Button
            >
            <p v-if="isFull" class="text-sm text-muted-foreground">
                Your package includes {{ limit }}
                {{ limit === 1 ? 'location' : 'locations' }}. Premium allows
                more.
            </p>
        </div>

        <Modal
            v-model:open="isOpen"
            wide
            :title="editing ? 'Edit location' : 'Add location'"
        >
            <form class="grid gap-5 sm:grid-cols-2" @submit.prevent="save">
                <TextField
                    v-model="form.name"
                    label="Name of the practice or place"
                    required
                    :error="form.errors.name"
                />
                <SelectField
                    v-model="form.premises_type"
                    label="Kind of place"
                    :options="premisesTypes"
                    :error="form.errors.premises_type"
                />
                <LocationField
                    :key="editing?.id ?? 0"
                    label="Suburb or city"
                    :initial="editing?.area"
                    hint="Choose from the list. Clients search by this."
                    :error="
                        form.errors.city_id
                            ? 'Choose a suburb or city from the list.'
                            : (form.errors.province_id ?? form.errors.suburb_id)
                    "
                    @select="setPlace"
                />
                <TextField
                    v-model="form.postal_code"
                    label="Postal code"
                    inputmode="numeric"
                    optional
                    :error="form.errors.postal_code"
                />
                <TextField
                    v-model="form.street_address"
                    class="sm:col-span-2"
                    label="Street address"
                    required
                    autocomplete="street-address"
                    :error="form.errors.street_address"
                />
                <TextField
                    v-model="form.building"
                    label="Building"
                    optional
                    :error="form.errors.building"
                />
                <TextField
                    v-model="form.floor_suite"
                    label="Floor or suite"
                    optional
                    :error="form.errors.floor_suite"
                />
                <TextField
                    v-model="form.telephone"
                    label="Telephone at this location"
                    type="tel"
                    optional
                    :error="form.errors.telephone"
                />
                <CheckField
                    v-model="form.hide_address"
                    class="self-end pb-2"
                    label="Only share the street address after a booking"
                />
                <fieldset class="grid gap-3 sm:col-span-2 sm:grid-cols-3">
                    <legend class="mb-3 text-sm font-medium">Access</legend>
                    <CheckField
                        v-model="form.wheelchair_accessible"
                        label="Wheelchair accessible"
                    />
                    <CheckField v-model="form.has_parking" label="Parking" />
                    <CheckField
                        v-model="form.near_public_transport"
                        label="Near public transport"
                    />
                </fieldset>
                <AreaField
                    v-model="form.accessibility_notes"
                    label="More about access"
                    optional
                    :rows="2"
                    :maxlength="500"
                    :error="form.errors.accessibility_notes"
                />
                <AreaField
                    v-model="form.directions"
                    label="Directions"
                    optional
                    :rows="2"
                    :maxlength="1000"
                    :error="form.errors.directions"
                />
                <div class="flex flex-wrap gap-x-8 gap-y-3 sm:col-span-2">
                    <CheckField
                        v-model="form.is_primary"
                        label="This is my main location"
                    />
                    <CheckField
                        v-model="form.is_active"
                        label="Show on my profile"
                    />
                </div>
                <Button
                    type="submit"
                    class="sm:col-span-2"
                    :disabled="form.processing"
                    >Save location</Button
                >
            </form>
        </Modal>
    </SetupFrame>
</template>
