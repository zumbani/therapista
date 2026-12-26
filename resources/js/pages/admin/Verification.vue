<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    verification: {
        id: number;
        register_checked: boolean;
        qualification_checked: boolean;
        title_checked: boolean;
        message_to_therapist: string | null;
        internal_notes: string | null;
        status: string;
        status_label: string;
        is_open: boolean;
        expires_on: string | null;
        submitted: string;
        reviewer: string | null;
    };
    therapist: {
        id: number;
        display_name: string;
        legal_name: string;
        title: string | null;
        disciplines: {
            name: string;
            protected: boolean;
            authorities: string[];
        }[];
        registrations: {
            authority: string;
            abbreviation: string;
            register_url: string | null;
            number: string;
            category: string | null;
            expires: string | null;
        }[];
        qualifications: {
            name: string;
            institution: string | null;
            year: number | null;
        }[];
        memberships: {
            organisation: string;
            membership_number: string | null;
        }[];
    };
    documents: {
        uuid: string;
        name: string;
        type: string;
        scan: string;
        date: string;
    }[];
    previous: {
        id: number;
        status_label: string;
        date: string;
        notes: string | null;
    }[];
}>();

const base = `/admin/verifications/${props.verification.id}`;
const form = useForm({
    decision: null as string | null,
    register_checked: Boolean(props.verification.register_checked),
    qualification_checked: Boolean(props.verification.qualification_checked),
    title_checked: Boolean(props.verification.title_checked),
    expires_on: props.verification.expires_on ?? '',
    message_to_therapist: props.verification.message_to_therapist ?? '',
    internal_notes: props.verification.internal_notes ?? '',
});
const scans: Record<string, string> = {
    clean: 'scanned, no virus found',
    skipped: 'not scanned for viruses',
    pending: 'scan not finished',
};
</script>

