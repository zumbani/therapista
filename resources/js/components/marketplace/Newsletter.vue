<script setup lang="ts">
import CheckField from '@/components/form/CheckField.vue';
import HumanCheck from '@/components/form/HumanCheck.vue';
import TextField from '@/components/form/TextField.vue';
import { Button } from '@/components/ui/button';
import { useHumanForm } from '@/composables/useHumanForm';
import type { Challenge } from '@/types';

const props = defineProps<{ challenge: Challenge }>();
const form = useHumanForm(props.challenge, { email: '', consent: false });
const send = () =>
    form.post('/newsletter', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
</script>

<template>
    <form class="relative grid gap-4" @submit.prevent="send">
        <div class="flex flex-wrap items-start gap-3">
            <TextField
                v-model="form.email"
                class="min-w-60 flex-1"
                label="Email address"
                type="email"
                autocomplete="email"
                required
                :error="form.errors.email"
            />
            <Button type="submit" class="mt-6.5" :disabled="form.processing"
                >Subscribe</Button
            >
        </div>
        <CheckField
            v-model="form.consent"
            label="Send me the Therapista newsletter. I can unsubscribe at any time."
            :error="form.errors.consent"
        />
        <HumanCheck
            v-model:company="form.company_website"
            v-model:token="form.turnstile_token"
            :challenge="challenge"
        />
    </form>
</template>
