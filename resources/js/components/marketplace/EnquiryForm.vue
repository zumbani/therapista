<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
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

const user = usePage().props.auth.user;
const isSent = ref(false);
const form = useHumanForm(props.challenge, {
    name: user?.name ?? '',
    email: user?.email ?? '',
    phone: user?.phone ?? '',
    preferred_mode: null as string | null,
    practice_location_id: null as number | null,
    contact_method: 'email',
    message: '',
    consent: false,
});

const modes = computed(() => [
    ...(props.therapist.online ? [{ value: 'online', label: 'Online' }] : []),
    ...(props.therapist.in_person
        ? [{ value: 'in_person', label: 'Face-to-face' }]
        : []),
]);

const send = () =>
    form.post(`/therapists/${props.therapist.slug}/enquiries`, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('message', 'consent');
            isSent.value = true;
        },
    });
</script>

<template>
    <div v-if="isSent" class="rounded-xl bg-good-soft p-6" role="status">
        <p class="font-display text-xl">
            Your enquiry is with {{ therapist.name }}
        </p>
        <p class="mt-2 leading-relaxed">
            We sent a confirmation to your email address, and replies through
            Therapista go there too.
            <Link v-if="user" href="/account/enquiries" class="link"
                >You also find them in your account.</Link
            >
            If you do not hear back in a few working days, it is fine to contact
            someone else as well.
        </p>
        <Button variant="outline" class="mt-4" @click="isSent = false"
            >Send another message</Button
        >
    </div>
    <form v-else class="relative grid gap-5" @submit.prevent="send">
        <FormErrors />
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-1">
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
            <SelectField
                v-model="form.contact_method"
                label="How should they reply?"
                :options="[
                    { value: 'email', label: 'Email' },
                    { value: 'telephone', label: 'Telephone' },
                    { value: 'whatsapp', label: 'WhatsApp' },
                ]"
                :error="form.errors.contact_method"
            />
            <TextField
                v-model="form.phone"
                label="Telephone number"
                type="tel"
                autocomplete="tel"
                :optional="form.contact_method === 'email'"
                :error="form.errors.phone"
            />
            <SelectField
                v-if="modes.length > 1"
                v-model="form.preferred_mode"
                label="Consultation"
                placeholder="Either is fine"
                :options="modes"
            />
            <SelectField
                v-if="
                    therapist.locations.length > 1 &&
                    form.preferred_mode !== 'online'
                "
                v-model="form.practice_location_id"
                label="Practice location"
                placeholder="Any location"
                :options="
                    therapist.locations.map((item) => ({
                        value: item.id,
                        label: item.name,
                    }))
                "
            />
        </div>
        <AreaField
            no-links
            v-model="form.message"
            label="Your message"
            hint="A short reason and good times to reach you are enough. Please leave out detailed medical history."
            :maxlength="2000"
            :rows="5"
            required
            :error="form.errors.message"
        />
        <CheckField v-model="form.consent" :error="form.errors.consent">
            Send my details to {{ therapist.name }} so that they can reply. See
            our <Link href="/privacy" class="link">privacy policy</Link>.
        </CheckField>
        <HumanCheck
            v-model:company="form.company_website"
            v-model:token="form.turnstile_token"
            :challenge="challenge"
        />
        <Button
            type="submit"
            class="justify-self-start"
            :disabled="form.processing"
            >Send enquiry</Button
        >
    </form>
</template>
