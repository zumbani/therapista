<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { useMounted } from '@vueuse/core';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { useCompare } from '@/composables/useCompare';

const { picked, url, clear, toggle } = useCompare();
const page = usePage();
const isMounted = useMounted();
const isVisible = computed(
    () =>
        isMounted.value &&
        picked.value.length > 0 &&
        page.component !== 'marketplace/Compare' &&
        page.component !== 'marketplace/Book',
);
</script>

<template>
    <div
        v-if="isVisible"
        class="fixed inset-x-0 bottom-0 z-30 border-t bg-card shadow-lg"
        role="region"
        aria-label="Compare practitioners"
    >
        <div class="shell flex flex-wrap items-center gap-3 py-3">
            <ul class="hidden flex-1 flex-wrap gap-2 sm:flex">
                <li
                    v-for="item in picked"
                    :key="item.slug"
                    class="flex items-center gap-1 rounded-md bg-secondary py-1 pr-1 pl-3 text-sm text-secondary-foreground"
                >
                    {{ item.name }}
                    <button
                        type="button"
                        class="rounded p-1 hover:bg-foreground/10"
                        :aria-label="`Remove ${item.name}`"
                        @click="toggle(item)"
                    >
                        <X class="size-3.5" />
                    </button>
                </li>
            </ul>
            <p class="flex-1 text-sm sm:hidden">
                {{ picked.length }} chosen to compare
            </p>
            <Button variant="ghost" size="sm" @click="clear">Clear</Button>
            <Button v-if="picked.length > 1" size="sm" as-child
                ><Link :href="url">Compare</Link></Button
            >
            <span v-else class="text-sm text-muted-foreground"
                >Add one more to compare</span
            >
        </div>
    </div>
</template>
