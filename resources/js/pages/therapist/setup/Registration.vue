<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import Modal from '@/components/site/Modal.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import SetupFrame from '@/layouts/SetupFrame.vue';
import type { Setup } from '@/types';

type Row = {
    id: number;
    professional_authority_id: number;
    discipline_id: number | null;
    category: string | null;
    registration_number: string;
    status: string;
    expires_on: string | null;
    authority: string;
};
const props = defineProps<{
    setup: Setup;
    isVerified: boolean;
    registrations: Row[];
    authorities: {
        id: number;
        name: string;
        abbreviation: string;
        is_statutory: boolean;
        number_hint: string | null;
    }[];
    disciplines: {
        id: number;
        name: string;
        requires_registration: boolean;
        authorities: number[];
    }[];
}>();

const isOpen = ref(false);
const editing = ref<Row | null>(null);
const form = useForm({
    professional_authority_id: null as number | null,
    discipline_id: null as number | null,
    category: '',
    registration_number: '',
    expires_on: '',
});
const authority = computed(() =>
    props.authorities.find(
        (item) => item.id === form.professional_authority_id,
    ),
);
const missing = computed(() =>
    props.disciplines.filter(
        (item) =>
            item.requires_registration &&
            !props.registrations.some((row) =>
                item.authorities.includes(row.professional_authority_id),
            ),
    ),
);

function open(row: Row | null) {
    editing.value = row;
    form.clearErrors();
    form.professional_authority_id =
        row?.professional_authority_id ??
        missing.value[0]?.authorities[0] ??
        null;
    form.discipline_id =
        row?.discipline_id ??
        missing.value[0]?.id ??
        props.disciplines[0]?.id ??
        null;
    form.category = row?.category ?? '';
    form.registration_number = row?.registration_number ?? '';
    form.expires_on = row?.expires_on ?? '';
    isOpen.value = true;
}

const save = () =>
    form.post(
        `/practice/setup/registrations${editing.value ? `/${editing.value.id}` : ''}`,
        { preserveScroll: true, onSuccess: () => (isOpen.value = false) },
    );
</script>

<template>
    <SetupFrame
        :setup="setup"
        step="registration"
        title="Professional registration"
        description="Clients see your council and registration number, so they can look you up on the public register."
    >
        <p
            v-if="missing.length"
            class="mb-5 rounded-lg bg-warn-soft p-3 text-sm"
        >
            Still needed:
            {{ missing.map((item) => item.name).join(' and ') }} registration.
        </p>
        <ul v-if="registrations.length" class="divide-y border-y">
            <li
                v-for="row in registrations"
                :key="row.id"
                class="flex flex-wrap items-center justify-between gap-4 py-4"
            >
                <div>
                    <p class="flex items-center gap-2 font-medium">
                        {{ row.authority }} {{ row.registration_number }}
                        <StatusBadge
                            :status="row.status"
                            :label="
                                row.status === 'verified'
                                    ? 'Checked'
                                    : 'Not checked yet'
                            "
                        />
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            [
                                row.category,
                                row.expires_on && `valid to ${row.expires_on}`,
                            ]
                                .filter(Boolean)
                                .join(', ')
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
                        title="Remove this registration?"
                        :description="
                            isVerified
                                ? 'Your profile goes back for verification.'
                                : 'You can add it again later.'
                        "
                        confirm="Remove"
                        method="delete"
                        :url="`/practice/setup/registrations/${row.id}`"
                        >Remove</ConfirmButton
                    >
                </div>
            </li>
        </ul>
        <Button
            class="mt-5"
            :variant="registrations.length ? 'outline' : 'default'"
            @click="open(null)"
            ><Plus aria-hidden="true" />Add registration</Button
        >
        <p
            v-if="!registrations.length && !missing.length"
            class="mt-4 text-sm text-muted-foreground"
        >
            Your profession does not require registration by law. If you belong
            to a professional body, add it here or under qualifications.
        </p>

        <Modal
            v-model:open="isOpen"
            :title="editing ? 'Edit registration' : 'Add registration'"
        >
            <form class="grid gap-4" @submit.prevent="save">
                <SelectField
                    v-model="form.professional_authority_id"
                    label="Council or professional body"
                    placeholder="Choose one"
                    :options="
                        authorities.map((item) => ({
                            value: item.id,
                            label: `${item.abbreviation}: ${item.name}`,
                            group: item.is_statutory
                                ? 'Statutory councils'
                                : 'Voluntary professional bodies',
                        }))
                    "
                    :error="form.errors.professional_authority_id"
                />
                <SelectField
                    v-if="disciplines.length > 1"
                    v-model="form.discipline_id"
                    label="Profession"
                    :options="
                        disciplines.map((item) => ({
                            value: item.id,
                            label: item.name,
                        }))
                    "
                    :error="form.errors.discipline_id"
                />
                <TextField
                    v-model="form.registration_number"
                    label="Registration number"
                    :hint="authority?.number_hint ?? undefined"
                    required
                    :error="form.errors.registration_number"
                />
                <TextField
                    v-model="form.category"
                    label="Registration category"
                    hint="For example Clinical, Counselling or Independent practice."
                    optional
                    :error="form.errors.category"
                />
                <TextField
                    v-model="form.expires_on"
                    label="Valid until"
                    type="date"
                    optional
                    hint="We remind you before it runs out."
                    :error="form.errors.expires_on"
                />
                <Button type="submit" :disabled="form.processing">Save</Button>
            </form>
        </Modal>
    </SetupFrame>
</template>
