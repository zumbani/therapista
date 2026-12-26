<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Mail } from '@lucide/vue';
import Conversation from '@/components/enquiries/Conversation.vue';
import EmergencyNotice from '@/components/site/EmergencyNotice.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type { EnquiryConversation } from '@/types';

const props = defineProps<{ enquiry: EnquiryConversation }>();
const base = `/account/enquiries/${props.enquiry.uuid}`;
</script>

<template>
    <PageShell :title="enquiry.therapist" narrow>
        <template #above>
            <Link href="/account/enquiries" class="link text-sm"
                >All enquiries</Link
            >
        </template>
        <template #actions>
            <Button v-if="enquiry.profile_url" variant="outline" as-child
                ><Link :href="enquiry.profile_url">View profile</Link></Button
            >
            <Button
                variant="outline"
                @click="router.patch(base, { unread: true })"
                ><Mail aria-hidden="true" />Mark as unread</Button
            >
        </template>
        <Conversation
            :messages="enquiry.messages"
            :client="enquiry.client"
            :therapist="enquiry.therapist"
            viewer="client"
            :reply-url="enquiry.can_reply ? `${base}/replies` : undefined"
        />
        <EmergencyNotice class="mt-6" />
    </PageShell>
</template>
