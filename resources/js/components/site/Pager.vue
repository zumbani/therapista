<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import type { Paginated } from '@/types';

const props = defineProps<{ page: Paginated<unknown> }>();
const numbered = computed(() => props.page.links.slice(1, -1));
const previous = computed(() => props.page.links[0]?.url);
const next = computed(() => props.page.links.at(-1)?.url);
</script>

<template>
    <nav
        v-if="page.last_page > 1"
        class="flex items-center justify-center gap-1"
        aria-label="Pages"
    >
        <Link
            v-if="previous"
            :href="previous"
            class="rounded-lg p-2.5 hover:bg-accent"
            aria-label="Previous page"
            ><ChevronLeft class="size-5"
        /></Link>
        <template v-for="(link, index) in numbered" :key="index">
            <Link
                v-if="link.url"
                :href="link.url"
                class="hidden min-w-10 rounded-lg px-3 py-2 text-center text-sm sm:block"
                :class="
                    link.active
                        ? 'bg-primary font-medium text-primary-foreground'
                        : 'hover:bg-accent'
                "
                :aria-current="link.active ? 'page' : undefined"
                >{{ link.label }}</Link
            >
            <span v-else class="hidden px-2 text-muted-foreground sm:block"
                >…</span
            >
        </template>
        <span class="px-3 text-sm sm:hidden"
            >Page {{ page.current_page }} of {{ page.last_page }}</span
        >
        <Link
            v-if="next"
            :href="next"
            class="rounded-lg p-2.5 hover:bg-accent"
            aria-label="Next page"
            ><ChevronRight class="size-5"
        /></Link>
    </nav>
</template>
