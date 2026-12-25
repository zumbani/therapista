<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import Modal from '@/components/site/Modal.vue';
import { Button } from '@/components/ui/button';
import SetupFrame from '@/layouts/SetupFrame.vue';
import type { Setup } from '@/types';

type Qualification = {
    id: number;
    type: string;
    name: string;
    institution: string | null;
    year: number | null;
};
type Membership = {
    id: number;
    organisation: string;
    membership_number: string | null;
    since_year: number | null;
};
const props = defineProps<{
    setup: Setup;
    isVerified: boolean;
    qualifications: Qualification[];
    memberships: Membership[];
    yearsExperience: number | null;
}>();

const types = [
    { value: 'highest', label: 'Highest qualification' },
    { value: 'qualification', label: 'Other qualification' },
    { value: 'training', label: 'Training or short course' },
    { value: 'specialist_training', label: 'Specialist training' },
];
const typeLabel = (value: string) =>
    types.find((item) => item.value === value)?.label;

const editing = ref<number | null>(null);
const isQualificationOpen = ref(false);
const isMembershipOpen = ref(false);
const qualification = useForm({
    type: 'highest',
    name: '',
    institution: '' as string | null,
    year: null as number | null,
});
const membership = useForm({
    organisation: '',
    membership_number: '' as string | null,
    since_year: null as number | null,
});
const experience = useForm({ years_experience: props.yearsExperience });

function openQualification(row: Qualification | null) {
    editing.value = row?.id ?? null;
    qualification.clearErrors();
    Object.assign(qualification, {
        type:
            row?.type ??
            (props.qualifications.some((item) => item.type === 'highest')
                ? 'qualification'
                : 'highest'),
        name: row?.name ?? '',
        institution: row?.institution ?? '',
        year: row?.year ?? null,
    });
    isQualificationOpen.value = true;
}

function openMembership(row: Membership | null) {
    editing.value = row?.id ?? null;
    membership.clearErrors();
    Object.assign(membership, {
        organisation: row?.organisation ?? '',
        membership_number: row?.membership_number ?? '',
        since_year: row?.since_year ?? null,
    });
    isMembershipOpen.value = true;
}

const suffix = () => (editing.value ? `/${editing.value}` : '');
const saveQualification = () =>
    qualification.post(`/practice/setup/qualifications${suffix()}`, {
        preserveScroll: true,
        onSuccess: () => (isQualificationOpen.value = false),
    });
const saveMembership = () =>
    membership.post(`/practice/setup/memberships${suffix()}`, {
        preserveScroll: true,
        onSuccess: () => (isMembershipOpen.value = false),
    });
</script>

<template>
    <SetupFrame
        :setup="setup"
        step="qualifications"
        title="Qualifications and experience"
        description="Add your highest qualification first, then any specialist training that matters to clients."
    >
        <div class="grid gap-10">
            <section>
                <h2 class="font-semibold">Qualifications and training</h2>
                <ul v-if="qualifications.length" class="mt-3 divide-y border-y">
                    <li
                        v-for="row in qualifications"
                        :key="row.id"
                        class="flex flex-wrap items-center justify-between gap-4 py-4"
                    >
                        <div>
                            <p class="font-medium">{{ row.name }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    [
                                        typeLabel(row.type),
                                        row.institution,
                                        row.year,
                                    ]
                                        .filter(Boolean)
                                        .join(', ')
                                }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                @click="openQualification(row)"
                                >Edit</Button
                            >
                            <ConfirmButton
                                size="sm"
                                variant="ghost"
                                title="Remove this qualification?"
                                :description="`${row.name} will no longer show on your profile.`"
                                confirm="Remove"
                                method="delete"
                                :url="`/practice/setup/qualifications/${row.id}`"
                                >Remove</ConfirmButton
                            >
                        </div>
                    </li>
                </ul>
                <Button
                    class="mt-4"
                    :variant="qualifications.length ? 'outline' : 'default'"
                    @click="openQualification(null)"
                    ><Plus aria-hidden="true" />Add qualification</Button
                >
            </section>
            <section>
                <h2 class="font-semibold">Professional memberships</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Associations and societies you belong to. These are
                    optional.
                </p>
                <ul v-if="memberships.length" class="mt-3 divide-y border-y">
                    <li
                        v-for="row in memberships"
                        :key="row.id"
                        class="flex flex-wrap items-center justify-between gap-4 py-4"
                    >
                        <div>
                            <p class="font-medium">{{ row.organisation }}</p>
                            <p
                                v-if="row.since_year"
                                class="text-sm text-muted-foreground"
                            >
                                Since {{ row.since_year }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                @click="openMembership(row)"
                                >Edit</Button
                            >
                            <ConfirmButton
                                size="sm"
                                variant="ghost"
                                title="Remove this membership?"
                                :description="`${row.organisation} will no longer show on your profile.`"
                                confirm="Remove"
                                method="delete"
                                :url="`/practice/setup/memberships/${row.id}`"
                                >Remove</ConfirmButton
                            >
                        </div>
                    </li>
                </ul>
                <Button
                    class="mt-4"
                    variant="outline"
                    @click="openMembership(null)"
                    ><Plus aria-hidden="true" />Add membership</Button
                >
            </section>
            <form
                class="flex items-end gap-3"
                @submit.prevent="
                    experience.put('/practice/setup/experience', {
                        preserveScroll: true,
                    })
                "
            >
                <TextField
                    v-model="experience.years_experience"
                    class="w-48"
                    label="Years of experience"
                    type="number"
                    min="0"
                    max="70"
                    :error="experience.errors.years_experience"
                />
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="experience.processing || !experience.isDirty"
                    >{{
                        experience.recentlySuccessful ? 'Saved' : 'Save'
                    }}</Button
                >
            </form>
        </div>

        <Modal
            v-model:open="isQualificationOpen"
            :title="editing ? 'Edit qualification' : 'Add qualification'"
        >
            <form class="grid gap-4" @submit.prevent="saveQualification">
                <SelectField
                    v-model="qualification.type"
                    label="Kind"
                    :options="types"
                    :error="qualification.errors.type"
                />
                <TextField
                    v-model="qualification.name"
                    label="Name"
                    placeholder="MA Clinical Psychology"
                    required
                    :error="qualification.errors.name"
                />
                <TextField
                    v-model="qualification.institution"
                    label="Institution"
                    :error="qualification.errors.institution"
                />
                <TextField
                    v-model="qualification.year"
                    label="Year completed"
                    type="number"
                    optional
                    :error="qualification.errors.year"
                />
                <Button type="submit" :disabled="qualification.processing"
                    >Save</Button
                >
            </form>
        </Modal>
        <Modal
            v-model:open="isMembershipOpen"
            :title="editing ? 'Edit membership' : 'Add membership'"
        >
            <form class="grid gap-4" @submit.prevent="saveMembership">
                <TextField
                    v-model="membership.organisation"
                    label="Organisation"
                    required
                    :error="membership.errors.organisation"
                />
                <TextField
                    v-model="membership.membership_number"
                    label="Membership number"
                    optional
                    hint="For our team only."
                    :error="membership.errors.membership_number"
                />
                <TextField
                    v-model="membership.since_year"
                    label="Member since"
                    type="number"
                    optional
                    :error="membership.errors.since_year"
                />
                <Button type="submit" :disabled="membership.processing"
                    >Save</Button
                >
            </form>
        </Modal>
    </SetupFrame>
</template>
