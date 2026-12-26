<script setup lang="ts">
import { plainText } from '@/lib/richText';
import { Link, router, useForm } from '@inertiajs/vue3';
import { Star } from '@lucide/vue';
import { computed } from 'vue';
import SignInAs from '@/components/admin/SignInAs.vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';
import type { Option } from '@/types';

const props = defineProps<{
    therapist: {
        id: number;
        suspended: boolean;
        listed: boolean;
        url: string | null;
        verification: string;
        verification_label: string;
        verification_expires: string | null;
        disciplines: string[];
        joined: string;
        last_login: string | null;
        registrations: {
            authority: string;
            number: string;
            expires: string | null;
        }[];
        locations: string[];
        sign_in_obstacle: string | null;
        account: {
            name: string;
            first_name: string;
            last_name: string;
            email: string;
            phone: string | null;
            email_verified: boolean;
            two_factor: boolean;
        };
        blockers: string[];
    };
    profile: {
        display_name: string;
        professional_title: string | null;
        short_intro: string | null;
        biography: string | null;
        website: string | null;
        telephone: string | null;
        whatsapp: string | null;
        client_status: string;
    };
    clientStatuses: Option[];
    latestVerification: number | null;
    can: {
        impersonate: boolean;
        edit: boolean;
        accounts: boolean;
        verify: boolean;
        billing: boolean;
    };
    subscription: {
        plan: string;
        plan_name: string;
        status: string;
        status_label: string;
        period_end: string | null;
        interval: string;
    } | null;
    plans: Option[];
    payments: {
        id: number;
        date: string;
        plan: string;
        amount: string;
        status: string;
        status_label: string;
        invoice: { id: number; number: string } | null;
    }[];
    history: { event: string; note: string | null; at: string }[];
    overrides: {
        id: number;
        feature: string;
        enabled: boolean;
        limit: number | null;
        expires: string | null;
        reason: string;
    }[];
    features: { id: number; name: string; type: string }[];
    audit: {
        action: string;
        who: string;
        summary: string | null;
        at: string;
    }[];
}>();

const base = `/admin/therapists/${props.therapist.id}`;
const form = useForm({ ...props.profile });
const account = useForm({
    first_name: props.therapist.account.first_name,
    last_name: props.therapist.account.last_name,
    email: props.therapist.account.email,
    phone: props.therapist.account.phone,
});
const grant = useForm({
    action: 'grant',
    plan: (props.subscription?.plan ?? props.plans[0]?.value ?? null) as
        | string
        | number
        | null,
    days: 30 as number | null,
    reason: '',
});
const override = useForm({
    subscription_feature_id: null as number | null,
    is_enabled: true,
    limit_value: null as number | null,
    expires_at: '' as string | null,
    reason: '',
});
const feature = computed(() =>
    props.features.find((item) => item.id === override.subscription_feature_id),
);
const keep = { preserveScroll: true };
</script>

