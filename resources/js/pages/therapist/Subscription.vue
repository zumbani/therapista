<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import PlanTable from '@/components/marketplace/PlanTable.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import Modal from '@/components/site/Modal.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';
import type { PlanComparison, Setup } from '@/types';

type Plan = PlanComparison['plans'][number];
const props = defineProps<{
    setup: Setup;
    comparison: PlanComparison;
    excess: Record<string, string[]>;
    subscription: {
        plan: string;
        plan_name: string;
        interval: string;
        status: string;
        status_label: string;
        has_access: boolean;
        period_end: string | null;
        trial_ends: string | null;
        grace_ends: string | null;
        cancelling: boolean;
        has_card: boolean;
        pending_plan: string | null;
        coupon: string | null;
        started: boolean;
    } | null;
    payments: {
        id: number;
        date: string;
        description: string;
        amount: string;
        status: string;
        status_label: string;
        invoice: { id: number; number: string } | null;
    }[];
}>();

const interval = ref(props.subscription?.interval ?? 'month');
const current = computed(() => props.subscription);
const choosing = ref<Plan | null>(null);
const isOpen = ref(false);
const form = useForm({ plan: '', interval: 'month', coupon: '' });
const canTrial = computed(() => !current.value?.started);

const isCurrent = (plan: Plan) =>
    current.value?.has_access &&
    current.value.plan === plan.key &&
    current.value.interval === interval.value;

const sentence = computed(() => {
    const s = current.value;

    if (!s) {
        return '';
    }

    if (s.status === 'trialing') {
        return s.has_card
            ? `Your free trial runs until ${s.trial_ends}. Payment starts after that.`
            : `Your free trial runs until ${s.trial_ends}. Add a card before then to stay listed.`;
    }

    if (s.status === 'past_due') {
        return `Your last payment did not go through. You stay listed until ${s.grace_ends} while we try again. You can also pay now.`;
    }

    if (s.status === 'active') {
        return s.cancelling
            ? `Your package ends on ${s.period_end} and will not renew.`
            : s.has_card
              ? `Renews on ${s.period_end}.`
              : `Paid until ${s.period_end}. There is no card on file, so it will not renew by itself.`;
    }

    return s.status === 'pending'
        ? 'Your package starts once your payment is confirmed.'
        : 'Your profile is not listed. Choose a package to start again.';
});

function choose(plan: Plan) {
    choosing.value = plan;
    form.plan = plan.key;
    form.interval = interval.value;
    form.clearErrors();
    isOpen.value = true;
}

const send = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => (isOpen.value = false),
    };

    if (current.value?.has_access) {
        form.put('/practice/subscription', options);
    } else {
        form.post('/practice/subscription', options);
    }
};
</script>

