<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Conversation from '@/components/enquiries/Conversation.vue';
import EmergencyNotice from '@/components/site/EmergencyNotice.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import type { EnquiryConversation, Seo } from '@/types';

/** For a client without an account, who comes from the link in an email. */
const props = defineProps<{
    enquiry: EnquiryConversation;
    signature: { signature: string; expires: string };
    seo: Seo;
}>();
const query = new URLSearchParams(props.signature).toString();
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell max-w-3xl pt-10">
        <h1 class="display text-4xl">
            Your enquiry to {{ enquiry.therapist }}
        </h1>
        <p class="mt-3 mb-6 leading-relaxed text-muted-foreground">
            <Link href="/register" class="link">Create an account</Link> with
            the same email address to keep all your enquiries in one place.
        </p>
        <Conversation
            :messages="enquiry.messages"
            :client="enquiry.client"
            :therapist="enquiry.therapist"
            viewer="client"
            :reply-url="
                enquiry.can_reply
                    ? `/enquiries/${enquiry.uuid}/replies?${query}`
                    : undefined
            "
        />
        <EmergencyNotice class="mt-6" />
    </div>
</template>
