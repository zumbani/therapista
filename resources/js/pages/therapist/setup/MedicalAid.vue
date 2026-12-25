<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import Combobox from '@/components/form/Combobox.vue';
import SelectField from '@/components/form/SelectField.vue';
import { Button } from '@/components/ui/button';
import SetupFrame from '@/layouts/SetupFrame.vue';
import type { Setup } from '@/types';

type SchemeRow = {
    medical_scheme_id: number;
    plan_scope: string | null;
    plans: number[];
    direct_billing: boolean;
    client_claims: boolean;
    referral_required: boolean;
    gp_referral_required: boolean;
    preauthorisation_required: boolean;
    scheme_rates_accepted: boolean;
    covered_mode: string | null;
    plan_restrictions: string | null;
    conditions: string | null;
};
type Directory = {
    id: number;
    name: string;
    short_name: string;
    popular: boolean;
    membership: string;
    administrator: string | null;
    keywords: string;
    plans: { id: number; name: string; series: string | null }[];
};
const props = defineProps<{
    setup: Setup;
    acceptance: string | null;
    updated: string | null;
    schemes: SchemeRow[];
    directory: Directory[];
}>();

const form = useForm({
    acceptance: props.acceptance,
    schemes: props.schemes.map((row) => ({ ...row })),
});
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);
const find = (id: number) => props.directory.find((item) => item.id === id);
const options = computed(() =>
    props.directory
        .filter(
            (item) =>
                !form.schemes.some((row) => row.medical_scheme_id === item.id),
        )
        .map((item) => ({
            value: item.id,
            label: item.short_name,
            keywords: `${item.name} ${item.keywords} ${item.administrator ?? ''}`,
            group: item.popular
                ? 'Most common'
                : item.membership === 'open'
                  ? 'Other open schemes'
                  : 'Restricted schemes',
        })),
);

function add(id: unknown) {
    if (typeof id !== 'number') {
        return;
    }

    form.schemes = [
        {
            medical_scheme_id: id,
            // Unconfirmed until the practitioner says which plans they accept.
            plan_scope: find(id)?.plans.length ? 'selected' : 'unconfirmed',
            plans: [],
            direct_billing: false,
            client_claims: true,
            referral_required: false,
            gp_referral_required: false,
            preauthorisation_required: false,
            scheme_rates_accepted: false,
            covered_mode: null,
            plan_restrictions: '',
            conditions: '',
        },
        ...form.schemes,
    ];
}

function togglePlan(row: SchemeRow, id: number, isOn?: boolean) {
    row.plans = isOn
        ? [...row.plans, id]
        : row.plans.filter((plan) => plan !== id);
}

function planGroups(id: number) {
    const groups = new Map<string, { id: number; name: string }[]>();

    for (const plan of find(id)?.plans ?? []) {
        const key = plan.series ?? '';
        groups.set(key, [...(groups.get(key) ?? []), plan]);
    }

    return [...groups];
}

const summary = (row: SchemeRow) =>
    row.plan_scope === 'all'
        ? 'All plans'
        : row.plan_scope === 'selected'
          ? row.plans.length === 1
              ? '1 plan'
              : `${row.plans.length} plans`
          : 'Plans not confirmed';

const flags: { key: keyof SchemeRow; label: string }[] = [
    { key: 'direct_billing', label: 'I claim from the scheme directly' },
    { key: 'client_claims', label: 'Clients pay me and claim back' },
    { key: 'scheme_rates_accepted', label: 'I charge scheme rates' },
    { key: 'referral_required', label: 'A referral is needed' },
    { key: 'gp_referral_required', label: 'The referral must be from a GP' },
    { key: 'preauthorisation_required', label: 'Pre-authorisation is needed' },
];

const save = () =>
    form.put('/practice/setup/medical-aid', {
        preserveScroll: true,
        onSuccess: () => {
            if (!props.setup.submitted) {
                router.visit('/practice/setup/profile');
            }
        },
    });
</script>

