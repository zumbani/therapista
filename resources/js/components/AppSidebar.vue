<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Globe } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import { Button } from '@/components/ui/button';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { useNavigation } from '@/composables/useNavigation';

const { groups } = useNavigation();
const isStaff = computed(() => usePage().props.auth.area === 'admin');
</script>

<template>
    <Sidebar collapsible="icon">
        <SidebarHeader
            class="h-18 shrink-0 justify-center border-b border-sidebar-border"
        >
            <Link
                href="/dashboard"
                class="px-3 group-data-[collapsible=icon]:px-0"
                aria-label="Therapista dashboard"
            >
                <AppLogo class="h-11 group-data-[collapsible=icon]:hidden" />
                <AppLogo
                    variant="mark"
                    class="hidden h-8 group-data-[collapsible=icon]:block"
                />
            </Link>
        </SidebarHeader>

        <SidebarContent class="gap-1 py-3">
            <NavMain
                v-for="(group, index) in groups"
                :key="group.title ?? index"
                :group="group"
            />
            <div
                class="mx-4 mt-4 mb-2 rounded-xl bg-sidebar-accent p-5 text-center group-data-[collapsible=icon]:hidden"
            >
                <Globe class="mx-auto size-6 text-primary" aria-hidden="true" />
                <p class="mt-2 font-semibold">Therapista website</p>
                <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                    {{
                        isStaff
                            ? 'See what visitors see, including your latest changes.'
                            : 'Go back to the public pages at any time.'
                    }}
                </p>
                <Button size="sm" class="mt-4 w-full" as-child
                    ><Link href="/">View website</Link></Button
                >
            </div>
        </SidebarContent>
    </Sidebar>
    <slot />
</template>
