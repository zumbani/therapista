<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { CircleAlert, Clock, MailCheck, Send } from '@lucide/vue';
import { computed } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import RichText from '@/components/site/RichText.vue';
import { Button } from '@/components/ui/button';
import type { EnquiryMessage } from '@/types';

/** The messages of an enquiry, and a box to answer. Both sides use it. */
const props = defineProps<{
    messages: EnquiryMessage[];
    client: string;
    therapist: string;
    viewer: 'client' | 'therapist';
    /** Left out where nobody can answer. */
    replyUrl?: string;
}>();

const form = useForm({ body: '' });
const isClient = computed(() => props.viewer === 'client');
const other = computed(() => (isClient.value ? props.therapist : props.client));
const send = () =>
    form.post(props.replyUrl!, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
const emails = {
    sending: { icon: Clock, text: 'Sending the email' },
    sent: { icon: MailCheck, text: 'Email sent through Therapista' },
    failed: {
        icon: CircleAlert,
        text: 'The email could not be delivered. Please contact the client another way.',
    },
};
</script>

<template>
    <section class="panel p-0!">
        <ol class="divide-y">
            <li
                v-for="message in messages"
                :key="message.id"
                class="flex gap-4 p-5 sm:p-6"
            >
                <PersonAvatar
                    :name="message.from_client ? client : therapist"
                    class="size-10 shrink-0 rounded-full! text-sm!"
                />
                <div class="min-w-0 flex-1">
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-x-4"
                    >
                        <h2 class="font-semibold">
                            {{
                                message.from_client === isClient ? 'You' : other
                            }}
                        </h2>
                        <span class="text-xs text-muted-foreground">{{
                            message.at
                        }}</span>
                    </div>
                    <RichText
                        class="mt-2 leading-relaxed"
                        :text="message.body"
                        :no-links="message.from_client"
                    />
                    <p
                        v-if="message.email && !isClient"
                        class="mt-3 flex items-center gap-1.5 text-xs"
                        :class="
                            message.email === 'failed'
                                ? 'text-destructive'
                                : 'text-muted-foreground'
                        "
                    >
                        <component
                            :is="emails[message.email].icon"
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />{{ emails[message.email].text }}
                    </p>
                    <p
                        v-else-if="message.email"
                        class="mt-3 text-xs text-muted-foreground"
                    >
                        Sent through Therapista
                    </p>
                </div>
            </li>
        </ol>
        <form
            v-if="replyUrl"
            class="grid gap-4 border-t bg-mist/50 p-5 sm:p-6"
            @submit.prevent="send"
        >
            <AreaField
                v-model="form.body"
                :label="`Reply to ${other}`"
                :hint="
                    isClient
                        ? 'Please leave out detailed medical history.'
                        : 'We email your reply to the client and show that it was sent through Therapista. Your own email address stays private.'
                "
                :rows="5"
                :maxlength="isClient ? 2000 : 5000"
                :no-links="isClient"
                :error="form.errors.body"
            />
            <Button
                type="submit"
                class="justify-self-start"
                :disabled="form.processing || !form.body?.trim()"
                ><Send aria-hidden="true" />Send reply</Button
            >
        </form>
    </section>
</template>
