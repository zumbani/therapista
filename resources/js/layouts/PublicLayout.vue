<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Menu, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import ImpersonationBanner from '@/components/ImpersonationBanner.vue';
import SmartLink from '@/components/content/SmartLink.vue';
import CompareBar from '@/components/marketplace/CompareBar.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { useContent } from '@/composables/useContent';

const page = usePage();
const auth = computed(() => page.props.auth);
const site = computed(() => page.props.site);
const menus = useContent(() => page.props.layout.menus);
const notices = useContent(() => page.props.layout.notices);
const isOpen = ref(false);

const menu = computed(() => menus.rows('header.links'));
const social = computed(() => menus.rows('social.links'));
const footer = computed(() =>
    page.props.layout.menus.order
        .filter((section) => section.startsWith('column_'))
        .map((section) => ({
            key: section,
            title: menus.text(`${section}.title`),
            links: menus.rows(`${section}.links`),
        })),
);
const path = computed(() => page.url.split('?')[0]);
watch(path, () => (isOpen.value = false));
</script>

<template>
    <div class="flex min-h-svh flex-col">
        <a
            href="#content"
            class="sr-only z-50 rounded-lg bg-primary px-4 py-2 text-primary-foreground focus:not-sr-only focus:absolute focus:top-3 focus:left-3"
            >Skip to content</a
        >
        <ImpersonationBanner />
        <p
            v-if="page.props.layout.preview"
            class="bg-warn-soft px-4 py-2.5 text-center text-sm"
            role="status"
        >
            This is a preview of your drafts. Visitors do not see them yet.
            <Link :href="path" class="link">Show the published page</Link>
        </p>
        <header
            class="top-0 z-40 border-b bg-background/95 backdrop-blur"
            :class="{ sticky: !auth.impersonating }"
        >
            <div class="shell flex h-16 items-center gap-6">
                <Link href="/" aria-label="Therapista home" class="shrink-0"
                    ><AppLogo class="h-11"
                /></Link>
                <nav
                    class="hidden flex-1 items-center gap-1 lg:flex"
                    aria-label="Main"
                >
                    <SmartLink
                        v-for="(item, index) in menu"
                        :key="index"
                        :href="item.url"
                        class="rounded-lg px-2.5 py-2 text-sm whitespace-nowrap hover:bg-accent"
                        :class="
                            path === item.url
                                ? 'font-medium text-primary'
                                : 'text-foreground/85'
                        "
                        :aria-current="path === item.url ? 'page' : undefined"
                        >{{ item.label }}</SmartLink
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
                            ><Link href="/join">{{
                                menus.text('header.join')
                            }}</Link></Button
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
                <SmartLink
                    v-for="(item, index) in menu"
                    :key="index"
                    :href="item.url"
                    class="block rounded-lg px-3 py-3 hover:bg-accent"
                    >{{ item.label }}</SmartLink
                >
                <div class="mt-3 grid gap-2 border-t pt-4">
                    <Button v-if="auth.user" size="lg" as-child
                        ><Link href="/dashboard">My dashboard</Link></Button
                    >
                    <template v-else>
                        <Button size="lg" as-child
                            ><Link href="/join">{{
                                menus.text('header.join')
                            }}</Link></Button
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
                <RichText
                    class="max-w-3xl text-sm leading-relaxed"
                    lead="Need help now?"
                    :text="notices.text('emergency.footer')"
                    numbers
                    link-class="underline underline-offset-4"
                    ><Link
                        href="/emergency-help"
                        class="underline underline-offset-4"
                        >See all crisis numbers</Link
                    ></RichText
                >
                <div
                    class="mt-10 grid grid-cols-2 gap-8 border-t border-deep-foreground/20 pt-10 md:auto-cols-fr md:grid-flow-col md:grid-cols-none"
                >
                    <div v-for="group in footer" :key="group.key">
                        <h2 class="text-sm font-semibold">{{ group.title }}</h2>
                        <ul class="mt-3 space-y-1">
                            <li
                                v-for="(link, index) in group.links"
                                :key="index"
                            >
                                <SmartLink
                                    :href="link.url"
                                    class="inline-block py-1 text-sm text-deep-foreground/80 hover:text-deep-foreground hover:underline"
                                    >{{ link.label }}</SmartLink
                                >
                            </li>
                        </ul>
                    </div>
                </div>
                <ul
                    v-if="social.length"
                    class="mt-10 flex flex-wrap gap-x-6 gap-y-2"
                >
                    <li v-for="(link, index) in social" :key="index">
                        <SmartLink
                            :href="link.url"
                            class="py-1 text-sm underline underline-offset-4"
                            >{{ link.label }}</SmartLink
                        >
                    </li>
                </ul>
                <div
                    class="mt-10 space-y-2 text-xs leading-relaxed text-deep-foreground/75"
                >
                    <RichText
                        class="max-w-3xl"
                        :text="notices.text('footer.text')"
                    />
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
