<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SlotPicker from '@/components/marketplace/SlotPicker.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import Modal from '@/components/site/Modal.vue';
import { Button } from '@/components/ui/button';
import type { TherapistBooking } from '@/types';

/** What the practitioner can do now, given where the booking stands. */
const props = defineProps<{ booking: TherapistBooking; brief?: boolean }>();
const url = computed(() => `/practice/bookings/${props.booking.reference}`);
const isSending = ref(false);
const isMoving = ref(false);
const start = ref<string | null>(null);
const is = (...statuses: string[]) => statuses.includes(props.booking.status);
const source = computed(
    () =>
        `/therapists/${props.booking.slug}/availability?service=${props.booking.service_id}&mode=${props.booking.mode}` +
        (props.booking.location_id
            ? `&location=${props.booking.location_id}`
            : ''),
);

const act = (action: string, data: Record<string, string> = {}) =>
    router.post(
        url.value,
        { action, ...data },
        {
            preserveScroll: true,
            onStart: () => (isSending.value = true),
            onFinish: () => (isSending.value = false),
            onSuccess: () => (isMoving.value = false),
        },
    );
</script>

<template>
    <div class="flex flex-wrap gap-2">
        <template v-if="is('pending')">
            <Button size="sm" :disabled="isSending" @click="act('confirm')"
                >Confirm</Button
            >
            <ConfirmButton
                size="sm"
                title="Decline this request?"
                description="The client will be told by email, and the time opens again."
                reason="Message to the client"
                confirm="Decline"
                :url="url"
                :data="{ action: 'decline' }"
                >Decline</ConfirmButton
            >
        </template>
        <template v-if="is('reschedule_requested')">
            <Button
                size="sm"
                :disabled="isSending"
                @click="act('approve_reschedule')"
                >Accept new time</Button
            >
            <Button
                size="sm"
                variant="outline"
                :disabled="isSending"
                @click="act('decline_reschedule')"
                >Keep the old time</Button
            >
        </template>
        <template v-if="!brief">
            <template
                v-if="is('confirmed', 'rescheduled') && booking.has_started"
            >
                <Button size="sm" :disabled="isSending" @click="act('complete')"
                    >Mark as completed</Button
                >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="isSending"
                    @click="act('no_show')"
                    >Client did not come</Button
                >
            </template>
            <template
                v-if="
                    is('pending', 'confirmed', 'rescheduled') &&
                    !booking.has_started
                "
            >
                <Button
                    v-if="booking.service_id"
                    size="sm"
                    variant="outline"
                    @click="isMoving = true"
                    >Move</Button
                >
                <ConfirmButton
                    v-if="!is('pending')"
                    size="sm"
                    title="Cancel this appointment?"
                    description="The client will be told by email."
                    reason="Message to the client"
                    confirm="Cancel appointment"
                    :url="url"
                    :data="{ action: 'cancel' }"
                    >Cancel appointment</ConfirmButton
                >
            </template>
        </template>
    </div>
    <Modal
        v-model:open="isMoving"
        wide
        title="Move this appointment"
        description="Please agree on the new time with the client first. We email them the change."
    >
        <div class="grid gap-5">
            <SlotPicker v-model="start" :source="source" />
            <FormErrors :keys="['starts_at']" />
            <Button
                class="justify-self-end"
                :disabled="!start || isSending"
                @click="start && act('reschedule', { starts_at: start })"
                >Move appointment</Button
            >
        </div>
    </Modal>
</template>
