import type { ContentRow, SiteContent } from '@/types';

/** Reads wording that administrators edit under Admin, Website, by "section.field". */
export function useContent(content: () => SiteContent) {
    const value = (key: string) => {
        const [section, field] = key.split('.');

        return content().text[section]?.[field];
    };

    return {
        text(key: string): string {
            const found = value(key);

            return typeof found === 'string' ? found : '';
        },
        rows(key: string): ContentRow[] {
            const found = value(key);

            return Array.isArray(found) ? found : [];
        },
        shows: (section: string) => content().order.includes(section),
    };
}
