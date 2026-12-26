<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { Link, usePage } from '@inertiajs/vue3';
import AreaField from '@/components/form/AreaField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import HumanCheck from '@/components/form/HumanCheck.vue';
import TextField from '@/components/form/TextField.vue';
import EmergencyNotice from '@/components/site/EmergencyNotice.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import { useHumanForm } from '@/composables/useHumanForm';
import { useContent } from '@/composables/useContent';
import type { Challenge, Seo, SiteContent } from '@/types';

const props = defineProps<{
    content: SiteContent;
    email: string;
    phone: string;
    challenge: Challenge;
    seo: Seo;
}>();
const { text } = useContent(() => props.content);
const user = usePage().props.auth.user;
const form = useHumanForm(props.challenge, {
    name: user?.name ?? '',
    email: user?.email ?? '',
    subject: '',
    message: '',
});
const send = () =>
    form.post('/contact', {
        preserveScroll: true,
        onSuccess: () => form.reset('subject', 'message'),
    });
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell grid gap-12 pt-12 lg:grid-cols-[1.3fr_1fr]">
        <div>
            <h1 class="display text-4xl">{{ text('intro.heading') }}</h1>
            <RichText
                class="mt-3 max-w-xl leading-relaxed text-muted-foreground"
                :text="text('intro.text')"
            />
            <form class="relative mt-8 grid gap-5" @submit.prevent="send">
                <FormErrors />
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
                        label="Email address"
                        type="email"
                        autocomplete="email"
                        required
                        :error="form.errors.email"
                    />
                </div>
                <TextField
                    v-model="form.subject"
                    label="Subject"
                    required
                    :error="form.errors.subject"
                />
                <AreaField
                    no-links
                    v-model="form.message"
                    label="Message"
                    :rows="6"
                    :maxlength="3000"
                    required
                    :error="form.errors.message"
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
                    >Send message</Button
                >
            </form>
        </div>
        <aside class="grid content-start gap-6">
            <EmergencyNotice />
            <div class="panel">
                <h2 class="font-semibold">{{ text('other.heading') }}</h2>
                <RichText
                    v-if="text('other.text')"
                    class="mt-3 text-sm leading-relaxed"
                    :text="text('other.text')"
                />
                <p v-if="email" class="mt-3">
                    <a :href="`mailto:${email}`" class="link">{{ email }}</a>
                </p>
                <p v-if="phone" class="mt-2">
                    <a :href="`tel:${phone.replace(/\s/g, '')}`" class="link">{{
                        phone
                    }}</a>
                </p>
                <p class="mt-4 text-sm leading-relaxed text-muted-foreground">
                    To see, correct or delete your personal information, use the
                    <Link href="/privacy-requests" class="link"
                        >information request form</Link
                    >.
                </p>
            </div>
        </aside>
    </div>
</template>
