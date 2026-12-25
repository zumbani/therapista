<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

/** Heading and margins for every signed-in page. */
defineProps<{ title: string; description?: string; narrow?: boolean }>();
</script>

<template>
    <Head :title="title" />
    <div
        class="mx-auto w-full px-4 py-8 sm:px-8"
        :class="narrow ? 'max-w-4xl' : 'max-w-7xl'"
    >
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div v-if="$slots.above" class="mb-2">
                    <slot name="above" />
                </div>
                <h1 class="display text-3xl">{{ title }}</h1>
                <p
                    v-if="description"
                    class="mt-1.5 max-w-2xl leading-relaxed text-muted-foreground"
                >
                    {{ description }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <slot name="actions" />
            </div>
        </header>
        <div class="mt-8"><slot /></div>
    </div>
</template>
