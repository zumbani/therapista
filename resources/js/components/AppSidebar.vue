<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarCog,
    CalendarDays,
    ChartLine,
    ClipboardList,
    CreditCard,
    ExternalLink,
    FileText,
    Gauge,
    HeartPulse,
    House,
    Images,
    Inbox,
    Landmark,
    LifeBuoy,
    Lock,
    MapPin,
    Package,
    PanelsTopLeft,
    ReceiptText,
    ScrollText,
    Settings,
    ShieldCheck,
    Star,
    Tag,
    UserPen,
    Users,
    UsersRound,
    Heart,
    Hourglass,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavGroup, NavItem } from '@/types';

const page = usePage();
const auth = computed(() => page.props.auth);
const features = computed(() => page.props.features ?? {});

const client: NavGroup[] = [
    {
        items: [
            { title: 'Overview', href: '/account', icon: House },
            {
                title: 'Appointments',
                href: '/account/appointments',
                icon: CalendarDays,
            },
            {
                title: 'Saved therapists',
                href: '/account/favourites',
                icon: Heart,
            },
            { title: 'Find a therapist', href: '/therapists', icon: Users },
        ],
    },
];

/** Tools outside the package stay visible but say which package has them. */
const premium = (item: NavItem, feature: string): NavItem =>
    features.value[feature] ? item : { ...item, note: 'Premium' };

const therapist = computed<NavGroup[]>(() => [
    {
        items: [
            { title: 'Overview', href: '/practice', icon: House },
            { title: 'Enquiries', href: '/practice/enquiries', icon: Inbox },
            premium(
                {
                    title: 'Appointments',
                    href: '/practice/bookings',
                    icon: CalendarDays,
                },
                'online_booking',
            ),
            premium(
                {
                    title: 'Availability',
                    href: '/practice/calendar',
                    icon: CalendarCog,
                },
                'calendar',
            ),
            premium(
                {
                    title: 'Waiting list',
                    href: '/practice/waiting-list',
                    icon: Hourglass,
                },
                'waiting_list',
            ),
        ],
    },
    {
        title: 'Your listing',
        items: [
            {
                title: 'Edit profile',
                href: '/practice/setup/profile',
                icon: UserPen,
            },
            {
                title: 'Verification',
                href: '/practice/verification',
                icon: BadgeCheck,
            },
            { title: 'Reviews', href: '/practice/reviews', icon: Star },
            premium(
                {
                    title: 'Articles',
                    href: '/practice/articles',
                    icon: FileText,
                },
                'articles',
            ),
            {
                title: 'Statistics',
                href: '/practice/analytics',
                icon: ChartLine,
            },
        ],
    },
    {
        title: 'Account',
        items: [
            {
                title: 'Package and billing',
                href: '/practice/subscription',
                icon: CreditCard,
            },
        ],
    },
]);

type StaffItem = NavItem & { needs: string };
const staff: { title?: string; items: StaffItem[] }[] = [
    {
        items: [
            {
                title: 'Overview',
                href: '/admin',
                icon: Gauge,
                needs: 'access admin',
            },
            {
                title: 'Verifications',
                href: '/admin/verifications',
                icon: ShieldCheck,
                needs: 'review verifications',
            },
            {
                title: 'Therapists',
                href: '/admin/therapists',
                icon: Users,
                needs: 'view therapists',
            },
            {
                title: 'Bookings',
                href: '/admin/bookings',
                icon: CalendarDays,
                needs: 'view bookings',
            },
            {
                title: 'Reviews',
                href: '/admin/reviews',
                icon: Star,
                needs: 'moderate reviews',
            },
            {
                title: 'Support',
                href: '/admin/support',
                icon: LifeBuoy,
                needs: 'manage support',
            },
            {
                title: 'Privacy requests',
                href: '/admin/privacy',
                icon: Lock,
                needs: 'manage privacy requests',
            },
            {
                title: 'Reports',
                href: '/admin/reports',
                icon: ChartLine,
                needs: 'view reports',
            },
        ],
    },
    {
        title: 'Commercial',
        items: [
            {
                title: 'Subscriptions',
                href: '/admin/subscriptions',
                icon: CreditCard,
                needs: 'view subscriptions',
            },
            {
                title: 'Payments',
                href: '/admin/payments',
                icon: ReceiptText,
                needs: 'view subscriptions',
            },
            {
                title: 'Packages',
                href: '/admin/plans',
                icon: Package,
                needs: 'manage subscriptions',
            },
            {
                title: 'Featured and promotions',
                href: '/admin/data/featured',
                icon: Tag,
                needs: 'manage subscriptions',
            },
        ],
    },
    {
        title: 'Directory',
        items: [
            {
                title: 'Specialisations',
                href: '/admin/data/categories',
                icon: ClipboardList,
                needs: 'manage reference data',
            },
            {
                title: 'Medical aid',
                href: '/admin/data/schemes',
                icon: Landmark,
                needs: 'manage reference data',
            },
            {
                title: 'Locations',
                href: '/admin/data/cities',
                icon: MapPin,
                needs: 'manage reference data',
            },
        ],
    },
    {
        title: 'Website',
        items: [
            {
                title: 'Page wording',
                href: '/admin/website',
                icon: PanelsTopLeft,
                needs: 'manage content',
            },
            {
                title: 'Pages and articles',
                href: '/admin/data/pages',
                icon: FileText,
                needs: 'manage content',
            },
            {
                title: 'Media library',
                href: '/admin/media',
                icon: Images,
                needs: 'manage content',
            },
        ],
    },
    {
        title: 'System',
        items: [
            {
                title: 'Settings',
                href: '/admin/settings',
                icon: Settings,
                needs: 'manage settings',
            },
            {
                title: 'Staff',
                href: '/admin/staff',
                icon: UsersRound,
                needs: 'manage staff',
            },
            {
                title: 'Audit log',
                href: '/admin/audit',
                icon: ScrollText,
                needs: 'view audit log',
            },
            {
                title: 'System health',
                href: '/admin/health',
                icon: HeartPulse,
                needs: 'manage settings',
            },
        ],
    },
];

const groups = computed<NavGroup[]>(() => {
    if (auth.value.area === 'therapist') {
        return therapist.value;
    }

    if (auth.value.area !== 'admin') {
        return client;
    }

    return staff
        .map((group) => ({
            ...group,
            items: group.items.filter((item) =>
                auth.value.permissions.includes(item.needs),
            ),
        }))
        .filter((group) => group.items.length);
});
</script>

<template>
    <Sidebar collapsible="icon">
        <SidebarHeader class="py-3">
            <Link
                href="/dashboard"
                class="px-2 group-data-[collapsible=icon]:px-0"
                aria-label="Therapista dashboard"
            >
                <AppLogo class="h-10 group-data-[collapsible=icon]:hidden" />
                <AppLogo
                    variant="mark"
                    class="hidden h-8 group-data-[collapsible=icon]:block"
                />
            </Link>
        </SidebarHeader>

        <SidebarContent>
            <NavMain
                v-for="(group, index) in groups"
                :key="group.title ?? index"
                :group="group"
            />
        </SidebarContent>

        <SidebarFooter>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton as-child tooltip="View website">
                        <Link href="/">
                            <ExternalLink /><span>View website</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
