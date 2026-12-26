import type { Directive } from 'vue';
import type { SiteContent } from '@/types';
import type { Auth } from '@/types/auth';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            features: Record<string, boolean | number | null> | null;
            site: {
                email: string;
                phone: string;
                emergency: string;
                suicide_line: string;
                mental_health_line: string;
            };
            layout: {
                menus: SiteContent;
                notices: SiteContent;
                preview: boolean;
            };
            sidebarOpen: boolean;
            /** What staff or a therapist still have to deal with. Null for clients. */
            waiting: { label: string; count: number; href: string }[] | null;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
