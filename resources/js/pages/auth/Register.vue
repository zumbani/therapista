<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import CheckField from '@/components/form/CheckField.vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{ passwordRules: string; type: string }>();

defineOptions({
    layout: {
        title: 'Create your account',
        description:
            'You do not need an account to search, enquire or book as a client.',
    },
});

const form = useForm({
    account_type: props.type,
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    terms: false,
    privacy: false,
});
const isTherapist = computed(() => form.account_type === 'therapist');
const submit = () =>
    form.post('/register', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
</script>

<template>
    <Head title="Create your account" />

    <form class="grid gap-5" @submit.prevent="submit">
        <FormErrors />
        <ChoiceCards
            v-model="form.account_type"
            legend="I am here to"
            :options="[
                { value: 'client', label: 'Find support' },
                { value: 'therapist', label: 'List my practice' },
            ]"
            :error="form.errors.account_type"
        />
        <div class="grid gap-5 sm:grid-cols-2">
            <TextField
                v-model="form.first_name"
                label="First name"
                autocomplete="given-name"
                required
                :error="form.errors.first_name"
            />
            <TextField
                v-model="form.last_name"
                label="Surname"
                autocomplete="family-name"
                required
                :error="form.errors.last_name"
            />
        </div>
        <TextField
            v-model="form.email"
            label="Email address"
            type="email"
            autocomplete="username"
            required
            :error="form.errors.email"
        />
        <TextField
            v-model="form.phone"
            label="Mobile number"
            type="tel"
            autocomplete="tel"
            :optional="!isTherapist"
            :hint="
                isTherapist
                    ? 'For our team. It is only public if you choose to show it.'
                    : undefined
            "
            :error="form.errors.phone"
        />
        <TextField
            v-model="form.password"
            label="Password"
            type="password"
            autocomplete="new-password"
            required
            hint="At least 12 characters. A few unrelated words work well."
            :passwordrules="passwordRules"
            :error="form.errors.password"
        />
        <TextField
            v-model="form.password_confirmation"
            label="Password again"
            type="password"
            autocomplete="new-password"
            required
            :passwordrules="passwordRules"
            :error="form.errors.password_confirmation"
        />
        <div class="grid gap-3">
            <CheckField v-model="form.terms" :error="form.errors.terms">
                I accept the
                <a href="/terms" target="_blank" class="link">terms</a>.
            </CheckField>
            <CheckField v-model="form.privacy" :error="form.errors.privacy">
                I have read the
                <a href="/privacy" target="_blank" class="link"
                    >privacy policy</a
                >
                and agree to how my information is used.
            </CheckField>
        </div>
        <Button
            type="submit"
            size="lg"
            :disabled="form.processing"
            data-test="register-user-button"
            >Create account</Button
        >
        <p class="text-center text-sm text-muted-foreground">
            Already have an account?
            <TextLink href="/login">Log in</TextLink>
        </p>
    </form>
</template>
