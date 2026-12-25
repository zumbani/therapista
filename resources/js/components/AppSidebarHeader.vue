<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});
const unread = computed(() => usePage().props.auth.unread);
</script>

<template>
    <header
        class="flex h-14 shrink-0 items-center justify-between gap-2 border-b px-4"
    >
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <Breadcrumbs v-if="breadcrumbs.length" :breadcrumbs="breadcrumbs" />
        </div>
        <Link
            href="/notifications"
            class="relative rounded-lg p-2 hover:bg-accent"
            :aria-label="
                unread ? `Notifications, ${unread} unread` : 'Notifications'
            "
        >
            <Bell class="size-5" />
            <span
                v-if="unread"
                class="absolute -top-0.5 -right-0.5 flex min-w-5 items-center justify-center rounded-full bg-clay px-1 text-xs font-semibold text-background"
                >{{ unread > 99 ? '99+' : unread }}</span
            >
        </Link>
    </header>
</template>
