<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed } from 'vue';

/** The work that waits for whoever is signed in. */
const waiting = computed(() => usePage().props.waiting ?? []);
</script>

<template>
    <section v-if="waiting.length" class="panel p-0!">
        <h2 class="border-b px-5 py-4 font-semibold sm:px-6">
            Waiting for you
        </h2>
        <ul class="divide-y">
            <li v-for="item in waiting" :key="item.label">
                <Link
                    :href="item.href"
                    class="flex items-center gap-3 px-5 py-3 text-sm hover:bg-accent sm:px-6"
                >
                    {{ item.label }}
                    <strong
                        class="ml-auto min-w-7 rounded-full px-2 py-0.5 text-center tabular-nums"
                        :class="
                            item.count
                                ? 'bg-primary text-primary-foreground'
                                : 'bg-muted text-muted-foreground'
                        "
                        >{{ item.count }}</strong
                    >
                    <ChevronRight
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                </Link>
            </li>
        </ul>
    </section>
</template>
