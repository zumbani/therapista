<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { ref } from 'vue';
import Combobox from '@/components/form/Combobox.vue';
import SelectField from '@/components/form/SelectField.vue';
import LocationField from '@/components/marketplace/LocationField.vue';
import type { Place } from '@/components/marketplace/LocationField.vue';
import { Button } from '@/components/ui/button';
import type { Option } from '@/types';

defineProps<{ categories: Option[] }>();

const support = ref<string | null>(null);
const place = ref<Place | null>(null);
const mode = ref<string | null>(null);

function search() {
    const answers = {
        specialisation: support.value,
        province: place.value?.province,
        city: place.value?.city,
        suburb: place.value?.suburb,
        mode: mode.value,
    };
    router.get(
        '/therapists',
        Object.fromEntries(
            Object.entries(answers).filter(([, value]) => value),
        ) as Record<string, string>,
    );
}
</script>

<template>
    <form
        role="search"
        class="grid gap-4 rounded-2xl border bg-card p-4 shadow-lg shadow-primary/5 sm:p-5 lg:grid-cols-[1.3fr_1.2fr_1fr_auto] lg:items-end"
        @submit.prevent="search"
    >
        <Combobox
            v-model="support"
            label="What would you like help with?"
            :options="categories"
            placeholder="Anxiety, couples, CBT…"
        />
        <LocationField label="Where?" @select="place = $event" />
        <SelectField
            v-model="mode"
            label="How would you like to meet?"
            placeholder="Online or face-to-face"
            :options="[
                { value: 'online', label: 'Online' },
                { value: 'in_person', label: 'Face-to-face' },
            ]"
        />
        <Button type="submit" class="w-full lg:w-auto"
            ><Search aria-hidden="true" />Find a therapist</Button
        >
    </form>
</template>
