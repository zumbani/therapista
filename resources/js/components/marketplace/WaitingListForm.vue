<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import CheckField from '@/components/form/CheckField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import HumanCheck from '@/components/form/HumanCheck.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import { Button } from '@/components/ui/button';
import { useHumanForm } from '@/composables/useHumanForm';
import type { Challenge, TherapistProfile } from '@/types';

const props = defineProps<{
    therapist: TherapistProfile;
    challenge: Challenge;
}>();
const emit = defineEmits<{ done: [] }>();
const user = usePage().props.auth.user;
const form = useHumanForm(props.challenge, {
    name: user?.name ?? '',
    email: user?.email ?? '',
    phone: user?.phone ?? '',
    preferred_mode: null as string | null,
    consent: false,
});
const send = () =>
    form.post(`/therapists/${props.therapist.slug}/waiting-list`, {
        preserveScroll: true,
        onSuccess: () => emit('done'),
    });
</script>

<template>
    <form class="relative grid gap-4" @submit.prevent="send">
        <FormErrors />
        <TextField
            v-model="form.name"
            label="Your name"
            autocomplete="name"
            required
            :error="form.errors.name"
        />
        <TextField
            v-model="form.email"
            label="Email address"
            type="email"
            autocomplete="email"
            required
            :error="form.errors.email"
        />
        <TextField
            v-model="form.phone"
            label="Telephone number"
            type="tel"
            optional
            autocomplete="tel"
            :error="form.errors.phone"
        />
        <SelectField
            v-if="therapist.online && therapist.in_person"
            v-model="form.preferred_mode"
            label="Consultation"
            placeholder="Either is fine"
            :options="[
                { value: 'online', label: 'Online' },
                { value: 'in_person', label: 'Face-to-face' },
            ]"
        />
        <CheckField
            v-model="form.consent"
            :label="`Share my details with ${therapist.name} and email me when there is space.`"
            :error="form.errors.consent"
        />
        <HumanCheck
            v-model:company="form.company_website"
            v-model:token="form.turnstile_token"
            :challenge="challenge"
        />
        <Button type="submit" :disabled="form.processing"
            >Join the waiting list</Button
        >
    </form>
</template>
