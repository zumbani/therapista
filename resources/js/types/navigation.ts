import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type NavItem = {
    title: string;
    /** Left out for an item that only opens a list of its own. */
    href?: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    note?: string;
    /** Current only at this address, not at the addresses below it. */
    exact?: boolean;
    items?: NavItem[];
};

export type NavGroup = { title?: string; items: NavItem[] };
