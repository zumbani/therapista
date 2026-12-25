<script setup lang="ts">
import { CircleAlert } from '@lucide/vue';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** The message for rules that do not belong to one field. */
const props = defineProps<{ keys?: string[] }>();
const page = usePage();
const message = computed(() =>
    ['form', ...(props.keys ?? [])]
        .map((key) => page.props.errors?.[key])
        .find(Boolean),
);
</script>

<template>
    <p
        v-if="message"
        class="flex gap-2 rounded-lg bg-bad-soft p-3 text-sm"
        role="alert"
    >
        <CircleAlert class="mt-0.5 size-4 shrink-0 text-destructive" />
        {{ message }}
    </p>
</template>
