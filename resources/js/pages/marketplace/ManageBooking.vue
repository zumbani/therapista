<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { CalendarPlus, CircleCheck, Clock } from '@lucide/vue';
import { computed, ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import SlotPicker from '@/components/marketplace/SlotPicker.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import Modal from '@/components/site/Modal.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import type { ClientBooking, Seo } from '@/types';

const props = defineProps<{
    booking: ClientBooking;
    justBooked: boolean;
    paymentNotice: string;
    signature: { signature?: string; expires?: string };
    review: { rating: number; status: string } | null;
    canReview: boolean;
    seo: Seo;
}>();

const isMoving = ref(false);
const newStart = ref<string | null>(null);
const reason = ref('');
const isSending = ref(false);
const base = computed(() => `/bookings/${props.booking.reference}`);
const query = computed(() =>
    new URLSearchParams(props.signature as Record<string, string>).toString(),
);
const action = (name: string) =>
    `${base.value}/${name}${query.value ? `?${query.value}` : ''}`;
const isPending = computed(() => props.booking.status === 'pending');

const reviewForm = useForm({
    rating: 5 as number | null,
    body: '',
    display_name: '',
});

function move() {
    router.post(
        action('reschedule'),
        { starts_at: newStart.value, reason: reason.value },
        {
            onStart: () => (isSending.value = true),
            onFinish: () => (isSending.value = false),
            onSuccess: () => (isMoving.value = false),
        },
    );
}

const details = computed(() =>
    [
        [
            'When',
            `${props.booking.date_label}, ${props.booking.time} to ${props.booking.end_time}`,
        ],
        ['Service', props.booking.service],
        [
            'How',
            [props.booking.mode_label, props.booking.channel]
                .filter(Boolean)
                .join(', '),
        ],
        ['Fee', props.booking.fee],
        [
            'Where',
            [
                props.booking.location_name,
                props.booking.address ?? props.booking.area,
            ]
                .filter(Boolean)
                .join(', '),
        ],
        ['Directions', props.booking.directions],
        ['Joining online', props.booking.online_instructions],
        ['Payment', props.booking.payment_arrangements],
        ['Reference', props.booking.reference],
    ].filter((row) => row[1]),
);
const formatted = new Set(['Directions', 'Joining online', 'Payment']);
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell max-w-3xl pt-10">
        <div
            v-if="justBooked"
            class="mb-8 flex gap-4 rounded-2xl p-6"
            :class="isPending ? 'bg-warn-soft' : 'bg-good-soft'"
            role="status"
        >
            <component
                :is="isPending ? Clock : CircleCheck"
                class="size-7 shrink-0"
                :class="isPending ? 'text-warn' : 'text-good'"
                aria-hidden="true"
            />
            <div>
                <p class="font-display text-2xl">
                    {{
                        isPending
                            ? 'Your request has been sent'
                            : 'Your appointment is confirmed'
                    }}
                </p>
                <p class="mt-1 leading-relaxed">
                    {{
                        isPending
                            ? `${booking.therapist.name} still has to confirm this time. We will email you as soon as they do.`
                            : 'We emailed you the details, with a link to change or cancel.'
                    }}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <h1 class="display text-3xl">Your appointment</h1>
            <StatusBadge
                :status="booking.status"
                :label="booking.status_label"
            />
        </div>
        <div class="mt-5 flex items-center gap-4">
            <PersonAvatar
                :name="booking.therapist.name"
                :photo="booking.therapist.photo"
                class="w-14"
            />
            <div>
                <p class="font-medium">
                    <Link
                        v-if="booking.therapist.slug"
                        :href="`/therapists/${booking.therapist.slug}`"
                        class="hover:underline"
                        >{{ booking.therapist.name }}</Link
                    ><template v-else>{{ booking.therapist.name }}</template>
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ booking.therapist.title }}
                </p>
            </div>
        </div>
        <FormErrors class="mt-5" />

        <p
            v-if="booking.proposed"
            class="mt-5 rounded-xl bg-warn-soft p-4 text-sm leading-relaxed"
        >
            <strong>New time requested: {{ booking.proposed.label }}.</strong>
            Your current time stays booked until the practitioner answers.
        </p>

        <dl class="mt-6 divide-y border-y">
            <div
                v-for="row in details"
                :key="row[0] ?? ''"
                class="grid gap-1 py-3 sm:grid-cols-[10rem_1fr]"
            >
                <dt class="text-muted-foreground">{{ row[0] }}</dt>
                <dd class="font-medium">
                    <RichText
                        v-if="formatted.has(row[0] ?? '')"
                        :text="row[1] ?? ''"
                    /><template v-else>{{ row[1] }}</template>
                </dd>
            </div>
        </dl>
        <RichText class="mt-4 text-sm leading-relaxed" :text="paymentNotice" />

        <div
            v-if="booking.is_upcoming"
            class="mt-6 flex flex-wrap items-center gap-3"
        >
            <Button
                v-if="booking.can_reschedule"
                variant="outline"
                @click="isMoving = true"
                ><CalendarPlus aria-hidden="true" />Change the time</Button
            >
            <ConfirmButton
                v-if="booking.can_cancel"
                title="Cancel this appointment?"
                :description="`${booking.therapist.name} will be told, and the time opens for someone else.`"
                reason="Reason"
                confirm="Cancel appointment"
                :url="action('cancel')"
                >Cancel appointment</ConfirmButton
            >
            <p v-if="!booking.can_cancel" class="text-sm text-muted-foreground">
                It is too late to cancel online, because this practitioner asks
                for {{ booking.cancel_notice_hours }} hours’ notice. Please
                contact them directly.
            </p>
        </div>

        <section v-if="canReview" class="panel mt-10">
            <h2 class="display text-2xl">How was your experience?</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Please do not describe your health or what you spoke about. Your
                review is public once our team has checked it.
            </p>
            <form
                class="mt-5 grid gap-5"
                @submit.prevent="
                    reviewForm.post(action('review'), { preserveScroll: true })
                "
            >
                <ChoiceCards
                    v-model="reviewForm.rating"
                    legend="Rating"
                    columns="grid-cols-2 sm:grid-cols-5"
                    :options="
                        [5, 4, 3, 2, 1].map((value) => ({
                            value,
                            label: `${value} out of 5`,
                        }))
                    "
                    :error="reviewForm.errors.rating"
                />
                <AreaField
                    no-links
                    v-model="reviewForm.body"
                    label="Your review"
                    :maxlength="1500"
                    required
                    :error="reviewForm.errors.body"
                />
                <TextField
                    v-model="reviewForm.display_name"
                    label="Name to show"
                    hint="A first name, initials or anything you like."
                    required
                    :error="reviewForm.errors.display_name"
                />
                <Button
                    type="submit"
                    class="justify-self-start"
                    :disabled="reviewForm.processing"
                    >Send review</Button
                >
            </form>
        </section>
        <p v-if="review" class="mt-8 text-sm text-muted-foreground">
            You gave {{ review.rating }} out of 5. Status: {{ review.status }}.
        </p>
    </div>

    <Modal
        v-model:open="isMoving"
        wide
        title="Choose a new time"
        :description="`You can move your appointment up to ${booking.reschedule_notice_hours} hours before it starts.`"
    >
        <div class="grid gap-5">
            <SlotPicker v-model="newStart" :source="action('availability')" />
            <AreaField
                no-links
                v-model="reason"
                label="Reason"
                optional
                :rows="2"
                :maxlength="500"
            />
            <FormErrors :keys="['starts_at']" />
            <Button
                class="justify-self-end"
                :disabled="!newStart || isSending"
                @click="move"
                >Use this time</Button
            >
        </div>
    </Modal>
</template>
