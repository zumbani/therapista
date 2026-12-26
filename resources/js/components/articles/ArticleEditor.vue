<script setup lang="ts">
import {
    AlignCenter,
    AlignLeft,
    AlignRight,
    Bold,
    BookMarked,
    Film,
    Image as ImageIcon,
    Italic,
    Link2,
    List,
    ListOrdered,
    Minus,
    Quote,
    Redo2,
    Table as TableIcon,
    Trash2,
    Underline,
    Undo2,
} from '@lucide/vue';
import { TableKit } from '@tiptap/extension-table';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import type { Component } from 'vue';
import PicturePicker from '@/components/articles/PicturePicker.vue';
import { Citation, Figure, Video, videoFrom } from '@/lib/articleNodes';
import { isSafeLink } from '@/lib/richText';
import type { ArticlePicture, ArticleSource } from '@/types';

/** The text of an article. Works with HTML that ArticleHtml on the server checks again. */
const props = defineProps<{
    sources: ArticleSource[];
    picturesUrl: string;
    canUpload: boolean;
    editable: boolean;
}>();
const model = defineModel<string>({ required: true });
const emit = defineEmits<{ words: [count: number]; addSource: [] }>();

let written = model.value;
const editor = useEditor({
    content: written,
    injectCSS: false,
    editable: props.editable,
    extensions: [
        StarterKit.configure({
            heading: { levels: [2, 3, 4] },
            code: false,
            codeBlock: false,
            strike: false,
            link: {
                openOnClick: false,
                defaultProtocol: 'https',
                isAllowedUri: (url) => isSafeLink(url),
            },
        }),
        TableKit.configure({ table: { resizable: false } }),
        Figure,
        Video,
        Citation.configure({
            numberOf: (key) =>
                props.sources.findIndex((source) => source.key === key) + 1,
        }),
    ],
    editorProps: {
        attributes: {
            role: 'textbox',
            'aria-multiline': 'true',
            'aria-label': 'Article text',
            class: 'prose article-text min-h-[28rem] px-4 py-5 text-base outline-none sm:px-8 sm:py-7',
        },
        // Pictures from other sites and documents would be lost on saving, so they never go in.
        transformPastedHTML: (html) => html.replace(/<img\b[^>]*>/gi, ''),
    },
    onCreate: () => count(),
    onUpdate: ({ editor: current }) => {
        written = current.isEmpty ? '' : current.getHTML();
        model.value = written;
        count();
    },
});

const count = () =>
    emit(
        'words',
        editor.value?.getText({ blockSeparator: ' ' }).match(/\S+/g)?.length ??
            0,
    );

/** Puts another text in its place, for example after someone else changed it. */
watch(model, (value) => {
    if (value !== written) {
        written = value;
        editor.value?.commands.setContent(value, { emitUpdate: false });
        count();
    }
});
watch(
    () => props.editable,
    (value) => editor.value?.setEditable(value),
);

// The numbers in the text follow the order of the sources.
watch(
    () => props.sources.map((source) => source.key).join(),
    () => {
        if (editor.value) {
            const { state, view } = editor.value;
            view.dom
                .querySelectorAll<HTMLElement>('sup[data-ref]')
                .forEach((mark) => {
                    const number =
                        props.sources.findIndex(
                            (source) => source.key === mark.dataset.ref,
                        ) + 1;
                    mark.textContent = number ? `[${number}]` : '[?]';
                });
            view.updateState(state);
        }
    },
    { flush: 'post' },
);

const chain = () => editor.value!.chain().focus();
const is = (name: string, attrs?: object) =>
    editor.value?.isActive(name, attrs) ?? false;

// Links and videos ----------------------------------------------------------------
const asking = ref<'link' | 'video' | 'source' | null>(null);
const address = ref('');
const problem = ref('');
const field = useTemplateRef<HTMLInputElement>('field');

