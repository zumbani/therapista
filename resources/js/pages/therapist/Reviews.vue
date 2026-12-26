<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Modal from '@/components/site/Modal.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

type Review = {
    id: number;
    name: string;
    rating: number;
    body: string;
    status: string;
    status_label: string;
    date: string;
    response: string | null;
    response_status: string | null;
};
defineProps<{ average: number | null; reviews: Paginated<Review> }>();

const isOpen = ref(false);
const answering = ref<Review | null>(null);
const form = useForm({ response: '' });

function open(review: Review) {
    answering.value = review;
    form.response = review.response ?? '';
    isOpen.value = true;
}

const send = () =>
    form.post(`/practice/reviews/${answering.value?.id}/respond`, {
        preserveScroll: true,
        onSuccess: () => (isOpen.value = false),
    });
</script>

<template>
    <PageShell
        title="Reviews"
        description="Only clients who booked through Therapista can review you, and our team checks every review before it shows."
        narrow
    >
        <p v-if="average" class="mb-5 text-lg">
            <strong>{{ average }} out of 5</strong> from
            {{ reviews.total }}
            {{ reviews.total === 1 ? 'review' : 'reviews' }}
        </p>
        <ul v-if="reviews.data.length" class="divide-y border-y">
            <li v-for="row in reviews.data" :key="row.id" class="py-5">
                <p class="flex flex-wrap items-center gap-3">
                    <strong>{{ row.name }}</strong>
                    <span>{{ row.rating }} out of 5</span>
                    <span class="text-sm text-muted-foreground">{{
                        row.date
                    }}</span>
                    <StatusBadge
                        v-if="row.status !== 'approved'"
                        :status="row.status"
                        :label="row.status_label"
                    />
                </p>
                <RichText
                    class="mt-2 leading-relaxed"
                    :text="row.body"
                    no-links
                />
                <RichText
                    v-if="row.response"
                    class="mt-3 rounded-lg bg-mist p-3 text-sm"
                    :lead="
                        row.response_status
                            ? `Your response (${row.response_status.toLowerCase()}):`
                            : 'Your response:'
                    "
                    :text="row.response"
                />
                <div
                    v-if="row.status === 'approved'"
                    class="mt-3 flex flex-wrap gap-2"
                >
                    <Button size="sm" variant="outline" @click="open(row)">{{
                        row.response ? 'Change response' : 'Respond'
                    }}</Button>
                    <ConfirmButton
                        size="sm"
                        variant="ghost"
                        title="Dispute this review"
                        description="The review is hidden while our team looks at it."
                        reason="What is wrong with it?"
                        reason-required
                        confirm="Send"
                        :destructive="false"
                        :url="`/practice/reviews/${row.id}/dispute`"
                        >Dispute</ConfirmButton
                    >
                </div>
            </li>
        </ul>
        <EmptyState
            v-else
            title="No reviews yet"
            text="Clients are asked for a review after a completed appointment."
        />
        <Pager :page="reviews" class="mt-8" />
        <Modal
            v-model:open="isOpen"
            title="Respond to this review"
            description="Keep it general. Even confirming that someone is your client can breach confidentiality."
        >
            <form class="grid gap-4" @submit.prevent="send">
                <AreaField
                    v-model="form.response"
                    label="Your response"
                    :maxlength="1000"
                    :error="form.errors.response"
                />
                <FormErrors />
                <Button type="submit" :disabled="form.processing"
                    >Send for checking</Button
                >
            </form>
        </Modal>
    </PageShell>
</template>
