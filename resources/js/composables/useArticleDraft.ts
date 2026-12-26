import { router } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import { sendJson } from '@/lib/request';
import type { ArticleDesk, ArticleDocument } from '@/types';

type Saved = {
    version: number;
    saved_at: string;
    missing: Record<string, string>;
    warnings: string[];
    errors?: Record<string, string[]>;
};

/** Long enough to finish a sentence, short enough to lose little. */
const PAUSE = 2500;

/** Keeps an article saved while someone writes, and notices when another window saved it too. */
export function useArticleDraft(desk: ArticleDesk, url: string) {
    const document = reactive<ArticleDocument>(
        JSON.parse(JSON.stringify(desk.article.document)),
    );
    const state = ref<
        'saved' | 'dirty' | 'saving' | 'failed' | 'refused' | 'conflict'
    >('saved');
    const savedAt = ref<string | null>(null);
    const errors = ref<Record<string, string>>({});
    const missing = ref(desk.missing);
    const warnings = ref(desk.warnings);
    let version = desk.article.version;
    let changes = 0;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let running: Promise<boolean> | null = null;

    watch(document, () => {
        changes++;

        // Someone has to decide first which of the two texts to keep.
        if (state.value === 'conflict') {
            return;
        }

        if (state.value !== 'saving') {
            state.value = 'dirty';
        }

        clearTimeout(timer);
        timer = setTimeout(() => void save(true), PAUSE);
    });

    /** Resolves to true once everything written so far is on the server. */
    async function save(isAutomatic = false): Promise<boolean> {
        clearTimeout(timer);

        if (running) {
            await running;
        }

        if (state.value === 'conflict') {
            return false;
        }

        if (state.value === 'saved' && isAutomatic) {
            return true;
        }

        running = send(isAutomatic).finally(() => (running = null));

        return running;
    }

    async function send(isAutomatic: boolean): Promise<boolean> {
        const sent = changes;
        state.value = 'saving';
        const answer = await sendJson<Saved>('PUT', url, {
            ...document,
            version,
            autosave: isAutomatic,
        }).catch(() => null);

        if (answer?.status === 200) {
            version = answer.data.version;
            savedAt.value = answer.data.saved_at;
            missing.value = answer.data.missing;
            warnings.value = answer.data.warnings;
            errors.value = {};
            state.value = changes === sent ? 'saved' : 'dirty';

            if (changes !== sent) {
                timer = setTimeout(() => void save(true), PAUSE);
            }

            return true;
        }

        if (answer?.status === 409) {
            theirs = answer.data.version;
            state.value = 'conflict';
        } else if (answer?.status === 422) {
            errors.value = Object.fromEntries(
                Object.entries(answer.data.errors ?? {}).map(
                    ([field, messages]) => [field, messages[0]],
                ),
            );
            state.value = 'refused';
        } else {
            state.value = 'failed';
            // The connection may come back.
            timer = setTimeout(() => void save(true), PAUSE * 6);
        }

        return false;
    }

    // Two windows ----------------------------------------------------------------
    let theirs = version;

    /** Saves this text over the other one, which stays in the earlier versions. */
    function keepMine() {
        version = theirs;
        state.value = 'dirty';

        return save();
    }

    function useTheirs() {
        state.value = 'saved';
        router.visit(window.location.href, { preserveState: false });
    }

    // Leaving ----------------------------------------------------------------------
    const isUnsaved = computed(() => state.value !== 'saved');
    const onUnload = (event: BeforeUnloadEvent) => {
        if (isUnsaved.value) {
            event.preventDefault();
        }
    };
    let stop: (() => void) | undefined;
    onMounted(() => {
        window.addEventListener('beforeunload', onUnload);
        stop = router.on('before', (event) => {
            if (
                isUnsaved.value &&
                event.detail.visit.method === 'get' &&
                !event.detail.visit.prefetch &&
                !window.confirm(
                    'Your last changes are not saved yet. Leave anyway?',
                )
            ) {
                event.preventDefault();
            }
        });
    });
    onBeforeUnmount(() => {
        clearTimeout(timer);
        window.removeEventListener('beforeunload', onUnload);
        stop?.();
    });

    const status = computed(
        () =>
            ({
                saved: savedAt.value ? `Saved at ${savedAt.value}` : 'Saved',
                dirty: 'Not saved yet',
                saving: 'Saving…',
                failed: 'Not saved. We will try again.',
                refused: 'Not saved. Please correct the fields in red.',
                conflict: 'Not saved. Someone else changed this article.',
            })[state.value],
    );

    return {
        document,
        state,
        status,
        errors,
        missing,
        warnings,
        save,
        keepMine,
        useTheirs,
    };
}
