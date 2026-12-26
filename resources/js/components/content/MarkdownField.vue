<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import {
    Bold,
    FileText,
    Film,
    Heading2,
    Image,
    Italic,
    Link2,
    List,
    ListOrdered,
    Quote,
} from '@lucide/vue';
import { nextTick, ref, useId, watch } from 'vue';
import MediaPicker from '@/components/content/MediaPicker.vue';
import Field from '@/components/form/Field.vue';
import type { MediaItem } from '@/types';

withDefaults(
    defineProps<{
        label: string;
        hint?: string;
        error?: string;
        required?: boolean;
        optional?: boolean;
        rows?: number;
    }>(),
    { rows: 18 },
);
const model = defineModel<string | null>();
const wrapper = `editor-${useId()}`;
const isPreview = ref(false);
const html = ref('');
const failed = ref(false);
const picker = ref<MediaItem['kind']>('image');
const isPicking = ref(false);
const preview = useHttp<{ text: string }, { html: string }>({ text: '' });

const area = () =>
    document.querySelector<HTMLTextAreaElement>(`#${wrapper} textarea`);

/** Replaces the selection, then selects the part that is likely to be typed over. */
async function replace(
    change: (selected: string) => [text: string, focus?: string],
    isBlock = false,
) {
    const element = area();
    const value = model.value ?? '';
    const start = element?.selectionStart ?? value.length;
    const end = element?.selectionEnd ?? value.length;
    const [text, focus] = change(value.slice(start, end));
    let before = value.slice(0, start);
    let after = value.slice(end);

    // Headings, lists and pictures need an empty line on both sides.
    if (isBlock) {
        before = before.trimEnd() ? `${before.trimEnd()}\n\n` : '';
        after = `\n\n${after.trimStart()}`;
    }

    model.value = before + text + after;
    await nextTick();
    // With nothing to type over, carry on after the text, below it if it stands alone.
    const from =
        before.length +
        (focus ? text.indexOf(focus) : text.length + (isBlock ? 2 : 0));
    element?.focus();
    element?.setSelectionRange(from, from + (focus?.length ?? 0));
}

const wrap = (mark: string, sample: string) =>
    replace((selected) => [
        `${mark}${selected || sample}${mark}`,
        selected || sample,
    ]);
const lines = (prefix: (index: number) => string, sample: string) =>
    replace((selected) => {
        const text = (selected || sample)
            .split('\n')
            .map((line, index) => prefix(index) + line)
            .join('\n');

        return [text, selected ? undefined : sample];
    }, true);
const link = () =>
    replace((selected) => [
        `[${selected || 'words to click'}](https://)`,
        selected ? 'https://' : 'words to click',
    ]);

const tools = [
    {
        label: 'Heading',
        icon: Heading2,
        run: () => lines(() => '## ', 'Heading'),
    },
    { label: 'Bold', icon: Bold, run: () => wrap('**', 'bold text') },
    { label: 'Italic', icon: Italic, run: () => wrap('*', 'italic text') },
    { label: 'List', icon: List, run: () => lines(() => '- ', 'First point') },
    {
        label: 'Numbered list',
        icon: ListOrdered,
        run: () => lines((index) => `${index + 1}. `, 'First step'),
    },
    {
        label: 'Highlighted note',
        icon: Quote,
        run: () => lines(() => '> ', 'Note'),
    },
    { label: 'Link', icon: Link2, run: link },
    { label: 'Picture', icon: Image, run: () => pick('image') },
    { label: 'Video', icon: Film, run: () => pick('video') },
    { label: 'Document', icon: FileText, run: () => pick('document') },
];

function pick(kind: MediaItem['kind']) {
    picker.value = kind;
    isPicking.value = true;
}

function insert(item: MediaItem) {
    // Brackets and quotes would end the description early.
    const clean = (words: string) => words.replace(/[[\]"<>\\]/g, '');

    if (item.kind === 'document') {
        void replace((selected) => [
            `[${clean(selected || item.name)} (${item.type}, ${item.size})](${item.url})`,
        ]);

        return;
    }

    // A video always needs a name. A picture may be decoration.
    const words = item.alt ?? (item.kind === 'video' ? item.name : '');
    void replace(() => [`![${clean(words)}](${item.url})`], true);
}

watch(isPreview, async (isOn) => {
    if (!isOn) {
        return;
    }

    failed.value = false;
    preview.text = model.value ?? '';

    try {
        html.value = (await preview.post('/admin/website/preview')).html;
    } catch {
        // The words themselves are safe in the text box.
        failed.value = true;
    }
});
</script>

<template>
    <div :id="wrapper">
        <Field
            v-slot="field"
            :label="label"
            :hint="hint"
            :error="error"
            :required="required"
            :optional="optional"
        >
            <div class="overflow-hidden rounded-lg border bg-card">
                <div
                    class="flex flex-wrap items-center gap-0.5 border-b bg-mist px-1.5 py-1"
                >
                    <button
                        v-for="tool in tools"
                        :key="tool.label"
                        type="button"
                        class="rounded p-2 hover:bg-accent disabled:opacity-40"
                        :title="tool.label"
                        :aria-label="tool.label"
                        :disabled="isPreview"
                        @click="tool.run"
                    >
                        <component :is="tool.icon" class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="ml-auto rounded px-3 py-1.5 text-sm font-medium hover:bg-accent"
                        :aria-pressed="isPreview"
                        @click="isPreview = !isPreview"
                    >
                        {{ isPreview ? 'Back to writing' : 'Preview' }}
                    </button>
                </div>
                <textarea
                    v-show="!isPreview"
                    v-model="model"
                    v-bind="field"
                    :rows="rows"
                    class="block w-full bg-transparent px-3 py-2.5 leading-relaxed"
                />
                <div v-if="isPreview" class="min-h-40 px-4 py-4">
                    <p v-if="failed" class="text-sm text-destructive">
                        The preview could not be loaded. Please try again.
                    </p>
                    <div v-else class="prose max-w-2xl" v-html="html" />
                </div>
            </div>
        </Field>
        <MediaPicker v-model:open="isPicking" :kind="picker" @pick="insert" />
    </div>
</template>
