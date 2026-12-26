<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/site/PageHeader.vue';

/** Heading and margins for every signed-in page. */
defineProps<{ title: string; description?: string; narrow?: boolean }>();
</script>

<template>
    <Head :title="title" />
    <PageHeader :title="title">
        <template v-if="$slots.above" #above><slot name="above" /></template>
        <template v-if="$slots.actions" #actions
            ><slot name="actions"
        /></template>
    </PageHeader>
    <div
        class="w-full px-4 py-6 sm:px-8 sm:py-8"
        :class="narrow ? 'max-w-4xl' : 'max-w-[100rem]'"
    >
        <p
            v-if="description"
            class="mb-6 max-w-3xl leading-relaxed text-muted-foreground"
        >
            {{ description }}
        </p>
        <slot />
    </div>
</template>
