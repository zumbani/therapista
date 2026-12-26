<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { Mail, Phone } from '@lucide/vue';
import AreaField from '@/components/form/AreaField.vue';
import SelectField from '@/components/form/SelectField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type { Option } from '@/types';

const props = defineProps<{
    enquiry: {
        uuid: string;
        name: string;
        status: string;
        mode: string | null;
        email: string;
        phone: string | null;
        /** Left out for an administrator. */
        message: string | null;
        contact_method: string;
        location: string | null;
        received: string;
        is_spam: boolean;
        notes: { id: number; body: string; at: string }[];
        history: { label: string; at: string }[];
    };
    statuses: Option[];
}>();
const base = `/practice/enquiries/${props.enquiry.uuid}`;
const note = useForm({ body: '' });
const setStatus = (status: unknown) =>
    router.patch(base, { status: status as string }, { preserveScroll: true });
const addNote = () =>
    note.post(`${base}/notes`, {
        preserveScroll: true,
        onSuccess: () => note.reset(),
    });
</script>

<template>
    <PageShell :title="enquiry.name">
        <template #above>
            <Link href="/practice/enquiries" class="link text-sm"
                >All enquiries</Link
            >
        </template>
        <div
            v-if="enquiry.is_spam"
            class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-warn-soft p-4 text-sm"
        >
            This looked like spam, so we did not notify you.
            <Button
                size="sm"
                variant="outline"
                @click="router.post(`${base}/not-spam`)"
                >It is not spam</Button
            >
        </div>
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="grid gap-6">
                <section class="panel">
                    <p class="text-sm text-muted-foreground">
                        {{ enquiry.received }}
                    </p>
                    <p
                        v-if="enquiry.message === null"
                        class="mt-3 rounded-xl bg-mist p-5"
                    >
                        The message and the private notes are hidden while you
                        are signed in as the therapist.
                    </p>
                    <RichText
                        v-else
                        class="mt-3 rounded-xl bg-mist p-5 leading-relaxed"
                        :text="enquiry.message"
                        no-links
                    />
                    <div
                        v-if="enquiry.message !== null"
                        class="mt-5 flex flex-wrap gap-3"
                    >
                        <Button as-child
                            ><a :href="`mailto:${enquiry.email}`"
                                ><Mail aria-hidden="true" />Reply by email</a
                            ></Button
                        >
                        <Button v-if="enquiry.phone" variant="outline" as-child
                            ><a
                                :href="`tel:${enquiry.phone.replace(/\s/g, '')}`"
                                ><Phone aria-hidden="true" />{{
                                    enquiry.phone
                                }}</a
                            ></Button
                        >
                    </div>
                </section>

                <section v-if="enquiry.message !== null" class="panel">
                    <h2 class="font-semibold">Private notes</h2>
                    <p class="text-sm text-muted-foreground">
                        Only you see these. They are for practical follow-up,
                        not clinical records.
                    </p>
                    <ul class="mt-3 divide-y">
                        <li
                            v-for="item in enquiry.notes"
                            :key="item.id"
                            class="flex items-start justify-between gap-3 py-3"
                        >
                            <div>
                                <RichText :text="item.body" />
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ item.at }}</span
                                >
                            </div>
                            <ConfirmButton
                                variant="ghost"
                                size="sm"
                                title="Delete this note?"
                                description="This cannot be undone."
                                confirm="Delete"
                                method="delete"
                                :url="`${base}/notes/${item.id}`"
                                >Delete</ConfirmButton
                            >
                        </li>
                    </ul>
                    <form class="mt-3 grid gap-3" @submit.prevent="addNote">
                        <AreaField
                            v-model="note.body"
                            label="New note"
                            :rows="3"
                            :maxlength="2000"
                            :error="note.errors.body"
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            class="justify-self-start"
                            :disabled="note.processing || !note.body.trim()"
                            >Add note</Button
                        >
                    </form>
                </section>
            </div>
            <aside class="panel grid content-start gap-6 text-sm">
                <SelectField
                    v-if="enquiry.message !== null"
                    label="Status"
                    :model-value="enquiry.status"
                    :options="statuses"
                    @update:model-value="setStatus"
                />
                <dl class="grid gap-3">
                    <div>
                        <dt class="text-muted-foreground">Email</dt>
                        <dd class="break-all">{{ enquiry.email }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Reply by</dt>
                        <dd>{{ enquiry.contact_method }}</dd>
                    </div>
                    <div v-if="enquiry.mode">
                        <dt class="text-muted-foreground">Consultation</dt>
                        <dd>{{ enquiry.mode }}</dd>
                    </div>
                    <div v-if="enquiry.location">
                        <dt class="text-muted-foreground">Location</dt>
                        <dd>{{ enquiry.location }}</dd>
                    </div>
                </dl>
                <div v-if="enquiry.history.length">
                    <h2 class="font-semibold">History</h2>
                    <ul class="mt-2 space-y-1 text-muted-foreground">
                        <li
                            v-for="(row, index) in enquiry.history"
                            :key="index"
                        >
                            {{ row.label }}, {{ row.at }}
                        </li>
                    </ul>
                </div>
            </aside>
        </div>
    </PageShell>
</template>
