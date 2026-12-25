<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import CheckField from '@/components/form/CheckField.vue';
import Combobox from '@/components/form/Combobox.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import LocationField from '@/components/marketplace/LocationField.vue';
import type { Place } from '@/components/marketplace/LocationField.vue';
import { Button } from '@/components/ui/button';
import type { Option, SchemeOption } from '@/types';

export type Filters = Record<string, string | number | null | undefined>;

const props = defineProps<{
    filters: Filters;
    locationLabel: string | null;
    options: {
        categories: Option[];
        disciplines: Option[];
        languages: Option[];
        populations: Option[];
        provinces: Option[];
        authorities: Option[];
        schemes: SchemeOption[];
    };
}>();
const emit = defineEmits<{ change: [filters: Filters] }>();

/** Each change searches again at once, so there is no separate apply step. */
const set = (changes: Filters) =>
    emit('change', { ...props.filters, ...changes });
const list = (key: string) =>
    String(props.filters[key] ?? '')
        .split(',')
        .filter(Boolean);
const setList = (key: string, value: unknown) =>
    set({ [key]: Array.isArray(value) ? value.join(',') : null });
const flag = (key: string) => props.filters[key] === '1';

const plans = computed(
    () =>
        props.options.schemes.find(
            (scheme) => scheme.value === props.filters.scheme,
        )?.plans ?? [],
);
const name = ref('');
const minimum = ref<string | number | null>(null);
const maximum = ref<string | number | null>(null);
watch(
    () => props.filters,
    (filters) => {
        name.value = String(filters.name ?? '');
        minimum.value = filters.min_fee ?? null;
        maximum.value = filters.max_fee ?? null;
    },
    { immediate: true },
);

const setPlace = (place: Place | null) =>
    set({
        province: place?.province,
        city: place?.city,
        suburb: place?.suburb,
        radius: place?.city ? props.filters.radius : null,
    });
</script>

<template>
    <div class="grid gap-5">
        <Combobox
            label="Specialisation"
            multiple
            :options="options.categories"
            :model-value="list('specialisation')"
            placeholder="Any concern or approach"
            @update:model-value="setList('specialisation', $event)"
        />
        <LocationField
            label="Location"
            :initial="locationLabel"
            @select="setPlace"
        />
        <SelectField
            v-if="filters.city"
            label="Distance"
            :model-value="filters.radius ?? null"
            placeholder="In this place only"
            :options="
                [5, 10, 25, 50, 100].map((value) => ({
                    value,
                    label: `Within ${value} km`,
                }))
            "
            @update:model-value="set({ radius: $event })"
        />
        <SelectField
            label="Consultation"
            :model-value="filters.mode ?? null"
            placeholder="Online or face-to-face"
            :options="[
                { value: 'online', label: 'Online' },
                { value: 'in_person', label: 'Face-to-face' },
                { value: 'both', label: 'Offers both' },
            ]"
            @update:model-value="set({ mode: $event })"
        />

        <fieldset class="grid gap-4 rounded-xl bg-mist p-4">
            <legend class="sr-only">Medical aid</legend>
            <Combobox
                label="Medical aid"
                :options="options.schemes"
                :model-value="(filters.scheme as string) ?? null"
                placeholder="Search for your scheme"
                @update:model-value="
                    set({ scheme: ($event as string) ?? null, plan: null })
                "
            />
            <SelectField
                v-if="filters.scheme"
                label="Your plan"
                :model-value="filters.plan ? String(filters.plan) : null"
                :options="plans"
                placeholder="Any plan"
                hint="Your plan is on your membership card."
                @update:model-value="set({ plan: $event })"
            />
            <CheckField
                v-else
                label="Accepts any medical aid"
                :model-value="flag('medical_aid')"
                @update:model-value="set({ medical_aid: $event ? '1' : null })"
            />
        </fieldset>

        <Combobox
            label="Profession"
            multiple
            :options="options.disciplines"
            :model-value="list('discipline')"
            placeholder="Any profession"
            @update:model-value="setList('discipline', $event)"
        />

        <form
            class="grid gap-3"
            @submit.prevent="set({ min_fee: minimum, max_fee: maximum })"
        >
            <div class="grid grid-cols-2 gap-3">
                <TextField
                    v-model="minimum"
                    label="Fee from"
                    prefix="R"
                    type="number"
                    min="0"
                    inputmode="numeric"
                    @change="set({ min_fee: minimum, max_fee: maximum })"
                />
                <TextField
                    v-model="maximum"
                    label="Fee up to"
                    prefix="R"
                    type="number"
                    min="0"
                    inputmode="numeric"
                    @change="set({ min_fee: minimum, max_fee: maximum })"
                />
            </div>
        </form>

        <div class="grid gap-3">
            <CheckField
                label="Accepting new clients"
                :model-value="flag('accepting')"
                @update:model-value="set({ accepting: $event ? '1' : null })"
            />
            <CheckField
                label="Verified by Therapista"
                :model-value="flag('verified')"
                @update:model-value="set({ verified: $event ? '1' : null })"
            />
            <CheckField
                label="Book online"
                :model-value="flag('bookable')"
                @update:model-value="set({ bookable: $event ? '1' : null })"
            />
        </div>
        <SelectField
            label="Open time"
            :model-value="filters.available ?? null"
            placeholder="Any time"
            :options="[
                { value: 'today', label: 'Today' },
                { value: 'week', label: 'In the next 7 days' },
            ]"
            @update:model-value="set({ available: $event })"
        />
        <Combobox
            label="Language"
            multiple
            :options="options.languages"
            :model-value="list('language')"
            placeholder="Any language"
            @update:model-value="setList('language', $event)"
        />
        <Combobox
            label="Works with"
            multiple
            :options="options.populations"
            :model-value="list('for')"
            placeholder="Children, couples, adults…"
            @update:model-value="setList('for', $event)"
        />
        <SelectField
            label="Gender"
            :model-value="filters.gender ?? null"
            placeholder="No preference"
            hint="Shows only practitioners who chose to share it."
            :options="[
                { value: 'female', label: 'Woman' },
                { value: 'male', label: 'Man' },
                { value: 'non-binary', label: 'Non-binary' },
            ]"
            @update:model-value="set({ gender: $event })"
        />
        <SelectField
            label="Registration"
            :model-value="filters.registered_with ?? null"
            placeholder="Any council"
            :options="options.authorities"
            @update:model-value="set({ registered_with: $event })"
        />
        <form class="flex items-end gap-2" @submit.prevent="set({ name })">
            <TextField
                v-model="name"
                class="flex-1"
                label="Practitioner name"
                type="search"
            />
            <Button type="submit" variant="outline">Go</Button>
        </form>
    </div>
</template>