async function ask(what: 'link' | 'video' | 'source') {
    asking.value = asking.value === what ? null : what;
    problem.value = '';
    address.value =
        what === 'link' ? (editor.value?.getAttributes('link').href ?? '') : '';
    await nextTick();
    field.value?.focus();
}

function finish() {
    let value = address.value.trim();
    problem.value = '';

    if (asking.value === 'video') {
        const video = videoFrom(value);

        if (!video) {
            problem.value =
                'Use the address of a video on YouTube or Vimeo, for example https://www.youtube.com/watch?v=…';

            return;
        }

        chain()
            .insertContent([{ type: 'video', attrs: { video } }])
            .run();
        asking.value = null;

        return;
    }

    if (!value) {
        chain().extendMarkRange('link').unsetLink().run();
        asking.value = null;

        return;
    }

    if (/^[^\s/@]+@[^\s/@]+$/.test(value)) {
        value = `mailto:${value}`;
    } else if (/^[\w-]+(\.[\w-]+)+/.test(value)) {
        value = `https://${value}`;
    }

    if (!isSafeLink(value) || /\s/.test(value)) {
        problem.value = 'Use a full address, for example https://example.com.';

        return;
    }

    if (editor.value?.state.selection.empty && !is('link')) {
        chain()
            .insertContent([
                {
                    type: 'text',
                    text: address.value.trim(),
                    marks: [{ type: 'link', attrs: { href: value } }],
                },
                { type: 'text', text: ' ' },
            ])
            .run();
    } else {
        chain().extendMarkRange('link').setLink({ href: value }).run();
    }

    asking.value = null;
}

function cite(source: ArticleSource) {
    chain()
        .insertContent({ type: 'citation', attrs: { ref: source.key } })
        .run();
    asking.value = null;
}

// Pictures ------------------------------------------------------------------------
const isPicking = ref(false);
const hasPicked = ref(false);
const isReplacing = ref(false);

function pick(replace = false) {
    isReplacing.value = replace;
    hasPicked.value = true;
    isPicking.value = true;
}

function insert(picture: ArticlePicture) {
    if (isReplacing.value) {
        chain()
            .updateAttributes('figure', {
                src: picture.url,
                alt: picture.alt ?? '',
            })
            .run();

        return;
    }

    chain()
        .insertContent([
            {
                type: 'figure',
                attrs: { src: picture.url, alt: picture.alt ?? '' },
                content: picture.caption
                    ? [{ type: 'text', text: picture.caption }]
                    : undefined,
            },
            { type: 'paragraph' },
        ])
        .run();
}

const picture = computed(() =>
    is('figure') ? editor.value!.getAttributes('figure') : null,
);
const change = (attributes: Record<string, string>) =>
    editor.value!.chain().updateAttributes('figure', attributes).run();

// The toolbar -----------------------------------------------------------------------
const block = computed({
    get: () => [2, 3, 4].find((level) => is('heading', { level })) ?? 0,
    set: (level) =>
        level
            ? chain()
                  .setHeading({ level: level as 2 | 3 | 4 })
                  .run()
            : chain().setParagraph().run(),
});

