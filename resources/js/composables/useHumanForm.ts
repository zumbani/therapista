import { useForm } from '@inertiajs/vue3';
import type { InertiaForm } from '@inertiajs/vue3';
import type { Challenge } from '@/types';

type HumanFields = {
    company_website: string;
    turnstile_token: string;
    form_started: string;
};

/** A public form, with the fields that the server's bot check expects. */
export function useHumanForm<
    T extends Record<string, string | number | boolean | null>,
>(challenge: Challenge, fields: T) {
    const form = useForm<Record<string, string | number | boolean | null>>({
        ...fields,
        company_website: '',
        turnstile_token: '',
        form_started: challenge.started,
    });

    return form as unknown as InertiaForm<T & HumanFields>;
}
