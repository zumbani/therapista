<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import HumanCheck from '@/components/form/HumanCheck.vue';
import TextField from '@/components/form/TextField.vue';
import BookingPicker from '@/components/marketplace/BookingPicker.vue';
import type { BookingChoice } from '@/components/marketplace/BookingPicker.vue';
import MedicalAidNotice from '@/components/marketplace/MedicalAidNotice.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import { longDate } from '@/lib/dates';
import type { Challenge, Mode, Seo, TherapistProfile } from '@/types';

const props = defineProps<{
    therapist: TherapistProfile;
    preselect: {
        service: number | null;
        mode: string | null;
        location: number | null;
        starts_at: string | null;
    };
    client: {
        first_name: string;
        last_name: string;
        email: string;
        phone: string | null;
    } | null;
    paymentNotice: string;
    challenge: Challenge;
    seo: Seo;
}>();

const choice = ref<BookingChoice>({
    service: props.preselect.service,
    mode: props.preselect.mode as Mode | null,
    location: props.preselect.location,
    channel: null,
    starts_at: props.preselect.starts_at,
});
const form = useForm({
    first_name: props.client?.first_name ?? '',
    last_name: props.client?.last_name ?? '',
    email: props.client?.email ?? '',
    phone: props.client?.phone ?? '',
    message: '',
    terms: false,
    company_website: '',
    turnstile_token: '',
    form_started: props.challenge.started,
});
const picker = ref(0);

const service = computed(() =>
    props.therapist.services.find((item) => item.id === choice.value.service),
);
const offer = computed(() =>
    service.value?.modes.find((item) => item.mode === choice.value.mode),
);
const location = computed(() =>
    props.therapist.locations.find((item) => item.id === choice.value.location),
);
const channel = computed(() =>
    offer.value?.channels.find((item) => item.value === choice.value.channel),
);
const isComplete = computed(
    () =>
        !!choice.value.starts_at &&
        (choice.value.mode === 'in_person' || !!choice.value.channel),
);
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

// Someone else can take the time while this form is open, so load the times again.
watch(
    () => errors.value.form,
    (message) => {
        if (message) {
            choice.value = { ...choice.value, starts_at: null };
            picker.value++;
        }
    },
);

const submit = () =>
    form
        .transform((data) => ({
            ...data,
            service_id: choice.value.service,
            mode: choice.value.mode,
            location_id: choice.value.location,
            channel: choice.value.channel,
            starts_at: choice.value.starts_at,
        }))
        .post(`/therapists/${props.therapist.slug}/book`, {
            preserveScroll: 'errors',
        });
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-8">
        <Link :href="`/therapists/${therapist.slug}`" class="link text-sm"
            >Back to profile</Link
        >
        <div class="mt-4 flex items-center gap-4">
            <PersonAvatar
                :name="therapist.name"
                :photo="therapist.photo"
                class="w-16"
            />
            <div>
                <h1 class="display text-3xl">Book with {{ therapist.name }}</h1>
                <p class="text-muted-foreground">{{ therapist.title }}</p>
            </div>
        </div>

        <form
            class="relative mt-8 grid gap-10 lg:grid-cols-[minmax(0,1fr)_22rem]"
            @submit.prevent="submit"
        >
            <div class="grid content-start gap-10">
                <FormErrors />
                <section>
                    <h2 class="display mb-5 text-2xl">Choose a time</h2>
                    <BookingPicker
                        :key="picker"
                        v-model="choice"
                        :therapist="therapist"
                        with-channel
                        :errors="errors"
                    />
                </section>
                <section v-if="isComplete">
                    <h2 class="display mb-5 text-2xl">Your details</h2>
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
                            autocomplete="tel"
                            required
                            :error="form.errors.phone"
                        />
                        <AreaField
                            no-links
                            v-model="form.message"
                            class="sm:col-span-2"
                            label="Message"
                            optional
                            :maxlength="1000"
                            hint="Only what the practitioner needs before the session. Please leave out detailed medical history."
                            :error="form.errors.message"
                        />
                    </div>
                </section>
            </div>

            <aside class="self-start lg:sticky lg:top-24">
                <div class="panel">
                    <h2 class="display text-xl">Your appointment</h2>
                    <dl class="mt-4 grid gap-3 text-sm">
                        <div>
                            <dt class="text-muted-foreground">Service</dt>
                            <dd class="font-medium">
                                {{ service?.name ?? 'Not chosen yet' }}
                            </dd>
                        </div>
                        <div v-if="offer">
                            <dt class="text-muted-foreground">How</dt>
                            <dd class="font-medium">
                                <template v-if="offer.mode === 'online'">{{
                                    channel?.label ?? 'Online'
                                }}</template
                                ><template v-else
                                    >Face-to-face{{
                                        location ? ` at ${location.name}` : ''
                                    }}</template
                                >
                            </dd>
                        </div>
                        <div v-if="choice.starts_at">
                            <dt class="text-muted-foreground">When</dt>
                            <dd class="font-medium">
                                {{ longDate(choice.starts_at.slice(0, 10)) }} at
                                {{ choice.starts_at.slice(11, 16) }}
                            </dd>
                        </div>
                        <div v-if="offer">
                            <dt class="text-muted-foreground">Fee</dt>
                            <dd class="font-medium">
                                {{ offer.fee }} for {{ offer.duration }} minutes
                            </dd>
                        </div>
                    </dl>
                    <RichText
                        class="mt-4 text-sm leading-relaxed"
                        :text="paymentNotice"
                    />
                    <p
                        v-if="therapist.policies"
                        class="mt-2 text-sm leading-relaxed text-muted-foreground"
                    >
                        Free to cancel up to
                        {{ therapist.policies.cancel_notice_hours }} hours
                        before.
                    </p>
                    <RichText
                        v-if="therapist.policies?.text"
                        class="mt-2 text-sm leading-relaxed text-muted-foreground"
                        :text="therapist.policies.text"
                    />
                    <template v-if="isComplete">
                        <CheckField
                            v-model="form.terms"
                            class="mt-4"
                            :error="form.errors.terms"
                        >
                            I accept the
                            <a href="/terms" target="_blank" class="link"
                                >booking terms</a
                            >
                            and agree that my details are shared with
                            {{ therapist.name }}.
                        </CheckField>
                        <HumanCheck
                            v-model:company="form.company_website"
                            v-model:token="form.turnstile_token"
                            :challenge="challenge"
                        />
                        <Button
                            type="submit"
                            class="mt-5 w-full"
                            :disabled="form.processing"
                            >{{
                                therapist.policies?.instant
                                    ? 'Confirm booking'
                                    : 'Request booking'
                            }}</Button
                        >
                    </template>
                </div>
                <MedicalAidNotice
                    v-if="service?.accepts_medical_aid"
                    class="mt-5"
                />
            </aside>
        </form>
    </div>
</template>
