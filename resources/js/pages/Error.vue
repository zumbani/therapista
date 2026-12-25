<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{ status: number; message?: string | null }>();

const content = computed(
    () =>
        (
            {
                403: [
                    'You cannot open this page',
                    'Your account does not have access to it. If you followed a link from an email, it may have expired.',
                ],
                404: [
                    'We cannot find that page',
                    'It may have moved, or the address may have a small mistake in it.',
                ],
                419: [
                    'This page was open for too long',
                    'Go back, reload the page and try again.',
                ],
                429: [
                    'Too many attempts',
                    'Please wait a minute and try again.',
                ],
                503: [
                    'We are busy with maintenance',
                    'Therapista will be back shortly.',
                ],
            } as Record<number, string[]>
        )[props.status] ?? [
            'Something went wrong on our side',
            'We have been told about it. Please try again in a few minutes.',
        ],
);
</script>

<template>
    <Head :title="content[0]" />
    <div class="shell max-w-2xl py-24 text-center">
        <h1 class="display text-4xl">{{ content[0] }}</h1>
        <p class="mt-4 leading-relaxed text-muted-foreground">
            {{ message || content[1] }}
        </p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <Button as-child><Link href="/">Go to the homepage</Link></Button>
            <Button variant="outline" as-child
                ><Link href="/therapists">Find a therapist</Link></Button
            >
        </div>
    </div>
</template>
