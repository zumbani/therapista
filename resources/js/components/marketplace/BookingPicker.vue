<script setup lang="ts">
import { computed, watch } from 'vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import SlotPicker from '@/components/marketplace/SlotPicker.vue';
import type { Mode, TherapistProfile } from '@/types';

export type BookingChoice = {
    service: number | null;
    mode: Mode | null;
    location: number | null;
    channel: string | null;
    starts_at: string | null;
};

/** Service first, because each service decides how, where and at what fee it is offered. */
const props = defineProps<{
    therapist: TherapistProfile;
    /** Profiles leave the video or telephone choice for the booking page. */
    withChannel?: boolean;
    errors?: Record<string, string | undefined>;
}>();
const choice = defineModel<BookingChoice>({ required: true });
const initialStart = choice.value.starts_at;

const services = computed(() =>
    props.therapist.services.filter(
        (service) => service.is_bookable && service.accepts_new_clients,
    ),
);
const service = computed(() =>
    services.value.find((item) => item.id === choice.value.service),
);
const offer = computed(() =>
    service.value?.modes.find((item) => item.mode === choice.value.mode),
);
const locations = computed(() =>
    props.therapist.locations.filter((location) =>
        service.value?.location_ids.includes(location.id),
    ),
);
const isReady = computed(
    () =>
        !!offer.value &&
        (choice.value.mode === 'online' || choice.value.location !== null),
);
const source = computed(
    () =>
        `/therapists/${props.therapist.slug}/availability?service=${choice.value.service}&mode=${choice.value.mode}` +
        (choice.value.mode === 'in_person'
            ? `&location=${choice.value.location}`
            : ''),
);

const pick = (changes: Partial<BookingChoice>) =>
    (choice.value = { ...choice.value, ...changes });

/** Drop answers that the current service does not offer, and fill in the only option. */
function settle() {
    const next = { ...choice.value };

    if (!service.value) {
        next.service =
            services.value.length === 1 ? services.value[0].id : null;
    }

    const modes =
        services.value.find((item) => item.id === next.service)?.modes ?? [];

    if (!modes.some((item) => item.mode === next.mode)) {
        next.mode = modes.length === 1 ? modes[0].mode : null;
    }

    const ids =
        services.value.find((item) => item.id === next.service)?.location_ids ??
        [];
    next.location =
        next.mode !== 'in_person'
            ? null
            : next.location && ids.includes(next.location)
              ? next.location
              : ids.length === 1
                ? ids[0]
                : null;

    const channels = modes.find((item) => item.mode === next.mode)?.channels;
    next.channel =
        next.mode === 'online' &&
        channels?.some((item) => item.value === next.channel)
            ? next.channel
            : next.mode === 'online' && channels?.length === 1
              ? String(channels[0].value)
              : null;

    if (JSON.stringify(next) !== JSON.stringify(choice.value)) {
        choice.value = next;
    }
}
watch(
    () => [choice.value.service, choice.value.mode, choice.value.location],
    settle,
    { immediate: true },
);
</script>

<template>
    <div class="grid gap-7">
        <ChoiceCards
            legend="Service"
            :model-value="choice.service"
            :options="
                services.map((item) => ({
                    value: item.id,
                    label: item.name,
                    description: item.modes
                        .map(
                            (mode) =>
                                `${mode.mode === 'online' ? 'Online' : 'Face-to-face'} ${mode.fee}, ${mode.duration} min`,
                        )
                        .join('. '),
                }))
            "
            :error="errors?.service_id"
            @update:model-value="pick({ service: $event ?? null })"
        />
        <ChoiceCards
            v-if="service"
            legend="How would you like to meet?"
            :model-value="choice.mode"
            :options="
                service.modes.map((item) => ({
                    value: item.mode,
                    label: item.mode === 'online' ? 'Online' : 'Face-to-face',
                    description: `${item.fee} for ${item.duration} minutes`,
                }))
            "
            :error="errors?.mode"
            @update:model-value="pick({ mode: $event ?? null })"
        />
        <ChoiceCards
            v-if="choice.mode === 'in_person' && locations.length"
            legend="Practice location"
            :model-value="choice.location"
            :options="
                locations.map((item) => ({
                    value: item.id,
                    label: item.name,
                    description: item.area,
                }))
            "
            :error="errors?.location_id"
            @update:model-value="pick({ location: $event ?? null })"
        />
        <ChoiceCards
            v-if="withChannel && choice.mode === 'online' && offer"
            legend="Video or telephone"
            :model-value="choice.channel"
            :options="
                offer.channels.map((item) => ({
                    value: String(item.value),
                    label: item.label,
                }))
            "
            :error="errors?.channel"
            @update:model-value="pick({ channel: $event ?? null })"
        />
        <div v-if="isReady">
            <h3 class="mb-3 text-sm font-medium">Date and time</h3>
            <SlotPicker
                :model-value="choice.starts_at"
                :source="source"
                :initial="initialStart"
                @update:model-value="pick({ starts_at: $event })"
            />
            <p
                v-if="errors?.starts_at"
                class="mt-2 text-sm text-destructive"
                role="alert"
            >
                {{ errors.starts_at }}
            </p>
        </div>
    </div>
</template>