type Tool = {
    label: string;
    icon: Component;
    run: () => unknown;
    active?: boolean;
    disabled?: boolean;
};
const groups = computed<Tool[][]>(() => [
    [
        {
            label: 'Bold',
            icon: Bold,
            active: is('bold'),
            run: () => chain().toggleBold().run(),
        },
        {
            label: 'Italic',
            icon: Italic,
            active: is('italic'),
            run: () => chain().toggleItalic().run(),
        },
        {
            label: 'Underline',
            icon: Underline,
            active: is('underline'),
            run: () => chain().toggleUnderline().run(),
        },
        {
            label: 'Link',
            icon: Link2,
            active: is('link') || asking.value === 'link',
            run: () => ask('link'),
        },
    ],
    [
        {
            label: 'List',
            icon: List,
            active: is('bulletList'),
            run: () => chain().toggleBulletList().run(),
        },
        {
            label: 'Numbered list',
            icon: ListOrdered,
            active: is('orderedList'),
            run: () => chain().toggleOrderedList().run(),
        },
        {
            label: 'Quotation',
            icon: Quote,
            active: is('blockquote'),
            run: () => chain().toggleBlockquote().run(),
        },
        {
            label: 'Dividing line',
            icon: Minus,
            run: () => chain().setHorizontalRule().run(),
        },
    ],
    [
        { label: 'Picture', icon: ImageIcon, run: () => pick() },
        {
            label: 'Video',
            icon: Film,
            active: asking.value === 'video',
            run: () => ask('video'),
        },
        {
            label: 'Table',
            icon: TableIcon,
            active: is('table'),
            disabled: is('table'),
            run: () =>
                chain()
                    .insertTable({ rows: 3, cols: 3, withHeaderRow: true })
                    .run(),
        },
        {
            label: 'Cite a source',
            icon: BookMarked,
            active: asking.value === 'source',
            run: () => ask('source'),
        },
    ],
    [
        {
            label: 'Undo',
            icon: Undo2,
            disabled: !editor.value?.can().undo(),
            run: () => chain().undo().run(),
        },
        {
            label: 'Redo',
            icon: Redo2,
            disabled: !editor.value?.can().redo(),
            run: () => chain().redo().run(),
        },
    ],
]);
const alignments = [
    { value: 'left', label: 'Left', icon: AlignLeft },
    { value: 'center', label: 'Centre', icon: AlignCenter },
    { value: 'right', label: 'Right', icon: AlignRight },
];
const tableTools = computed(() => [
    { label: 'Add row', run: () => chain().addRowAfter().run() },
    { label: 'Add column', run: () => chain().addColumnAfter().run() },
    { label: 'Delete row', run: () => chain().deleteRow().run() },
    { label: 'Delete column', run: () => chain().deleteColumn().run() },
    { label: 'Heading row', run: () => chain().toggleHeaderRow().run() },
    { label: 'Delete table', run: () => chain().deleteTable().run() },
]);
</script>