<template>
    <SetupFrame
        :setup="setup"
        step="medical-aid"
        title="Medical aid"
        description="Tell clients which schemes and which plans you accept. Being exact here is what puts you in the right searches."
    >
        <form class="grid gap-8" @submit.prevent="save">
            <ChoiceCards
                v-model="form.acceptance"
                legend="Do you accept medical aid?"
                columns="sm:grid-cols-3"
                :options="[
                    { value: 'yes', label: 'Yes' },
                    { value: 'selected', label: 'For some services' },
                    { value: 'no', label: 'No, private payment only' },
                ]"
                :error="form.errors.acceptance"
            />
            <template v-if="form.acceptance && form.acceptance !== 'no'">
                <Combobox
                    :key="form.schemes.length"
                    :model-value="null"
                    label="Add a scheme"
                    :options="options"
                    placeholder="Search by scheme or administrator"
                    :error="form.errors.schemes"
                    @update:model-value="add"
                />
                <div class="grid gap-4">
                    <details
                        v-for="(row, index) in form.schemes"
                        :key="row.medical_scheme_id"
                        class="group rounded-xl border bg-card"
                        :open="
                            !row.plans.length && row.plan_scope === 'selected'
                        "
                    >
                        <summary
                            class="flex cursor-pointer list-none items-center gap-3 p-4 [&::-webkit-details-marker]:hidden"
                        >
                            <span class="flex-1">
                                <span class="font-medium">{{
                                    find(row.medical_scheme_id)?.name
                                }}</span>
                                <span
                                    class="block text-sm"
                                    :class="
                                        row.plan_scope === 'unconfirmed' ||
                                        (row.plan_scope === 'selected' &&
                                            !row.plans.length)
                                            ? 'text-warn'
                                            : 'text-muted-foreground'
                                    "
                                    >{{ summary(row) }}</span
                                >
                            </span>
                            <ChevronDown
                                class="size-5 text-muted-foreground transition-transform group-open:rotate-180"
                                aria-hidden="true"
                            />
                        </summary>
                        <div class="grid gap-6 border-t p-4">
                            <ChoiceCards
                                v-model="row.plan_scope"
                                legend="Which plans?"
                                columns="sm:grid-cols-3"
                                :options="[
                                    {
                                        value: 'selected',
                                        label: 'Only the plans I choose',
                                        disabled: !find(row.medical_scheme_id)
                                            ?.plans.length,
                                    },
                                    { value: 'all', label: 'Every plan' },
                                    {
                                        value: 'unconfirmed',
                                        label: 'I still have to check',
                                    },
                                ]"
                            />
                            <div
                                v-if="row.plan_scope === 'selected'"
                                class="grid gap-5"
                            >
                                <fieldset
                                    v-for="[series, plans] in planGroups(
                                        row.medical_scheme_id,
                                    )"
                                    :key="series"
                                >
                                    <legend class="mb-2 text-sm font-medium">
                                        {{ series || 'Plans' }}
                                    </legend>
                                    <div
                                        class="grid gap-x-6 gap-y-2.5 sm:grid-cols-2"
                                    >
                                        <CheckField
                                            v-for="plan in plans"
                                            :key="plan.id"
                                            :label="plan.name"
                                            :model-value="
                                                row.plans.includes(plan.id)
                                            "
                                            @update:model-value="
                                                togglePlan(row, plan.id, $event)
                                            "
                                        />
                                    </div>
                                </fieldset>
                                <p
                                    v-if="errors[`schemes.${index}.plans`]"
                                    class="text-sm text-destructive"
                                    role="alert"
                                >
                                    Choose at least one plan, or say that you
                                    still have to check.
                                </p>
                            </div>
                            <fieldset>
                                <legend class="mb-2 text-sm font-medium">
                                    How it works
                                </legend>
                                <div
                                    class="grid gap-x-6 gap-y-2.5 sm:grid-cols-2"
                                >
                                    <CheckField
                                        v-for="flag in flags"
                                        :key="flag.key"
                                        v-model="row[flag.key] as boolean"
                                        :label="flag.label"
                                    />
                                </div>
                            </fieldset>
                            <SelectField
                                v-model="row.covered_mode"
                                class="max-w-sm"
                                label="Covered for"
                                placeholder="Online and face-to-face"
                                :options="[
                                    { value: 'online', label: 'Online only' },
                                    {
                                        value: 'in_person',
                                        label: 'Face-to-face only',
                                    },
                                ]"
                            />
                            <div class="grid gap-4 sm:grid-cols-2">
                                <AreaField
                                    v-model="row.plan_restrictions"
                                    label="Limits on plans or networks"
                                    optional
                                    :rows="2"
                                    :maxlength="500"
                                />
                                <AreaField
                                    v-model="row.conditions"
                                    label="Anything else clients should know"
                                    optional
                                    :rows="2"
                                    :maxlength="1000"
                                />
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                class="justify-self-start"
                                @click="form.schemes.splice(index, 1)"
                                >Remove
                                {{
                                    find(row.medical_scheme_id)?.short_name
                                }}</Button
                            >
                        </div>
                    </details>
                </div>
            </template>
            <div class="flex flex-wrap items-center gap-4">
                <Button
                    type="submit"
                    :disabled="form.processing || !form.acceptance"
                    >{{
                        setup.submitted ? 'Save' : 'Save and continue'
                    }}</Button
                >
                <p v-if="updated" class="text-sm text-muted-foreground">
                    Last updated {{ updated }}. Please check it every few
                    months.
                </p>
            </div>
        </form>
    </SetupFrame>
</template>
