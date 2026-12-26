<script setup lang="ts">
import { plainText } from '@/lib/richText';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Modal from '@/components/site/Modal.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';
import type { Option, Paginated } from '@/types';

type Payment = {
    id: number;
    reference: string;
    gateway_id: string | null;
    therapist_id: number;
    name: string;
    plan: string;
    amount: string;
    status: string;
    status_label: string;
    reason: string | null;
    date: string;
    invoice: { id: number; number: string } | null;
};

defineProps<{
    status: string | null;
    statuses: Option[];
    canManage: boolean;
    payments: Paginated<Payment>;
}>();

const isOpen = ref(false);
const current = ref<Payment | null>(null);
const form = useForm({
    action: 'settle',
    reason: '',
    gateway_payment_id: '',
});
const canResolve = (row: Payment) =>
    ['pending', 'processing', 'failed', 'paid'].includes(row.status);

function open(row: Payment) {
    current.value = row;
    form.reset();
    form.clearErrors();
    form.action = row.status === 'paid' ? 'refund' : 'settle';
    isOpen.value = true;
}
</script>

<template>
    <PageShell title="Payments">
        <SelectField
            class="w-60"
            label="Status"
            placeholder="Any"
            :model-value="status"
            :options="statuses"
            @update:model-value="
                router.get('/admin/payments', $event ? { status: $event } : {})
            "
        />
        <TableBox v-if="payments.data.length" class="mt-6">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Practitioner</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>References</th>
                    <th><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in payments.data" :key="row.id">
                    <td class="whitespace-nowrap">{{ row.date }}</td>
                    <td>
                        <Link
                            :href="`/admin/therapists/${row.therapist_id}`"
                            class="link"
                            >{{ row.name }}</Link
                        ><span class="block text-muted-foreground">{{
                            row.plan
                        }}</span>
                    </td>
                    <td class="whitespace-nowrap tabular-nums">
                        {{ row.amount }}
                    </td>
                    <td>
                        <StatusBadge
                            :status="row.status"
                            :label="row.status_label"
                        /><span
                            v-if="row.reason"
                            class="block text-muted-foreground"
                            >{{ plainText(row.reason) }}</span
                        >
                    </td>
                    <td class="text-xs break-all">
                        {{ row.reference
                        }}<span v-if="row.gateway_id" class="block"
                            >PayFast {{ row.gateway_id }}</span
                        ><a
                            v-if="row.invoice"
                            :href="`/invoices/${row.invoice.id}`"
                            class="link block"
                            >{{ row.invoice.number }}</a
                        >
                    </td>
                    <td>
                        <Button
                            v-if="canManage && canResolve(row)"
                            size="sm"
                            variant="outline"
                            @click="open(row)"
                            >{{
                                row.status === 'paid'
                                    ? 'Record refund'
                                    : 'Resolve'
                            }}</Button
                        >
                    </td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState v-else class="mt-6" title="No payments here" />
        <Pager :page="payments" class="mt-6" />

        <Modal
            v-model:open="isOpen"
            :title="`Payment of ${current?.amount}`"
            description="This records what the PayFast dashboard shows. It does not move money: make a refund in PayFast first."
        >
            <form
                class="grid gap-5"
                @submit.prevent="
                    form.post(`/admin/payments/${current?.id}/resolve`, {
                        preserveScroll: true,
                        onSuccess: () => (isOpen = false),
                    })
                "
            >
                <FormErrors />
                <ChoiceCards
                    v-if="current?.status !== 'paid'"
                    v-model="form.action"
                    legend="In PayFast this payment is"
                    :options="[
                        { value: 'settle', label: 'Paid' },
                        { value: 'fail', label: 'Not paid' },
                    ]"
                />
                <TextField
                    v-if="form.action === 'settle'"
                    v-model="form.gateway_payment_id"
                    label="PayFast payment ID"
                    required
                    :error="form.errors.gateway_payment_id"
                />
                <TextField
                    v-model="form.reason"
                    label="Reason"
                    required
                    :error="form.errors.reason"
                />
                <Button type="submit" :disabled="form.processing">{{
                    form.action === 'refund' ? 'Record refund' : 'Save'
                }}</Button>
            </form>
        </Modal>
    </PageShell>
</template>
