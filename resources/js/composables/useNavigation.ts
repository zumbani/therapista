import { usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarCog,
    CalendarDays,
    ChartLine,
    ClipboardList,
    CreditCard,
    FileText,
    Gauge,
    House,
    Inbox,
    LifeBuoy,
    PanelsTopLeft,
    Settings,
    Star,
    UserPen,
    Users,
    Heart,
    Hourglass,
} from '@lucide/vue';
import { computed } from 'vue';
import type { NavGroup, NavItem } from '@/types';

const client: NavGroup[] = [
    {
        title: 'Navigation',
        items: [
            { title: 'Overview', href: '/account', icon: House, exact: true },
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

type StaffItem = Omit<NavItem, 'items'> & {
    needs?: string;
    items?: (NavItem & { needs: string })[];
};
const staff: StaffItem[] = [
    { title: 'Overview', href: '/admin', icon: Gauge, exact: true },
    {
        title: 'Therapists',
        icon: Users,
        items: [
            {
                title: 'All therapists',
                href: '/admin/therapists',
                needs: 'view therapists',
            },
            {
                title: 'Verifications',
                href: '/admin/verifications',
                needs: 'review verifications',
            },
            {
                title: 'Featured therapists',
                href: '/admin/featured',
                needs: 'manage subscriptions',
            },
            {
                title: 'Reviews',
                href: '/admin/reviews',
                needs: 'moderate reviews',
            },
        ],
    },
    {
        title: 'Bookings',
        href: '/admin/bookings',
        icon: CalendarDays,
        needs: 'view bookings',
    },
    {
        title: 'Reports',
        href: '/admin/reports',
        icon: ChartLine,
        needs: 'view reports',
    },
    {
        title: 'Billing',
        icon: CreditCard,
        items: [
            {
                title: 'Subscriptions',
                href: '/admin/subscriptions',
                needs: 'view subscriptions',
            },
            {
                title: 'Payments',
                href: '/admin/payments',
                needs: 'view subscriptions',
            },
            {
                title: 'Packages',
                href: '/admin/plans',
                needs: 'manage subscriptions',
            },
            {
                title: 'Promotions',
                href: '/admin/data/coupons',
                needs: 'manage subscriptions',
            },
        ],
    },
    {
        title: 'Directory',
        icon: ClipboardList,
        items: [
            {
                title: 'Specialisations',
                href: '/admin/data/categories',
                needs: 'manage reference data',
            },
            {
                title: 'Medical aid',
                href: '/admin/data/schemes',
                needs: 'manage reference data',
            },
            {
                title: 'Locations',
                href: '/admin/data/cities',
                needs: 'manage reference data',
            },
        ],
    },
    {
        title: 'Website',
        icon: PanelsTopLeft,
        items: [
            {
                title: 'Page wording',
                href: '/admin/website',
                needs: 'manage content',
            },
            {
                title: 'Pages and articles',
                href: '/admin/data/pages',
                needs: 'manage content',
            },
            {
                title: 'Media library',
                href: '/admin/media',
                needs: 'manage content',
            },
        ],
    },
    {
        title: 'Support',
        icon: LifeBuoy,
        items: [
            {
                title: 'Messages',
                href: '/admin/support',
                needs: 'manage support',
            },
            {
                title: 'Privacy requests',
                href: '/admin/privacy',
                needs: 'manage privacy requests',
            },
        ],
    },
    {
        title: 'System',
        icon: Settings,
        items: [
            {
                title: 'Settings',
                href: '/admin/settings',
                needs: 'manage settings',
            },
            { title: 'Staff', href: '/admin/staff', needs: 'manage staff' },
            {
                title: 'Audit log',
                href: '/admin/audit',
                needs: 'view audit log',
            },
            {
                title: 'System health',
                href: '/admin/health',
                needs: 'manage settings',
            },
        ],
    },
];

/** Where "Home" leads for each kind of account. */
const homes = { admin: '/admin', therapist: '/practice', client: '/account' };

/** The menu for whoever is signed in. */
export function useNavigation() {
    const page = usePage();
    const auth = computed(() => page.props.auth);
    const features = computed(() => page.props.features ?? {});
    const may = (item: { needs?: string }) =>
        !item.needs || auth.value.permissions.includes(item.needs);

    /** Tools outside the package stay visible but say which package has them. */
    const premium = (item: NavItem, feature: string): NavItem =>
        features.value[feature] ? item : { ...item, note: 'Premium' };

    const therapist = computed<NavGroup[]>(() => [
        {
            title: 'Navigation',
            items: [
                {
                    title: 'Overview',
                    href: '/practice',
                    icon: House,
                    exact: true,
                },
                {
                    title: 'Enquiries',
                    href: '/practice/enquiries',
                    icon: Inbox,
                },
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
                        title: 'Calendar',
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

    const groups = computed<NavGroup[]>(() => {
        if (auth.value.area === 'therapist') {
            return therapist.value;
        }

        if (auth.value.area !== 'admin') {
            return client;
        }

        const items = staff
            .filter(may)
            .map((item) =>
                item.items ? { ...item, items: item.items.filter(may) } : item,
            )
            .filter((item) => item.href || item.items?.length);

        return [{ title: 'Navigation', items }];
    });

    return { groups, home: computed(() => homes[auth.value.area ?? 'client']) };
}
