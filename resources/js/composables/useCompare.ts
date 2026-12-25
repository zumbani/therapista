import { useSessionStorage } from '@vueuse/core';
import { computed } from 'vue';

export const COMPARE_LIMIT = 4;

/** Practitioners picked for comparison, kept in this browser tab only. */
const picked = useSessionStorage<{ slug: string; name: string }[]>(
    'therapista-compare',
    [],
    { initOnMounted: true },
);

export function useCompare() {
    const has = (slug: string) =>
        picked.value.some((item) => item.slug === slug);

    function toggle(therapist: { slug: string; name: string }) {
        if (has(therapist.slug)) {
            picked.value = picked.value.filter(
                (item) => item.slug !== therapist.slug,
            );
        } else if (picked.value.length < COMPARE_LIMIT) {
            picked.value = [
                ...picked.value,
                { slug: therapist.slug, name: therapist.name },
            ];
        }
    }

    return {
        picked,
        has,
        toggle,
        isFull: computed(() => picked.value.length >= COMPARE_LIMIT),
        url: computed(
            () => `/compare?ids=${picked.value.map((p) => p.slug).join(',')}`,
        ),
        clear: () => (picked.value = []),
    };
}