<template>
    <div class="rounded-xl border bg-card shadow-xs">
        <div
            v-if="editable"
            class="sticky top-0 z-20 rounded-t-xl border-b bg-card"
        >
            <div
                class="flex flex-wrap items-center gap-x-1 gap-y-0.5 px-2 py-1.5"
                role="group"
                aria-label="Formatting"
            >
                <select
                    v-model="block"
                    class="mr-1 h-9 rounded-lg border bg-card px-2 text-sm"
                    aria-label="Kind of text"
                >
                    <option :value="0">Text</option>
                    <option :value="2">Heading</option>
                    <option :value="3">Smaller heading</option>
                    <option :value="4">Smallest heading</option>
                </select>
                <template v-for="(tools, index) in groups" :key="index">
                    <span
                        class="mx-1 h-5 w-px bg-border max-sm:hidden"
                        aria-hidden="true"
                    />
                    <button
                        v-for="tool in tools"
                        :key="tool.label"
                        type="button"
                        class="rounded-lg p-2.5 text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-40"
                        :class="{ 'bg-accent text-primary': tool.active }"
                        :title="tool.label"
                        :aria-label="tool.label"
                        :aria-pressed="tool.active"
                        :disabled="tool.disabled"
                        @mousedown.prevent
                        @click="tool.run"
                    >
                        <component :is="tool.icon" class="size-4" />
                    </button>
                </template>
            </div>
            <div
                v-if="asking === 'link' || asking === 'video'"
                class="border-t px-4 py-2.5 text-sm"
            >
                <div class="flex gap-3">
                    <input
                        ref="field"
                        v-model="address"
                        class="min-w-0 flex-1 bg-transparent outline-none"
                        :placeholder="
                            asking === 'link'
                                ? 'https://… or an email address'
                                : 'Address of a YouTube or Vimeo video'
                        "
                        :aria-label="
                            asking === 'link' ? 'Link address' : 'Video address'
                        "
                        @keydown.enter.prevent="finish"
                        @keydown.esc.stop.prevent="asking = null"
                    />
                    <button type="button" class="link" @click="finish">
                        {{
                            asking === 'link' && !address && is('link')
                                ? 'Remove'
                                : 'Add'
                        }}
                    </button>
                </div>
                <p v-if="problem" class="mt-1 text-destructive" role="alert">
                    {{ problem }}
                </p>
            </div>
            <div
                v-if="asking === 'source'"
                class="max-h-56 overflow-y-auto border-t px-4 py-2.5 text-sm"
            >
                <ul v-if="sources.length" class="mb-2 grid gap-1">
                    <li v-for="(source, index) in sources" :key="source.key">
                        <button
                            type="button"
                            class="w-full rounded-lg px-2 py-1.5 text-left hover:bg-accent"
                            @click="cite(source)"
                        >
                            [{{ index + 1 }}]
                            {{ source.title || 'Untitled source' }}
                        </button>
                    </li>
                </ul>
                <p v-else class="mb-2 text-muted-foreground">
                    Add your sources first. You can then point to them in the
                    text.
                </p>
                <button
                    type="button"
                    class="link"
                    @click="
                        asking = null;
                        emit('addSource');
                    "
                >
                    Add a source
                </button>
            </div>
            <div
                v-if="picture"
                class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t px-4 py-2.5 text-sm"
            >
                <label class="flex items-center gap-2"
                    >Size
                    <select
                        :value="picture.size"
                        class="h-9 rounded-lg border bg-card px-2"
                        @change="
                            change({
                                size: ($event.target as HTMLSelectElement)
                                    .value,
                            })
                        "
                    >
                        <option value="full">Full width</option>
                        <option value="medium">Medium</option>
                        <option value="small">Small</option>
                    </select></label
                >
                <span class="flex" role="group" aria-label="Position">
                    <button
                        v-for="item in alignments"
                        :key="item.value"
                        type="button"
                        class="rounded-lg p-2 hover:bg-accent disabled:opacity-40"
                        :class="{
                            'bg-accent text-primary':
                                picture.align === item.value,
                        }"
                        :disabled="picture.size === 'full'"
                        :aria-label="item.label"
                        :aria-pressed="picture.align === item.value"
                        @click="change({ align: item.value })"
                    >
                        <component :is="item.icon" class="size-4" />
                    </button>
                </span>
                <label class="flex min-w-60 flex-1 items-center gap-2"
                    >Description
                    <input
                        :value="picture.alt"
                        maxlength="255"
                        class="h-9 min-w-0 flex-1 rounded-lg border bg-card px-2"
                        placeholder="What the picture shows"
                        @input="
                            change({
                                alt: ($event.target as HTMLInputElement).value,
                            })
                        "
                /></label>
                <button type="button" class="link" @click="pick(true)">
                    Replace
                </button>
                <button
                    type="button"
                    class="flex items-center gap-1 text-destructive"
                    @click="chain().deleteNode('figure').run()"
                >
                    <Trash2 class="size-4" /> Remove
                </button>
                <p class="w-full text-xs text-muted-foreground">
                    Type the caption under the picture.
                </p>
            </div>
            <div
                v-if="is('table')"
                class="flex flex-wrap gap-x-4 gap-y-1 border-t px-4 py-2 text-sm"
            >
                <button
                    v-for="tool in tableTools"
                    :key="tool.label"
                    type="button"
                    class="py-1 hover:text-primary"
                    @mousedown.prevent
                    @click="tool.run"
                >
                    {{ tool.label }}
                </button>
            </div>
        </div>
        <EditorContent :editor="editor" />
        <PicturePicker
            v-if="hasPicked"
            v-model:open="isPicking"
            :url="picturesUrl"
            :can-upload="canUpload"
            @pick="insert"
        />
    </div>
</template>
