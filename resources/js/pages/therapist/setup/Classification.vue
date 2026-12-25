<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import CheckField from '@/components/form/CheckField.vue';
import SelectField from '@/components/form/SelectField.vue';
import { Button } from '@/components/ui/button';
import SetupFrame from '@/layouts/SetupFrame.vue';
import type { Setup } from '@/types';

type Discipline = {
    id: number;
    name: string;
    group: string;
    description: string | null;
    is_protected_title: boolean;
    requires_registration: boolean;
};
const props = defineProps<{
    setup: Setup;
    isVerified: boolean;
    disciplines: Discipline[];
    selected: number[];
    primary: number | null;
}>();

const form = useForm({
    disciplines: [...props.selected],
    primary: props.primary,
});
const groups = computed(() => [
    ...new Set(props.disciplines.map((item) => item.group)),
]);
const chosen = computed(() =>
    props.disciplines.filter((item) => form.disciplines.includes(item.id)),
);

function toggle(id: number, isOn: boolean | undefined) {
    form.disciplines = isOn
        ? [...form.disciplines, id]
        : form.disciplines.filter((item) => item !== id);

    if (!form.disciplines.includes(form.primary ?? 0)) {
        form.primary = form.disciplines[0] ?? null;
    }
}

const save = () =>
    form.put('/practice/setup/classification', {
        onSuccess: () => {
            if (!props.setup.submitted) {
                router.visit('/practice/setup/registration');
            }
        },
    });
</script>

<template>
    <SetupFrame
        :setup="setup"
        step="classification"
        title="Your profession"
        description="Choose what you are qualified and registered as. What you specialise in comes later, because several professions can work with the same concern."
    >
        <form class="grid gap-8" @submit.prevent="save">
            <p
                v-if="isVerified"
                class="rounded-lg bg-warn-soft p-3 text-sm leading-relaxed"
            >
                Changing your profession sends your profile back for
                verification.
            </p>
            <fieldset v-for="group in groups" :key="group">
                <legend class="font-semibold">{{ group }}</legend>
                <div class="mt-3 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    <CheckField
                        v-for="item in disciplines.filter(
                            (row) => row.group === group,
                        )"
                        :key="item.id"
                        :model-value="form.disciplines.includes(item.id)"
                        :disabled="
                            form.disciplines.length >= 3 &&
                            !form.disciplines.includes(item.id)
                        "
                        @update:model-value="toggle(item.id, $event)"
                    >
                        <span class="font-medium">{{ item.name }}</span>
                        <span
                            v-if="item.requires_registration"
                            class="block text-xs text-muted-foreground"
                            >Registration required</span
                        >
                    </CheckField>
                </div>
            </fieldset>
            <SelectField
                v-if="chosen.length > 1"
                v-model="form.primary"
                class="max-w-sm"
                label="Main profession"
                hint="Shown first on your profile."
                :options="
                    chosen.map((item) => ({
                        value: item.id,
                        label: item.name,
                    }))
                "
                :error="form.errors.primary"
            />
            <p
                v-if="form.errors.disciplines"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ form.errors.disciplines }}
            </p>
            <Button
                type="submit"
                class="justify-self-start"
                :disabled="form.processing || !form.disciplines.length"
                >{{ setup.submitted ? 'Save' : 'Save and continue' }}</Button
            >
        </form>
    </SetupFrame>
</template>