<template>
    <PageShell :title="therapist.display_name">
        <template #above>
            <Link href="/admin/verifications" class="link text-sm"
                >All verifications</Link
            >
        </template>
        <template #actions>
            <StatusBadge
                :status="verification.status"
                :label="verification.status_label"
            />
            <Button
                v-if="verification.is_open && !verification.reviewer"
                variant="outline"
                @click="router.post(`${base}/start`)"
                >Start review</Button
            >
        </template>
        <div class="grid gap-10 lg:grid-cols-2">
            <div class="grid content-start gap-8">
                <section>
                    <h2 class="font-semibold">Who they say they are</h2>
                    <dl class="mt-3 grid gap-2 text-sm">
                        <div>
                            <dt class="inline text-muted-foreground">
                                Account name:
                            </dt>
                            <dd class="ml-1 inline">
                                {{ therapist.legal_name }}
                            </dd>
                        </div>
                        <div>
                            <dt class="inline text-muted-foreground">Title:</dt>
                            <dd class="ml-1 inline">{{ therapist.title }}</dd>
                        </div>
                        <div
                            v-for="row in therapist.disciplines"
                            :key="row.name"
                        >
                            <dt class="inline text-muted-foreground">
                                Profession:
                            </dt>
                            <dd class="ml-1 inline">
                                {{ row.name
                                }}<template v-if="row.protected"
                                    >, a protected title</template
                                ><template v-if="row.authorities.length">
                                    ({{
                                        row.authorities.join(' or ')
                                    }})</template
                                >
                            </dd>
                        </div>
                    </dl>
                </section>
                <section>
                    <h2 class="font-semibold">Registrations</h2>
                    <ul class="mt-2 divide-y border-y text-sm">
                        <li
                            v-for="row in therapist.registrations"
                            :key="row.number"
                            class="flex flex-wrap justify-between gap-2 py-3"
                        >
                            <span
                                ><strong class="select-all">{{
                                    row.number
                                }}</strong
                                >, {{ row.authority
                                }}<template v-if="row.category"
                                    >, {{ row.category }}</template
                                ><template v-if="row.expires"
                                    >, valid to {{ row.expires }}</template
                                ></span
                            >
                            <a
                                v-if="row.register_url"
                                :href="row.register_url"
                                target="_blank"
                                rel="noopener"
                                class="link inline-flex items-center gap-1"
                                >Open register<ExternalLink class="size-3.5"
                            /></a>
                        </li>
                    </ul>
                </section>
                <section>
                    <h2 class="font-semibold">Qualifications</h2>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                        <li
                            v-for="row in therapist.qualifications"
                            :key="row.name"
                        >
                            {{
                                [row.name, row.institution, row.year]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </li>
                        <li
                            v-for="row in therapist.memberships"
                            :key="row.organisation"
                        >
                            Member of {{ row.organisation }}
                            {{ row.membership_number }}
                        </li>
                    </ul>
                </section>
                <section>
                    <h2 class="font-semibold">Documents</h2>
                    <p class="text-sm text-muted-foreground">
                        Each time you open one, it is recorded.
                    </p>
                    <ul class="mt-2 divide-y border-y text-sm">
                        <li
                            v-for="row in documents"
                            :key="row.uuid"
                            class="py-3"
                        >
                            <a
                                :href="`/documents/${row.uuid}`"
                                target="_blank"
                                class="link break-all"
                                >{{ row.name }}</a
                            >
                            <span class="block text-muted-foreground"
                                >{{ row.type }}, {{ row.date }},
                                {{ scans[row.scan] ?? row.scan }}</span
                            >
                        </li>
                    </ul>
                </section>
                <section v-if="previous.length">
                    <h2 class="font-semibold">Earlier reviews</h2>
                    <ul class="mt-2 space-y-1 text-sm">
                        <li v-for="row in previous" :key="row.id">
                            {{ row.date }}: {{ row.status_label }}.
                            {{ row.notes }}
                        </li>
                    </ul>
                </section>
            </div>

            <form
                class="panel grid content-start gap-5"
                @submit.prevent="form.post(`${base}/decide`)"
            >
                <h2 class="display text-2xl">
                    {{ verification.is_open ? 'Your decision' : 'Decision' }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    Sent {{ verification.submitted
                    }}<template v-if="verification.reviewer"
                        >. Reviewer: {{ verification.reviewer }}</template
                    >
                </p>
                <FormErrors />
                <fieldset class="grid gap-3" :disabled="!verification.is_open">
                    <legend class="sr-only">Checks</legend>
                    <CheckField
                        v-model="form.register_checked"
                        label="The council’s public register shows this person as active"
                        :error="form.errors.register_checked"
                    />
                    <CheckField
                        v-model="form.qualification_checked"
                        label="The certificates match the qualifications listed"
                        :error="form.errors.qualification_checked"
                    />
                    <CheckField
                        v-model="form.title_checked"
                        label="They may use this professional title"
                        :error="form.errors.title_checked"
                    />
                </fieldset>
                <template v-if="verification.is_open">
                    <ChoiceCards
                        v-model="form.decision"
                        legend="Decision"
                        columns="sm:grid-cols-3"
                        :options="[
                            { value: 'verified', label: 'Verify' },
                            {
                                value: 'information_required',
                                label: 'Ask for more',
                            },
                            { value: 'rejected', label: 'Reject' },
                        ]"
                        :error="form.errors.decision"
                    />
                    <TextField
                        v-if="form.decision === 'verified'"
                        v-model="form.expires_on"
                        type="date"
                        label="Valid until"
                        optional
                        hint="Usually the end of the council’s registration year. Leave empty for the standard period."
                        :error="form.errors.expires_on"
                    />
                    <AreaField
                        v-model="form.message_to_therapist"
                        label="Message to the practitioner"
                        :optional="form.decision === 'verified'"
                        :error="form.errors.message_to_therapist"
                    />
                    <AreaField
                        v-model="form.internal_notes"
                        label="Internal notes"
                        optional
                        :rows="3"
                        :error="form.errors.internal_notes"
                    />
                    <Button
                        type="submit"
                        :disabled="form.processing || !form.decision"
                        >Save and send</Button
                    >
                </template>
                <template v-else>
                    <RichText
                        v-if="verification.message_to_therapist"
                        lead="Message:"
                        :text="verification.message_to_therapist"
                    />
                    <RichText
                        v-if="verification.internal_notes"
                        lead="Notes:"
                        :text="verification.internal_notes"
                    />
                </template>
            </form>
        </div>
    </PageShell>
</template>
