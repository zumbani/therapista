<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { useNavigation } from '@/composables/useNavigation';

/** The white bar with the title, the way back and the buttons of a signed-in page. */
defineProps<{ title: string }>();
const { home } = useNavigation();
</script>

<template>
    <header
        class="flex min-h-16 flex-wrap items-center justify-between gap-x-6 gap-y-3 border-b bg-card px-4 py-3 shadow-xs sm:px-8"
    >
        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
            <h1 class="text-lg font-semibold tracking-tight">{{ title }}</h1>
            <div
                class="flex items-center gap-2 text-sm sm:border-l sm:pl-3 [&_a]:font-medium [&_a]:text-foreground [&_a]:no-underline [&_a:hover]:text-primary"
                :class="{ 'max-sm:hidden': !$slots.above }"
            >
                <Link :href="home">Home</Link>
                <ChevronRight
                    class="size-3.5 text-muted-foreground"
                    aria-hidden="true"
                />
                <slot name="above">
                    <span class="text-muted-foreground" aria-hidden="true">{{
                        title
                    }}</span>
                </slot>
            </div>
        </div>
        <div
            v-if="$slots.actions"
            class="flex flex-wrap items-center gap-2 sm:gap-3"
        >
            <slot name="actions" />
        </div>
    </header>
</template>
