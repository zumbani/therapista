<script setup lang="ts">
import { LoaderCircle, MapPin } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxInput,
    ComboboxItem,
    ComboboxPortal,
    ComboboxRoot,
    ComboboxViewport,
} from 'reka-ui';
import { ref, watch } from 'vue';
import Field from '@/components/form/Field.vue';

export type Place = {
    label: string;
    detail: string;
    province: string;
    city: string | null;
    suburb: string | null;
    ids: {
        province_id: number;
        city_id: number | null;
        suburb_id: number | null;
    };
};

/** One box that finds a province, city or suburb, including common other names. */
const props = defineProps<{
    label: string;
    initial?: string | null;
    hideLabel?: boolean;
    large?: boolean;
    error?: string;
    hint?: string;
}>();
const emit = defineEmits<{ select: [place: Place | null] }>();

const text = ref(props.initial ?? '');
const places = ref<Place[]>([]);
const isLoading = ref(false);
const isOpen = ref(false);
const chosen = ref<Place | null>(null);

watch(
    () => props.initial,
    (value) => {
        text.value = value ?? '';
    },
);

const find = useDebounceFn(async (term: string) => {
    if (term.trim().length < 2) {
        places.value = [];
        isLoading.value = false;

        return;
    }

    try {
        const response = await fetch(
            `/suggest/locations?q=${encodeURIComponent(term)}`,
            { headers: { Accept: 'application/json' } },
        );
        const found = response.ok ? await response.json() : [];

        // A slow answer to an older question must not replace a newer one.
        if (term === text.value) {
            places.value = found;
            isOpen.value = true;
        }
    } catch {
        places.value = [];
    } finally {
        isLoading.value = false;
    }
}, 200);

function typed(value: string) {
    if (value === chosen.value?.label) {
        return;
    }

    text.value = value;
    isLoading.value = value.trim().length >= 2;
    void find(value);

    if (value === '') {
        emit('select', null);
    }
}

function pick(place: unknown) {
    const value = place as Place | null;

    if (value) {
        chosen.value = value;
        text.value = value.label;
        emit('select', value);
    }
}
</script>

<template>
    <Field
        v-slot="field"
        :label="label"
        :hide-label="hideLabel"
        :error="error"
        :hint="hint"
    >
        <ComboboxRoot
            v-model:open="isOpen"
            :model-value="chosen"
            ignore-filter
            :reset-search-term-on-blur="false"
            :reset-search-term-on-select="false"
            @update:model-value="pick"
        >
            <ComboboxAnchor class="relative block">
                <MapPin
                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <ComboboxInput
                    v-bind="field"
                    :model-value="text"
                    :display-value="() => text"
                    class="control pl-9"
                    :class="large ? 'h-12 md:text-base' : 'h-10'"
                    placeholder="City, suburb or province"
                    autocomplete="off"
                    @update:model-value="typed"
                />
                <LoaderCircle
                    v-if="isLoading"
                    class="absolute top-1/2 right-3 size-4 -translate-y-1/2 animate-spin text-muted-foreground"
                    aria-hidden="true"
                />
            </ComboboxAnchor>
            <ComboboxPortal>
                <ComboboxContent
                    v-if="text.trim().length >= 2 && !isLoading"
                    position="popper"
                    :side-offset="6"
                    class="z-50 w-(--reka-combobox-trigger-width) min-w-64 overflow-hidden rounded-lg border bg-popover text-popover-foreground shadow-lg"
                >
                    <ComboboxViewport class="max-h-72 overflow-y-auto p-1.5">
                        <p
                            v-if="!places.length"
                            class="px-3 py-4 text-sm text-muted-foreground"
                        >
                            We do not have that place yet. Try the nearest city.
                        </p>
                        <ComboboxItem
                            v-for="place in places"
                            :key="`${place.label}, ${place.detail}`"
                            :value="place"
                            :text-value="place.label"
                            class="cursor-pointer rounded-md px-3 py-2 text-sm outline-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                            >{{ place.label }}
                            <span class="block text-xs text-muted-foreground">{{
                                place.detail
                            }}</span></ComboboxItem
                        >
                    </ComboboxViewport>
                </ComboboxContent>
            </ComboboxPortal>
        </ComboboxRoot>
    </Field>
</template>
