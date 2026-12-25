<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import CheckField from '@/components/form/CheckField.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    topics: { key: string; label: string; mail: boolean; sms: boolean }[];
    smsAvailable: boolean;
}>();
const form = useForm({ topics: props.topics.map((topic) => ({ ...topic })) });
const save = () =>
    form.put('/settings/notifications', { preserveScroll: true });
</script>

<template>
    <Head title="Notification settings" />
    <h1 class="sr-only">Notification settings</h1>
    <form class="space-y-6" @submit.prevent="save">
        <Heading
            variant="small"
            title="Notifications"
            description="Choose what we send you. Messages about security, payments and verification are always sent."
        />
        <fieldset
            v-for="topic in form.topics"
            :key="topic.key"
            class="border-t pt-4"
        >
            <legend class="float-left mb-3 w-full font-medium">
                {{ topic.label }}
            </legend>
            <div class="clear-both flex gap-8">
                <CheckField v-model="topic.mail" label="Email" />
                <CheckField
                    v-if="smsAvailable"
                    v-model="topic.sms"
                    label="SMS"
                />
            </div>
        </fieldset>
        <Button type="submit" :disabled="form.processing">Save</Button>
    </form>
</template>
