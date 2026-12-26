<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Bell,
    ClipboardCheck,
    Maximize,
    Menu,
    Minimize,
    Moon,
    Plus,
    Search,
    Sun,
} from '@lucide/vue';
import { useEventListener, useFullscreen } from '@vueuse/core';
import { computed, ref } from 'vue';
import QuickFind from '@/components/QuickFind.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useSidebar } from '@/components/ui/sidebar';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useAppearance } from '@/composables/useAppearance';
import { useInitials } from '@/composables/useInitials';

const page = usePage();
const auth = computed(() => page.props.auth);
const waiting = computed(() =>
    (page.props.waiting ?? []).filter((item) => item.count > 0),
);
const total = computed(() =>
    waiting.value.reduce((sum, item) => sum + item.count, 0),
);

const { toggleSidebar } = useSidebar();
const { getInitials } = useInitials();
const { updateAppearance } = useAppearance();
const { isFullscreen, isSupported, toggle } = useFullscreen();

const isFinding = ref(false);
useEventListener('keydown', (event: KeyboardEvent) => {
    if (event.key === 'k' && (event.metaKey || event.ctrlKey)) {
        event.preventDefault();
        isFinding.value = true;
    }
});

const switchTheme = () =>
    updateAppearance(
        document.documentElement.classList.contains('dark') ? 'light' : 'dark',
    );

const forTherapists = [
    { title: 'Open or blocked time', href: '/practice/calendar' },
    { title: 'Service and fee', href: '/practice/setup/services' },
    { title: 'Practice location', href: '/practice/setup/locations' },
    { title: 'Medical aid', href: '/practice/setup/medical-aid' },
    { title: 'Article', href: '/practice/articles' },
];
const additions = computed(() =>
    auth.value.area === 'therapist'
        ? forTherapists
        : [
              {
                  title: 'Featured therapist',
                  href: '/admin/featured',
                  needs: 'manage subscriptions',
              },
              {
                  title: 'Article',
                  href: '/admin/data/articles/create',
                  needs: 'manage content',
              },
              {
                  title: 'Page',
                  href: '/admin/data/pages/create',
                  needs: 'manage content',
              },
              {
                  title: 'Promotion',
                  href: '/admin/data/coupons/create',
                  needs: 'manage subscriptions',
              },
              {
                  title: 'Staff member',
                  href: '/admin/staff',
                  needs: 'manage staff',
              },
          ].filter((item) => auth.value.permissions.includes(item.needs)),
);
const badge = (count: number) => (count > 99 ? '99+' : count);
const tool =
    'relative flex size-10 items-center justify-center rounded-lg text-foreground/80 hover:bg-accent hover:text-accent-foreground';
const dot =
    'absolute top-0 right-0 flex min-w-4.5 items-center justify-center rounded-full px-1 text-[0.6875rem] leading-4.5 font-semibold';
</script>

<template>
    <div
        class="flex h-18 shrink-0 items-center justify-between gap-2 border-b bg-card px-3 sm:px-7"
    >
        <div class="flex items-center gap-1 sm:gap-3">
            <button
                type="button"
                :class="tool"
                aria-label="Show or hide the menu"
                @click="toggleSidebar"
            >
                <Menu class="size-5" />
            </button>
            <DropdownMenu v-if="additions.length">
                <DropdownMenuTrigger
                    class="flex size-8 items-center justify-center rounded-full bg-primary text-primary-foreground hover:bg-primary/90"
                    aria-label="Add something new"
                >
                    <Plus class="size-4" />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" class="min-w-52">
                    <DropdownMenuLabel>Add</DropdownMenuLabel>
                    <DropdownMenuItem
                        v-for="item in additions"
                        :key="item.title"
                        as-child
                    >
                        <Link :href="item.href" class="w-full cursor-pointer">{{
                            item.title
                        }}</Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <button
                type="button"
                class="flex h-10 items-center gap-2 rounded-lg px-2.5 text-sm text-muted-foreground hover:bg-accent hover:text-accent-foreground sm:border sm:px-3.5"
                aria-label="Search or go to a page"
                @click="isFinding = true"
            >
                <Search class="size-4.5 sm:size-4" aria-hidden="true" />
                <span class="hidden sm:inline">Search or go to</span>
                <kbd
                    class="ml-4 hidden rounded border bg-muted px-1.5 font-sans text-xs lg:inline"
                    >Ctrl K</kbd
                >
            </button>
        </div>
        <div class="flex items-center gap-0.5 sm:gap-1.5">
            <button
                v-if="isSupported"
                type="button"
                :class="tool"
                class="max-md:hidden"
                :aria-label="
                    isFullscreen ? 'Leave full screen' : 'Use the full screen'
                "
                @click="toggle"
            >
                <Minimize v-if="isFullscreen" class="size-5" />
                <Maximize v-else class="size-5" />
            </button>
            <button
                type="button"
                :class="tool"
                aria-label="Switch between light and dark"
                @click="switchTheme"
            >
                <Moon class="size-5 dark:hidden" />
                <Sun class="hidden size-5 dark:block" />
            </button>
            <DropdownMenu v-if="page.props.waiting">
                <DropdownMenuTrigger
                    :class="tool"
                    :aria-label="`Waiting for you: ${total}`"
                >
                    <ClipboardCheck class="size-5" />
                    <span
                        v-if="total"
                        :class="dot"
                        class="bg-good text-background"
                        >{{ badge(total) }}</span
                    >
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="min-w-64">
                    <DropdownMenuLabel>Waiting for you</DropdownMenuLabel>
                    <DropdownMenuItem
                        v-for="item in waiting"
                        :key="item.label"
                        as-child
                    >
                        <Link
                            :href="item.href"
                            class="flex w-full cursor-pointer justify-between gap-6"
                            >{{ item.label
                            }}<strong class="tabular-nums">{{
                                item.count
                            }}</strong></Link
                        >
                    </DropdownMenuItem>
                    <p
                        v-if="!waiting.length"
                        class="px-2 py-1.5 text-sm text-muted-foreground"
                    >
                        Nothing right now.
                    </p>
                </DropdownMenuContent>
            </DropdownMenu>
            <Link
                href="/notifications"
                :class="tool"
                :aria-label="
                    auth.unread
                        ? `Notifications, ${auth.unread} unread`
                        : 'Notifications'
                "
            >
                <Bell class="size-5" />
                <span
                    v-if="auth.unread"
                    :class="dot"
                    class="bg-destructive text-destructive-foreground"
                    >{{ badge(auth.unread) }}</span
                >
            </Link>
            <DropdownMenu v-if="auth.user">
                <DropdownMenuTrigger
                    class="ml-1.5 rounded-full"
                    aria-label="Your account"
                    data-test="sidebar-menu-button"
                >
                    <Avatar class="size-10">
                        <AvatarImage
                            v-if="auth.user.avatar"
                            :src="auth.user.avatar"
                            alt=""
                        />
                        <AvatarFallback
                            class="bg-secondary font-semibold text-secondary-foreground"
                            >{{ getInitials(auth.user.name) }}</AvatarFallback
                        >
                    </Avatar>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="min-w-60">
                    <UserMenuContent :user="auth.user" />
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </div>
    <QuickFind v-model:open="isFinding" />
</template>
