<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Modal from '@/components/site/Modal.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

type PrivacyRequest = {
    id: number;
    reference: string;
    name: string;
    email: string;
    type: string;
    details: string | null;
    status: string;
    outcome: string | null;
    due: string;
    overdue: boolean;
    completed: string | null;
    has_account: boolean;
};
defineProps<{ requests: Paginated<PrivacyRequest> }>();

const types: Record<string, string> = {
    access: 'Copy of their information',
    correction: 'Correction',
    deletion: 'Deletion',
    objection: 'Objection',
};
const isOpen = ref(false);
const current = ref<PrivacyRequest | null>(null);
const form = useForm({
    status: 'completed',
    outcome: '',
    erase: false,
    confirm: '',
});

function open(row: PrivacyRequest) {
    current.value = row;
    form.reset();
    form.clearErrors();
    isOpen.value = true;
}
</script>

<template>
    <PageShell
        title="Privacy requests"
        description="Requests under POPIA. Confirm who is asking before you send or change anything."
    >
        <ul v-if="requests.data.length" class="divide-y border-y">
            <li v-for="row in requests.data" :key="row.id" class="py-6">
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <h2 class="font-semibold">
                        {{ types[row.type] ?? row.type }}
                        <span class="font-normal text-muted-foreground">{{
                            row.reference
                        }}</span>
                    </h2>
                    <span
                        v-if="!row.completed"
                        :class="row.overdue && 'font-semibold text-destructive'"
                        >{{ row.overdue ? 'Overdue since' : 'Answer by' }}
                        {{ row.due }}</span
                    >
                    <span v-else class="text-muted-foreground"
                        >{{ row.status === 'refused' ? 'Refused' : 'Done' }}
                        {{ row.completed }}</span
                    >
                </div>
                <p class="text-sm">
                    {{ row.name }}, {{ row.email
                    }}{{ row.has_account ? '' : ' (no account)' }}
                </p>
                <RichText class="mt-2 max-w-3xl" :text="row.details" no-links />
                <RichText
                    v-if="row.outcome"
                    class="mt-2 text-sm"
                    lead="Outcome:"
                    :text="row.outcome"
                />
                <div v-if="!row.completed" class="mt-3 flex flex-wrap gap-2">
                    <Button size="sm" @click="open(row)">Record outcome</Button>
                    <Button
                        v-if="row.has_account"
                        size="sm"
                        variant="outline"
                        as-child
                        ><a :href="`/admin/privacy/${row.id}/export`"
                            >Download their data</a
                        ></Button
                    >
                </div>
            </li>
        </ul>
        <EmptyState v-else title="No requests" />
        <Pager :page="requests" class="mt-6" />

        <Modal
            v-model:open="isOpen"
            :title="`Request ${current?.reference}`"
            description="The outcome is kept as a record."
        >
            <form
                class="grid gap-5"
                @submit.prevent="
                    form.post(`/admin/privacy/${current?.id}`, {
                        preserveScroll: true,
                        onSuccess: () => (isOpen = false),
                    })
                "
            >
                <FormErrors />
                <ChoiceCards
                    v-model="form.status"
                    legend="Outcome"
                    :options="[
                        { value: 'completed', label: 'Done' },
                        { value: 'refused', label: 'Refused' },
                    ]"
                />
                <AreaField
                    v-model="form.outcome"
                    label="What you did, or why you refused"
                    required
                    :error="form.errors.outcome"
                />
                <template
                    v-if="current?.has_account && form.status === 'completed'"
                >
                    <CheckField
                        v-model="form.erase"
                        label="Erase this person’s account now"
                        hint="Personal details are removed for good. Payment records are kept for tax law, without the profile."
                    />
                    <TextField
                        v-if="form.erase"
                        v-model="form.confirm"
                        :label="`Type ${current?.reference} to confirm`"
                        required
                        :error="form.errors.confirm"
                    />
                </template>
                <Button
                    type="submit"
                    :variant="form.erase ? 'destructive' : 'default'"
                    :disabled="form.processing"
                    >{{ form.erase ? 'Erase and save' : 'Save' }}</Button
                >
            </form>
        </Modal>
    </PageShell>
</template>