<template>
    <PageShell
        title="Package and billing"
        description="Your package decides which tools you have. It never changes your place in search results."
    >
        <div class="grid grid-cols-1 gap-10">
            <p v-if="!subscription" class="rounded-lg bg-mist p-4">
                Choose a package to list your practice.
                <template v-if="setup.submitted"
                    >Your profile is ready and waiting.</template
                ><template v-else
                    >You can also
                    <Link href="/practice" class="link"
                        >finish your profile first</Link
                    >.</template
                >
            </p>
            <section v-else class="panel">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="display text-2xl">
                        {{ subscription.plan_name }},
                        {{
                            subscription.interval === 'year'
                                ? 'yearly'
                                : 'monthly'
                        }}
                    </h2>
                    <StatusBadge
                        :status="subscription.status"
                        :label="subscription.status_label"
                    />
                </div>
                <p class="mt-2">{{ sentence }}</p>
                <p
                    v-if="subscription.pending_plan"
                    class="mt-2 flex flex-wrap items-center gap-2"
                >
                    Changes to {{ subscription.pending_plan }} on
                    {{ subscription.period_end }}.
                    <Link
                        href="/practice/subscription/keep-plan"
                        method="post"
                        as="button"
                        class="link"
                        >Keep {{ subscription.plan_name }}</Link
                    >
                </p>
                <p
                    v-if="subscription.coupon"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    Promotion code {{ subscription.coupon }} applies.
                </p>
                <FormErrors class="mt-4" />
                <div class="mt-5 flex flex-wrap gap-3">
                    <Button
                        v-if="
                            ['trialing', 'past_due', 'pending'].includes(
                                subscription.status,
                            ) ||
                            (subscription.status === 'active' &&
                                !subscription.has_card)
                        "
                        as-child
                        ><Link
                            href="/practice/subscription/pay"
                            method="post"
                            as="button"
                            >{{
                                subscription.status === 'trialing'
                                    ? 'Pay now and add a card'
                                    : 'Pay now'
                            }}</Link
                        ></Button
                    >
                    <Button v-if="subscription.cancelling" as-child
                        ><Link
                            href="/practice/subscription/resume"
                            method="post"
                            as="button"
                            >Keep my package</Link
                        ></Button
                    >
                    <ConfirmButton
                        v-else-if="subscription.has_access"
                        title="Cancel your package?"
                        :description="`You stay listed until ${subscription.period_end ?? subscription.trial_ends}. After that your profile is hidden, and nothing is deleted.`"
                        reason="What made you decide?"
                        confirm="Cancel package"
                        url="/practice/subscription/cancel"
                        >Cancel package</ConfirmButton
                    >
                </div>
            </section>

            <section>
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <h2 class="display text-2xl">Packages</h2>
                    <div
                        class="flex rounded-lg bg-secondary p-1 text-sm"
                        role="group"
                        aria-label="Billing period"
                    >
                        <button
                            v-for="option in ['month', 'year']"
                            :key="option"
                            type="button"
                            class="rounded-md px-4 py-2 font-medium"
                            :class="
                                interval === option
                                    ? 'bg-card shadow-sm'
                                    : 'text-muted-foreground'
                            "
                            :aria-pressed="interval === option"
                            @click="interval = option"
                        >
                            {{ option === 'year' ? 'Yearly' : 'Monthly' }}
                        </button>
                    </div>
                </div>
                <div class="mt-5 grid gap-5 md:grid-cols-2">
                    <div
                        v-for="plan in comparison.plans"
                        :key="plan.key"
                        class="panel flex flex-col"
                        :class="{ 'border-primary': isCurrent(plan) }"
                    >
                        <h3 class="font-display text-xl font-medium">
                            {{ plan.name }}
                        </h3>
                        <p class="text-sm text-muted-foreground">
                            {{ plan.tagline }}
                        </p>
                        <p class="mt-4">
                            <span class="font-display text-3xl font-medium">{{
                                interval === 'year' ? plan.annual : plan.monthly
                            }}</span>
                            a {{ interval }}
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{
                                interval === 'year'
                                    ? `Saves ${plan.annual_saving} a year.`
                                    : canTrial && plan.trial_days
                                      ? `First ${plan.trial_days} days free, no card needed.`
                                      : 'Cancel at any time.'
                            }}
                        </p>
                        <ul
                            v-if="excess[plan.key]?.length"
                            class="mt-3 list-disc rounded-lg bg-warn-soft py-3 pr-3 pl-7 text-sm"
                        >
                            <li v-for="note in excess[plan.key]" :key="note">
                                {{ note }}
                            </li>
                        </ul>
                        <p v-if="isCurrent(plan)" class="mt-5 font-medium">
                            Your package now
                        </p>
                        <Button
                            v-else
                            class="mt-5 self-start"
                            :variant="
                                subscription?.has_access ? 'outline' : 'default'
                            "
                            @click="choose(plan)"
                            >{{
                                subscription?.has_access
                                    ? `Change to ${plan.name}`
                                    : `Choose ${plan.name}`
                            }}</Button
                        >
                    </div>
                </div>
                <PlanTable :comparison="comparison" class="mt-6" />
            </section>

            <section v-if="payments.length">
                <h2 class="display text-2xl">Payments and invoices</h2>
                <TableBox class="mt-4">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Invoice</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in payments" :key="row.id">
                            <td class="whitespace-nowrap">{{ row.date }}</td>
                            <td>{{ row.description }}</td>
                            <td class="whitespace-nowrap">{{ row.amount }}</td>
                            <td>
                                <StatusBadge
                                    :status="row.status"
                                    :label="row.status_label"
                                />
                            </td>
                            <td>
                                <a
                                    v-if="row.invoice"
                                    :href="`/invoices/${row.invoice.id}`"
                                    class="link whitespace-nowrap"
                                    >{{ row.invoice.number }}</a
                                >
                            </td>
                        </tr>
                    </tbody>
                </TableBox>
            </section>
        </div>

        <Modal
            v-model:open="isOpen"
            :title="`${choosing?.name}, ${form.interval === 'year' ? 'yearly' : 'monthly'}`"
            :description="
                subscription?.has_access
                    ? 'A larger package starts now, and you pay only the difference for the rest of this period. A smaller one starts when this period ends.'
                    : 'You can change or cancel at any time.'
            "
        >
            <form class="grid gap-4" @submit.prevent="send">
                <FormErrors />
                <p
                    v-for="note in excess[form.plan] ?? []"
                    :key="note"
                    class="rounded-lg bg-warn-soft p-3 text-sm"
                >
                    {{ note }} The extra items are hidden, not deleted.
                </p>
                <TextField
                    v-if="!subscription?.has_access"
                    v-model="form.coupon"
                    label="Promotion code"
                    optional
                    :error="form.errors.coupon"
                />
                <Button type="submit" :disabled="form.processing"
                    >Continue</Button
                >
            </form>
        </Modal>
    </PageShell>
</template>
