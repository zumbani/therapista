<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Menu, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import CompareBar from '@/components/marketplace/CompareBar.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';

const page = usePage();
const auth = computed(() => page.props.auth);
const site = computed(() => page.props.site);
const isOpen = ref(false);

const menu = [
    { label: 'Find a therapist', href: '/therapists' },
    { label: 'Specialisations', href: '/specialisations' },
    { label: 'Online therapy', href: '/online-therapy' },
    { label: 'Medical aid', href: '/medical-aid' },
    { label: 'How it works', href: '/how-it-works' },
    { label: 'Resources', href: '/resources' },
];
const footer = [
    {
        title: 'Find help',
        links: [
            { label: 'Find a therapist', href: '/therapists' },
            { label: 'Help me choose', href: '/find-your-match' },
            { label: 'Online therapy', href: '/online-therapy' },
            { label: 'Face-to-face therapy', href: '/face-to-face-therapy' },
            { label: 'Search by medical aid', href: '/medical-aid' },
        ],
    },
    {
        title: 'About',
        links: [
            { label: 'About Therapista', href: '/about' },
            { label: 'How it works', href: '/how-it-works' },
            { label: 'Questions', href: '/faq' },
            { label: 'Resources', href: '/resources' },
            { label: 'Contact', href: '/contact' },
        ],
    },
    {
        title: 'Professionals',
        links: [
            { label: 'List your practice', href: '/join' },
            { label: 'Packages and prices', href: '/join#packages' },
            { label: 'Log in', href: '/login' },
        ],
    },
    {
        title: 'Legal',
        links: [
            { label: 'Terms', href: '/terms' },
            { label: 'Privacy', href: '/privacy' },
            { label: 'Cookies', href: '/cookies' },
            { label: 'Your information', href: '/privacy-requests' },
        ],
    },
];
const path = computed(() => page.url.split('?')[0]);
watch(path, () => (isOpen.value = false));
const dial = (number: string) => `tel:${number.replace(/\s/g, '')}`;
</script>

<template>
    <div class="flex min-h-svh flex-col">
        <a
            href="#content"
            class="sr-only z-50 rounded-lg bg-primary px-4 py-2 text-primary-foreground focus:not-sr-only focus:absolute focus:top-3 focus:left-3"
            >Skip to content</a
        >
        <header
            class="sticky top-0 z-40 border-b bg-background/95 backdrop-blur"
        >
            <div class="shell flex h-16 items-center gap-6">
                <Link href="/" aria-label="Therapista home" class="shrink-0"
                    ><AppLogo class="h-11"
                /></Link>
                <nav
                    class="hidden flex-1 items-center gap-1 lg:flex"
                    aria-label="Main"
                >
                    <Link
                        v-for="item in menu"
                        :key="item.href"
                        :href="item.href"
                        class="rounded-lg px-2.5 py-2 text-sm whitespace-nowrap hover:bg-accent"
                        :class="
                            path === item.href
                                ? 'font-medium text-primary'
                                : 'text-foreground/85'
                        "
                        :aria-current="path === item.href ? 'page' : undefined"
                        >{{ item.label }}</Link
                    >
                </nav>
                <div class="ml-auto hidden items-center gap-2 lg:flex">
                    <Button v-if="auth.user" as-child
                        ><Link href="/dashboard">My dashboard</Link></Button
                    >
                    <template v-else>
                        <Button variant="ghost" as-child
                            ><Link href="/login">Log in</Link></Button
                        >
                        <Button variant="outline" as-child
                            ><Link href="/join"
                                >Join as a therapist</Link
                            ></Button
                        >
                    </template>
                </div>
                <button
                    type="button"
                    class="ml-auto rounded-lg p-2.5 hover:bg-accent lg:hidden"
                    :aria-expanded="isOpen"
                    aria-controls="mobile-menu"
                    :aria-label="isOpen ? 'Close menu' : 'Open menu'"
                    @click="isOpen = !isOpen"
                >
                    <X v-if="isOpen" class="size-6" />
                    <Menu v-else class="size-6" />
                </button>
            </div>
            <nav
                v-if="isOpen"
                id="mobile-menu"
                class="max-h-[calc(100dvh-4rem)] overflow-y-auto border-t px-4 py-4 lg:hidden"
                aria-label="Main"
            >
                <Link
                    v-for="item in menu"
                    :key="item.href"
                    :href="item.href"
                    class="block rounded-lg px-3 py-3 hover:bg-accent"
                    >{{ item.label }}</Link
                >
                <div class="mt-3 grid gap-2 border-t pt-4">
                    <Button v-if="auth.user" size="lg" as-child
                        ><Link href="/dashboard">My dashboard</Link></Button
                    >
                    <template v-else>
                        <Button size="lg" as-child
                            ><Link href="/join"
                                >Join as a therapist</Link
                            ></Button
                        >
                        <Button size="lg" variant="outline" as-child
                            ><Link href="/login">Log in</Link></Button
                        >
                    </template>
                </div>
            </nav>
        </header>

        <main id="content" tabindex="-1" class="flex-1 outline-none">
            <slot />
        </main>

        <footer class="mt-20 bg-deep text-deep-foreground">
            <div class="shell py-14">
                <AppLogo variant="full" on-dark class="mb-8 h-20" />
                <p class="max-w-3xl text-sm leading-relaxed">
                    <strong>Need help now?</strong> Therapista is not an
                    emergency service. Call
                    <a href="tel:112" class="underline underline-offset-4"
                        >112</a
                    >
                    in an emergency, or the Suicide Crisis Helpline on
                    <a
                        :href="dial(site.suicide_line)"
                        class="whitespace-nowrap underline underline-offset-4"
                        >{{ site.suicide_line }}</a
                    >.
                    <Link
                        href="/emergency-help"
                        class="underline underline-offset-4"
                        >See all crisis numbers</Link
                    >
                </p>
                <div
                    class="mt-10 grid grid-cols-2 gap-8 border-t border-deep-foreground/20 pt-10 md:grid-cols-4"
                >
                    <div v-for="group in footer" :key="group.title">
                        <h2 class="text-sm font-semibold">{{ group.title }}</h2>
                        <ul class="mt-3 space-y-1">
                            <li v-for="link in group.links" :key="link.href">
                                <Link
                                    :href="link.href"
                                    class="inline-block py-1 text-sm text-deep-foreground/80 hover:text-deep-foreground hover:underline"
                                    >{{ link.label }}</Link
                                >
                            </li>
                        </ul>
                    </div>
                </div>
                <div
                    class="mt-10 space-y-2 text-xs leading-relaxed text-deep-foreground/75"
                >
                    <p class="max-w-3xl">
                        Therapista is a discovery and booking marketplace. It
                        does not provide therapy, collect consultation fees or
                        process medical aid claims. Practitioners are
                        independent and responsible for their own services.
                    </p>
                    <p>
                        © {{ new Date().getFullYear() }} Therapista.
                        <a :href="`mailto:${site.email}`" class="underline">{{
                            site.email
                        }}</a>
                    </p>
                </div>
            </div>
        </footer>
        <CompareBar />
        <Toaster position="top-center" />
    </div>
</template>
