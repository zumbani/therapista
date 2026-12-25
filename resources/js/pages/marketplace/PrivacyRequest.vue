<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AreaField from '@/components/form/AreaField.vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import HumanCheck from '@/components/form/HumanCheck.vue';
import TextField from '@/components/form/TextField.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import { useHumanForm } from '@/composables/useHumanForm';
import type { Challenge, Seo } from '@/types';

const props = defineProps<{
    officer: { name: string; email: string };
    client: { name: string; email: string } | null;
    challenge: Challenge;
    seo: Seo;
}>();
const form = useHumanForm(props.challenge, {
    name: props.client?.name ?? '',
    email: props.client?.email ?? '',
    type: 'access' as string | null,
    details: '',
});
const send = () =>
    form.post('/privacy-requests', {
        preserveScroll: true,
        onSuccess: () => form.reset('details'),
    });
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell max-w-3xl pt-12">
        <h1 class="display text-4xl">Your personal information</h1>
        <p class="mt-3 leading-relaxed text-muted-foreground">
            Under the Protection of Personal Information Act you may ask what we
            hold about you, and have it corrected or deleted. We answer within
            30 days and may first ask you to confirm who you are. Read more in
            our <Link href="/privacy" class="link">privacy policy</Link>.
        </p>
        <form class="panel relative mt-8 grid gap-6" @submit.prevent="send">
            <FormErrors />
            <ChoiceCards
                v-model="form.type"
                legend="What would you like us to do?"
                :options="[
                    { value: 'access', label: 'Send me a copy' },
                    { value: 'correction', label: 'Correct something' },
                    { value: 'deletion', label: 'Delete my information' },
                    {
                        value: 'objection',
                        label: 'Stop using it for a purpose',
                    },
                ]"
                :error="form.errors.type"
            />
            <div class="grid gap-5 sm:grid-cols-2">
                <TextField
                    v-model="form.name"
                    label="Your name"
                    autocomplete="name"
                    required
                    :error="form.errors.name"
                />
                <TextField
                    v-model="form.email"
                    label="Email address you used with us"
                    type="email"
                    autocomplete="email"
                    required
                    :error="form.errors.email"
                />
            </div>
            <AreaField
                v-model="form.details"
                label="Details"
                optional
                :maxlength="2000"
                :error="form.errors.details"
            />
            <HumanCheck
                v-model:company="form.company_website"
                v-model:token="form.turnstile_token"
                :challenge="challenge"
            />
            <Button
                type="submit"
                class="justify-self-start"
                :disabled="form.processing"
                >Send request</Button
            >
        </form>
        <p v-if="officer.email" class="mt-6 text-sm text-muted-foreground">
            Information officer: {{ officer.name }},
            <a :href="`mailto:${officer.email}`" class="link">{{
                officer.email
            }}</a>
        </p>
    </div>
</template>