<template>
    <PageShell :title="profile.display_name">
        <template #above>
            <Link href="/admin/therapists" class="link text-sm"
                >All therapists</Link
            >
        </template>
        <template #actions>
            <SignInAs
                v-if="can.impersonate && !therapist.sign_in_obstacle"
                :id="therapist.id"
                :name="profile.display_name"
                variant="default"
            />
            <Button
                v-if="can.billing && therapist.listed"
                variant="outline"
                as-child
                ><Link :href="`/admin/featured?therapist=${therapist.id}`"
                    ><Star aria-hidden="true" />Feature</Link
                ></Button
            >
            <Button v-if="therapist.url" variant="outline" as-child
                ><a :href="therapist.url" target="_blank"
                    >Public profile</a
                ></Button
            >
            <Button
                v-if="can.verify && latestVerification"
                variant="outline"
                as-child
                ><Link :href="`/admin/verifications/${latestVerification}`"
                    >Verification file</Link
                ></Button
            >
        </template>
        <FormErrors class="mb-6" />
        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <div class="grid min-w-0 content-start gap-6">
                <div
                    v-if="therapist.blockers.length"
                    class="rounded-xl bg-warn-soft p-4 text-sm"
                >
                    <strong>Not listed because:</strong>
                    <ul class="mt-1 list-disc pl-5">
                        <li v-for="item in therapist.blockers" :key="item">
                            {{ item }}
                        </li>
                    </ul>
                </div>
                <form
                    v-if="can.edit"
                    class="panel grid gap-5 sm:grid-cols-2"
                    @submit.prevent="form.put(base, keep)"
                >
                    <h2 class="display text-2xl sm:col-span-2">Profile</h2>
                    <TextField
                        v-model="form.display_name"
                        label="Name on profile"
                        :error="form.errors.display_name"
                    />
                    <TextField
                        v-model="form.professional_title"
                        label="Professional title"
                        :error="form.errors.professional_title"
                    />
                    <TextField
                        v-model="form.telephone"
                        label="Telephone"
                        :error="form.errors.telephone"
                    />
                    <TextField
                        v-model="form.whatsapp"
                        label="WhatsApp"
                        :error="form.errors.whatsapp"
                    />
                    <TextField
                        v-model="form.website"
                        label="Website"
                        :error="form.errors.website"
                    />
                    <SelectField
                        v-model="form.client_status"
                        label="New clients"
                        :options="clientStatuses"
                    />
                    <AreaField
                        v-model="form.short_intro"
                        class="sm:col-span-2"
                        label="Short introduction"
                        :rows="2"
                        :error="form.errors.short_intro"
                    />
                    <AreaField
                        v-model="form.biography"
                        class="sm:col-span-2"
                        label="About"
                        :rows="6"
                        :error="form.errors.biography"
                    />
                    <Button
                        type="submit"
                        class="justify-self-start"
                        :disabled="form.processing"
                        >Save profile</Button
                    >
                </form>

                <form
                    v-if="can.edit"
                    class="panel grid gap-5 sm:grid-cols-2"
                    @submit.prevent="account.put(`${base}/account`, keep)"
                >
                    <div class="sm:col-span-2">
                        <h2 class="display text-2xl">Login details</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Not shown on the profile. A new email address has to
                            be confirmed, and the old one is told about it.
                        </p>
                    </div>
                    <TextField
                        v-model="account.first_name"
                        label="First name"
                        :error="account.errors.first_name"
                    />
                    <TextField
                        v-model="account.last_name"
                        label="Last name"
                        :error="account.errors.last_name"
                    />
                    <TextField
                        v-model="account.email"
                        type="email"
                        label="Email"
                        :error="account.errors.email"
                    />
                    <TextField
                        v-model="account.phone"
                        type="tel"
                        label="Phone"
                        :error="account.errors.phone"
                    />
                    <Button
                        type="submit"
                        class="justify-self-start"
                        :disabled="account.processing"
                        >Save login details</Button
                    >
                </form>

                <section v-if="can.billing" class="panel">
                    <h2 class="display text-2xl">Give a package</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Free access for a period, for example after a problem.
                        No card is charged.
                    </p>
                    <form
                        class="mt-4 grid gap-4 sm:grid-cols-[1fr_7rem_1.5fr_auto] sm:items-end"
                        @submit.prevent="
                            grant.post(`${base}/subscription`, {
                                ...keep,
                                onSuccess: () => grant.reset('reason'),
                            })
                        "
                    >
                        <SelectField
                            v-model="grant.plan"
                            label="Package"
                            :options="plans"
                        />
                        <TextField
                            v-model="grant.days"
                            type="number"
                            label="Days"
                            :error="grant.errors.days"
                        />
                        <TextField
                            v-model="grant.reason"
                            label="Reason"
                            :error="grant.errors.reason"
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="grant.processing || !grant.reason"
                            >Give</Button
                        >
                    </form>

                    <h2 class="display mt-10 text-2xl">Exceptions</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Switch one feature on or off for this practitioner,
                        whatever their package says.
                    </p>
                    <ul v-if="overrides.length" class="mt-3 divide-y border-y">
                        <li
                            v-for="row in overrides"
                            :key="row.id"
                            class="flex items-center justify-between gap-3 py-3 text-sm"
                        >
                            <span>
                                <strong>{{ row.feature }}</strong>:
                                {{ row.enabled ? 'on' : 'off'
                                }}<template v-if="row.limit !== null"
                                    >, up to {{ row.limit }}</template
                                ><template v-if="row.expires"
                                    >, until {{ row.expires }}</template
                                >. {{ plainText(row.reason) }}
                            </span>
                            <Button
                                size="sm"
                                variant="ghost"
                                @click="
                                    router.delete(
                                        `${base}/overrides/${row.id}`,
                                        keep,
                                    )
                                "
                                >Remove</Button
                            >
                        </li>
                    </ul>
                    <form
                        class="mt-4 grid gap-4 sm:grid-cols-2"
                        @submit.prevent="
                            override.post(`${base}/overrides`, {
                                ...keep,
                                onSuccess: () => override.reset(),
                            })
                        "
                    >
                        <SelectField
                            v-model="override.subscription_feature_id"
                            label="Feature"
                            placeholder="Choose one"
                            :options="
                                features.map((item) => ({
                                    value: item.id,
                                    label: item.name,
                                }))
                            "
                            :error="override.errors.subscription_feature_id"
                        />
                        <TextField
                            v-if="feature?.type === 'limit'"
                            v-model="override.limit_value"
                            type="number"
                            label="Limit"
                            hint="Leave empty for no limit."
                        />
                        <TextField
                            v-model="override.expires_at"
                            type="date"
                            label="Until"
                            optional
                            :error="override.errors.expires_at"
                        />
                        <TextField
                            v-model="override.reason"
                            label="Reason"
                            :error="override.errors.reason"
                        />
                        <CheckField
                            v-model="override.is_enabled"
                            label="Switched on"
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            class="justify-self-start sm:col-span-2"
                            :disabled="
                                override.processing ||
                                !override.subscription_feature_id
                            "
                            >Add exception</Button
                        >
                    </form>
                </section>

                <section v-if="payments.length" class="panel">
                    <h2 class="display text-2xl">Payments</h2>
                    <TableBox class="mt-4">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Package</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Invoice</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in payments" :key="row.id">
                                <td>{{ row.date }}</td>
                                <td>{{ row.plan }}</td>
                                <td>{{ row.amount }}</td>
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
                                        class="link"
                                        >{{ row.invoice.number }}</a
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </TableBox>
                </section>
                <section v-if="audit.length || history.length" class="panel">
                    <h2 class="display text-2xl">History</h2>
                    <ul class="mt-3 space-y-1.5 text-sm">
                        <li v-for="(row, index) in history" :key="`h${index}`">
                            <span class="text-muted-foreground">{{
                                row.at
                            }}</span>
                            Subscription {{ row.event
                            }}<template v-if="row.note"
                                >: {{ plainText(row.note) }}</template
                            >
                        </li>
                        <li v-for="(row, index) in audit" :key="`a${index}`">
                            <span class="text-muted-foreground">{{
                                row.at
                            }}</span>
                            {{ row.action }} by {{ row.who
                            }}<template v-if="row.summary"
                                >: {{ plainText(row.summary) }}</template
                            >
                        </li>
                    </ul>
                </section>
            </div>

            <aside class="grid content-start gap-6 text-sm">
                <dl class="panel grid gap-3">
                    <div>
                        <dt class="text-muted-foreground">Listing</dt>
                        <dd>
                            {{
                                therapist.suspended
                                    ? 'Suspended'
                                    : therapist.listed
                                      ? 'Listed'
                                      : 'Not listed'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Verification</dt>
                        <dd>
                            <StatusBadge
                                :status="therapist.verification"
                                :label="therapist.verification_label"
                            />
                            <span v-if="therapist.verification_expires">
                                until {{ therapist.verification_expires }}</span
                            >
                        </dd>
                    </div>
                    <div v-if="subscription">
                        <dt class="text-muted-foreground">Package</dt>
                        <dd>
                            {{ subscription.plan_name }},
                            {{ subscription.interval.toLowerCase() }}
                            <StatusBadge
                                :status="subscription.status"
                                :label="subscription.status_label"
                            />
                            <span v-if="subscription.period_end" class="block"
                                >Until {{ subscription.period_end }}</span
                            >
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Account</dt>
                        <dd class="break-words">
                            {{ therapist.account.name }}<br />{{
                                therapist.account.email
                            }}<template
                                v-if="!therapist.account.email_verified"
                            >
                                (not confirmed)</template
                            ><br />{{ therapist.account.phone }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Two-factor login</dt>
                        <dd>
                            {{ therapist.account.two_factor ? 'On' : 'Off' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Last login</dt>
                        <dd>{{ therapist.last_login ?? 'Never' }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Joined</dt>
                        <dd>{{ therapist.joined }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Professions</dt>
                        <dd>{{ therapist.disciplines.join(', ') }}</dd>
                    </div>
                    <div v-if="therapist.registrations.length">
                        <dt class="text-muted-foreground">Registrations</dt>
                        <dd
                            v-for="row in therapist.registrations"
                            :key="row.number"
                        >
                            {{ row.authority }} {{ row.number
                            }}<template v-if="row.expires"
                                >, until {{ row.expires }}</template
                            >
                        </dd>
                    </div>
                    <div v-if="therapist.locations.length">
                        <dt class="text-muted-foreground">Locations</dt>
                        <dd v-for="row in therapist.locations" :key="row">
                            {{ row }}
                        </dd>
                    </div>
                </dl>
                <div class="grid gap-2">
                    <template v-if="can.accounts">
                        <ConfirmButton
                            title="Send a password reset link?"
                            description="Their two-factor login stays on."
                            confirm="Send link"
                            :destructive="false"
                            :url="`${base}/reset-access`"
                            >Send password reset</ConfirmButton
                        >
                        <ConfirmButton
                            v-if="therapist.account.two_factor"
                            title="Remove two-factor login?"
                            description="Only do this once you have confirmed who is asking. We also send a password reset link."
                            confirm="Remove"
                            :url="`${base}/reset-access`"
                            :data="{ clear_two_factor: true }"
                            >Remove two-factor login</ConfirmButton
                        >
                    </template>
                    <ConfirmButton
                        v-if="
                            can.verify && therapist.verification === 'verified'
                        "
                        title="Withdraw verification?"
                        description="The badge disappears straight away, and the practitioner is told why."
                        reason="Reason"
                        reason-required
                        confirm="Withdraw"
                        :url="`${base}/revoke-verification`"
                        :data="{ status: 'suspended' }"
                        >Withdraw verification</ConfirmButton
                    >
                    <template v-if="can.billing && subscription">
                        <ConfirmButton
                            v-if="subscription.status !== 'suspended'"
                            title="Suspend the subscription?"
                            description="Charges stop and the profile is hidden."
                            reason="Reason"
                            reason-required
                            confirm="Suspend"
                            :url="`${base}/subscription`"
                            :data="{ action: 'suspend' }"
                            >Suspend subscription</ConfirmButton
                        >
                        <ConfirmButton
                            v-else
                            title="Reactivate the subscription?"
                            description="It continues with the time that was left."
                            reason="Reason"
                            reason-required
                            confirm="Reactivate"
                            :destructive="false"
                            :url="`${base}/subscription`"
                            :data="{ action: 'reactivate' }"
                            >Reactivate subscription</ConfirmButton
                        >
                    </template>
                    <template v-if="can.accounts">
                        <ConfirmButton
                            v-if="!therapist.suspended"
                            title="Suspend this account?"
                            description="They are logged out and their profile is hidden."
                            reason="Reason"
                            reason-required
                            confirm="Suspend account"
                            :url="`${base}/suspend`"
                            >Suspend account</ConfirmButton
                        >
                        <ConfirmButton
                            v-else
                            title="Activate this account?"
                            description="They can log in again."
                            confirm="Activate"
                            :destructive="false"
                            :url="`${base}/activate`"
                            >Activate account</ConfirmButton
                        >
                    </template>
                    <ConfirmButton
                        v-if="can.edit"
                        title="Delete this account for good?"
                        description="Their profile, documents and articles are erased and cannot be brought back. Invoices and past appointments stay where the law needs them. To hide someone for a while, suspend the account instead."
                        reason="Reason"
                        reason-required
                        confirm="Delete account"
                        method="delete"
                        :url="base"
                        >Delete account</ConfirmButton
                    >
                </div>
            </aside>
        </div>
    </PageShell>
</template>
