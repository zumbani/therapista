<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';

defineProps<{ items: { name: string; url: string }[] }>();
</script>

<template>
    <nav v-if="items.length > 1" aria-label="Breadcrumb">
        <ol
            class="flex flex-wrap items-center gap-1.5 text-sm text-muted-foreground"
        >
            <li
                v-for="(item, index) in items"
                :key="item.url"
                class="flex items-center gap-1.5"
            >
                <ChevronRight
                    v-if="index"
                    class="size-3.5"
                    aria-hidden="true"
                />
                <Link
                    v-if="index < items.length - 1"
                    :href="item.url"
                    class="py-1 hover:text-foreground hover:underline"
                    >{{ item.name }}</Link
                >
                <span v-else aria-current="page" class="text-foreground">{{
                    item.name
                }}</span>
            </li>
        </ol>
    </nav>
</template>
