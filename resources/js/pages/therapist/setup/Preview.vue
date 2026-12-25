<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import { ref } from 'vue';
import TherapistCard from '@/components/marketplace/TherapistCard.vue';
import { Button } from '@/components/ui/button';
import SetupFrame from '@/layouts/SetupFrame.vue';
import type { Setup, TherapistCard as Card, TherapistProfile } from '@/types';

const props = defineProps<{
    setup: Setup;
    therapist: TherapistProfile;
    card: Card;
    missing: string[];
    isListed: boolean;
    publicUrl: string | null;
}>();
const isSending = ref(false);
const submit = () =>
    router.post(
        '/practice/setup/submit',
        {},
        {
            onStart: () => (isSending.value = true),
            onFinish: () => (isSending.value = false),
        },
    );
</script>

<template>
    <SetupFrame
        :setup="setup"
        step="preview"
        title="Preview"
        description="This is how clients see you in search results."
        :error-keys="['submit']"
        no-next
    >
        <div class="max-w-2xl" inert>
            <TherapistCard :therapist="props.card" />
        </div>
        <Button variant="outline" class="mt-5" as-child
            ><a :href="`/therapists/${card.slug}`" target="_blank"
                >Open the full profile<ExternalLink aria-hidden="true" /></a
        ></Button>

        <div v-if="missing.length" class="mt-8 rounded-xl bg-warn-soft p-5">
            <h2 class="font-semibold">Before you can submit</h2>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                <li v-for="item in missing" :key="item">{{ item }}</li>
            </ul>
        </div>
        <div class="mt-8 border-t pt-6">
            <Button
                v-if="!setup.submitted"
                size="lg"
                :disabled="missing.length > 0 || isSending"
                @click="submit"
                >Submit my profile</Button
            >
            <p v-else-if="isListed">
                Your profile is live. Changes show straight away.
            </p>
            <p v-else>
                Your profile is submitted but not listed yet.
                <Link href="/practice" class="link">See what is left</Link>
            </p>
            <p
                v-if="!setup.submitted"
                class="mt-3 text-sm text-muted-foreground"
            >
                Next you choose a package and send your documents. You can still
                change everything afterwards.
            </p>
        </div>
    </SetupFrame>
</template>
