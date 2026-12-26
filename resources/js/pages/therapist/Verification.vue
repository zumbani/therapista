<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { router, useForm } from '@inertiajs/vue3';
import { useTemplateRef } from 'vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import SetupFrame from '@/layouts/SetupFrame.vue';
import type { Option, Setup } from '@/types';

defineProps<{
    setup: Setup;
    status: string;
    statusLabel: string;
    expires: string | null;
    message: string | null;
    missing: string[];
    inReview: boolean;
    documentTypes: Option[];
    documents: {
        uuid: string;
        name: string;
        type: string;
        size: string;
        date: string;
        can_delete: boolean;
    }[];
}>();

const input = useTemplateRef<HTMLInputElement>('input');
const form = useForm({
    type: 'registration_certificate' as string | null,
    file: null as File | null,
});

function pick(event: Event) {
    form.file = (event.target as HTMLInputElement).files?.[0] ?? null;
}

const upload = () =>
    form.post('/practice/verification/documents', {
        preserveScroll: true,
        onSuccess: () => {
            form.file = null;

            if (input.value) {
                input.value.value = '';
            }
        },
    });
const submit = () =>
    router.post('/practice/verification/submit', {}, { preserveScroll: true });
</script>

<template>
    <SetupFrame
        :setup="setup"
        step="verification"
        title="Verification"
        description="We check your registration, qualifications and professional title before showing the verified badge."
        no-next
    >
        <div class="grid gap-8">
            <section class="panel">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="font-semibold">Status</h2>
                    <StatusBadge :status="status" :label="statusLabel" />
                </div>
                <p v-if="status === 'verified'" class="mt-2">
                    Your profile shows the verified badge<template
                        v-if="expires"
                    >
                        until {{ expires }}. We remind you to renew before
                        then</template
                    >.
                </p>
                <p v-else-if="inReview" class="mt-2">
                    Our team has your documents. We will email you with the
                    outcome.
                </p>
                <RichText
                    v-if="message && status !== 'verified'"
                    class="mt-3 rounded-lg bg-warn-soft p-3 text-sm leading-relaxed"
                    lead="From our team:"
                    :text="message"
                />
            </section>

            <section>
                <h2 class="font-semibold">Your documents</h2>
                <p class="mt-1 text-sm leading-relaxed text-muted-foreground">
                    Stored privately and seen only by you and our verification
                    team. Please do not upload client records or a full ID
                    document.
                </p>
                <ul v-if="documents.length" class="mt-4 divide-y border-y">
                    <li
                        v-for="row in documents"
                        :key="row.uuid"
                        class="flex flex-wrap items-center justify-between gap-3 py-3"
                    >
                        <span>
                            <a
                                :href="`/documents/${row.uuid}`"
                                class="link break-all"
                                >{{ row.name }}</a
                            >
                            <span class="block text-sm text-muted-foreground"
                                >{{ row.type }}, {{ row.size }},
                                {{ row.date }}</span
                            >
                        </span>
                        <ConfirmButton
                            v-if="row.can_delete"
                            variant="ghost"
                            size="sm"
                            title="Delete this document?"
                            :description="`${row.name} will be removed for good.`"
                            confirm="Delete"
                            method="delete"
                            :url="`/practice/verification/documents/${row.uuid}`"
                            >Delete</ConfirmButton
                        >
                    </li>
                </ul>
                <form
                    class="mt-5 grid gap-4 rounded-xl bg-mist p-5"
                    @submit.prevent="upload"
                >
                    <SelectField
                        v-model="form.type"
                        label="Kind of document"
                        :options="documentTypes"
                        :error="form.errors.type"
                    />
                    <div class="grid gap-1.5">
                        <label for="document" class="text-sm font-medium"
                            >File</label
                        >
                        <input
                            id="document"
                            ref="input"
                            type="file"
                            accept="application/pdf,image/jpeg,image/png"
                            class="text-sm file:mr-3 file:h-9 file:cursor-pointer file:rounded-md file:border file:border-solid file:border-input/60 file:bg-card file:px-3 file:font-medium"
                            aria-describedby="document-hint"
                            @change="pick"
                        />
                        <p
                            id="document-hint"
                            class="text-xs text-muted-foreground"
                        >
                            PDF, JPG or PNG up to 10 MB.
                        </p>
                        <p
                            v-if="form.errors.file"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ form.errors.file }}
                        </p>
                    </div>
                    <Button
                        type="submit"
                        variant="outline"
                        class="justify-self-start"
                        :disabled="!form.file || form.processing"
                        >{{ form.processing ? 'Uploading…' : 'Upload' }}</Button
                    >
                </form>
            </section>

            <section v-if="!inReview && status !== 'verified'">
                <ul
                    v-if="missing.length"
                    class="mb-4 list-disc space-y-1 rounded-xl bg-warn-soft p-4 pl-8 text-sm"
                >
                    <li v-for="item in missing" :key="item">{{ item }}</li>
                </ul>
                <FormErrors class="mb-4" />
                <Button size="lg" :disabled="missing.length > 0" @click="submit"
                    >Send for verification</Button
                >
            </section>
        </div>
    </SetupFrame>
</template>
