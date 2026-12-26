<script setup lang="ts">
import {
    Bold,
    FileText,
    Film,
    Heading2,
    Heading3,
    Image as ImageIcon,
    Italic,
    Link2,
    List,
    ListOrdered,
    Quote,
} from '@lucide/vue';
import Image from '@tiptap/extension-image';
import { Markdown } from '@tiptap/markdown';
import StarterKit from '@tiptap/starter-kit';
import type { marked } from 'marked';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import {
    computed,
    defineAsyncComponent,
    nextTick,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import type { Component } from 'vue';
import { basicMarked, isSafeLink } from '@/lib/richText';
import type { EditorTools, MediaItem } from '@/types';

/** The formatting editor behind AreaField, which loads it in the browser only. */
const props = defineProps<{
    label: string;
    tools: EditorTools;
    noLinks: boolean;
    rows: number;
    /** id and aria attributes from Field. */
    field: Record<string, unknown>;
    autofocus: boolean;
}>();
const model = defineModel<string | null>({ required: true });
const MediaPicker = defineAsyncComponent(
    () => import('@/components/content/MediaPicker.vue'),
);

const isBasic = props.tools === 'basic';
const off = isBasic ? (false as const) : undefined;
// The media library's videos are written like pictures and shown as players.
const Media = Image.extend({
    renderHTML({ HTMLAttributes }) {
        return /\.(mp4|webm)$/.test(String(HTMLAttributes.src))
            ? ['video', { src: HTMLAttributes.src, controls: '' }]
            : ['img', HTMLAttributes];
    },
});

const attributes = (): Record<string, string> => ({
    ...Object.fromEntries(
        Object.entries(props.field)
            .filter(([, value]) => value !== undefined)
            .map(([key, value]) => [key, String(value)]),
    ),
    role: 'textbox',
    'aria-multiline': 'true',
    'aria-label': props.label,
    class: `${isBasic ? 'rich-text' : 'prose'} px-3 py-2.5 leading-relaxed outline-none`,
    style: `min-height: ${props.rows * 1.625 + 1.25}rem`,
});

/** Tidies what the editor writes: no empty paragraphs, {suicide_line} left whole, and "&" and "5 < 6" as typed. */
const tidy = (text: string) =>
    text
        .replace(/^&nbsp;$/gm, '')
        .replace(/\n{3,}/g, '\n\n')
        .replace(/(\w)\\_(?=\w)/g, '$1_')
        .replace(/&lt;(?=[\s\d])/g, '<')
        .replace(/(\S[^\S\n]*)&gt;/g, '$1>')
        .replace(/&amp;(?!#?\w+;)/g, '&')
        .trim();

let written = model.value ?? '';
const editor = useEditor({
    content: written,
    contentType: 'markdown',
    injectCSS: false,
    autofocus: props.autofocus ? 'end' : false,
    extensions: [
        StarterKit.configure({
            heading: off,
            blockquote: off,
            code: off,
            codeBlock: off,
            horizontalRule: off,
            strike: false,
            underline: false,
            trailingNode: off,
            link: props.noLinks
                ? false
                : {
                      openOnClick: false,
                      defaultProtocol: 'https',
                      isAllowedUri: (url) => isSafeLink(url),
                  },
        }),
        ...(props.tools === 'page' ? [Media] : []),
        isBasic
            ? Markdown.configure({
                  // The library asks for the whole module, and uses only what an instance has.
                  marked: basicMarked() as unknown as typeof marked,
              })
            : Markdown,
    ],
    editorProps: { attributes },
    onUpdate: ({ editor: current }) => {
        written = current.isEmpty ? '' : tidy(current.getMarkdown());
        model.value = written;
    },
});

// A form that is reset or filled in from elsewhere.
watch(model, (value) => {
    if ((value ?? '') !== written) {
        written = value ?? '';
        editor.value?.commands.setContent(written, {
            contentType: 'markdown',
            emitUpdate: false,
        });
    }
});

// The error and its description change after a failed save.
watch(
    () => props.field,
    () => editor.value?.setOptions({ editorProps: { attributes } }),
);

const chain = () => editor.value!.chain().focus();
const isLinking = ref(false);
const address = ref('');
const addressField = useTemplateRef<HTMLInputElement>('addressField');
const linkProblem = ref(false);

async function openLink() {
    address.value = editor.value?.getAttributes('link').href ?? '';
    linkProblem.value = false;
    isLinking.value = !isLinking.value;
    await nextTick();
    addressField.value?.focus();
}

function applyLink() {
    let href = address.value.trim();

    if (!href) {
        chain().extendMarkRange('link').unsetLink().run();
        isLinking.value = false;

        return;
    }

    if (/^[^\s/@]+@[^\s/@]+$/.test(href)) {
        href = `mailto:${href}`;
    } else if (/^[\w-]+(\.[\w-]+)+/.test(href)) {
        href = `https://${href}`;
    }

    linkProblem.value = !isSafeLink(href) || /\s/.test(href);

    if (linkProblem.value) {
        return;
    }

    if (editor.value?.state.selection.empty && !editor.value.isActive('link')) {
        insertLink(address.value.trim(), href);
    } else {
        chain().extendMarkRange('link').setLink({ href }).run();
    }

    isLinking.value = false;
}

const insertLink = (text: string, href: string) =>
    chain()
        .insertContent([
            { type: 'text', text, marks: [{ type: 'link', attrs: { href } }] },
            { type: 'text', text: ' ' },
        ])
        .run();

const picker = ref<MediaItem['kind']>('image');
const isPicking = ref(false);
const hasPicked = ref(false);

function pick(kind: MediaItem['kind']) {
    picker.value = kind;
    hasPicked.value = true;
    isPicking.value = true;
}

function insert(item: MediaItem) {
    if (item.kind === 'document') {
        insertLink(`${item.name} (${item.type}, ${item.size})`, item.url);

        return;
    }

    // A video always needs a name. A picture may be decoration.
    const alt = item.alt ?? (item.kind === 'video' ? item.name : '');
    chain()
        .insertContent([
            { type: 'image', attrs: { src: item.url, alt } },
            { type: 'paragraph' },
        ])
        .run();
}

type Tool = {
    label: string;
    icon: Component;
    run: () => unknown;
    active?: boolean;
};
const buttons = computed<Tool[]>(() => {
    const is = (name: string, attrs?: object) =>
        editor.value?.isActive(name, attrs) ?? false;
    const list: (Tool | false)[] = [
        !isBasic && {
            label: 'Heading',
            icon: Heading2,
            active: is('heading', { level: 2 }),
            run: () => chain().toggleHeading({ level: 2 }).run(),
        },
        !isBasic && {
            label: 'Smaller heading',
            icon: Heading3,
            active: is('heading', { level: 3 }),
            run: () => chain().toggleHeading({ level: 3 }).run(),
        },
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
        !isBasic && {
            label: 'Highlighted note',
            icon: Quote,
            active: is('blockquote'),
            run: () => chain().toggleBlockquote().run(),
        },
        !props.noLinks && {
            label: 'Link',
            icon: Link2,
            active: is('link'),
            run: openLink,
        },
        ...(props.tools === 'page'
            ? [
                  {
                      label: 'Picture',
                      icon: ImageIcon,
                      run: () => pick('image'),
                  },
                  { label: 'Video', icon: Film, run: () => pick('video') },
                  {
                      label: 'Document',
                      icon: FileText,
                      run: () => pick('document'),
                  },
              ]
            : []),
    ];

    return list.filter((tool) => tool !== false);
});
</script>

<template>
    <div
        class="control p-0 focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/35"
    >
        <div
            class="sticky top-0 z-10 flex flex-wrap gap-0.5 rounded-t-lg border-b bg-card px-1 py-0.5"
            role="group"
            :aria-label="`Formatting for ${label}`"
        >
            <button
                v-for="tool in buttons"
                :key="tool.label"
                type="button"
                class="rounded p-2 text-muted-foreground hover:bg-accent hover:text-foreground"
                :class="{ 'bg-accent text-primary': tool.active }"
                :title="tool.label"
                :aria-label="tool.label"
                :aria-pressed="tool.active"
                @mousedown.prevent
                @click="tool.run"
            >
                <component :is="tool.icon" class="size-4" />
            </button>
        </div>
        <div v-if="isLinking" class="border-b px-3 py-2 text-sm">
            <div class="flex gap-2">
                <input
                    ref="addressField"
                    v-model="address"
                    class="min-w-0 flex-1 bg-transparent outline-none"
                    placeholder="https://… or an email address"
                    aria-label="Link address"
                    @keydown.enter.prevent="applyLink"
                    @keydown.esc.stop.prevent="isLinking = false"
                />
                <button type="button" class="link" @click="applyLink">
                    {{
                        address || !editor?.isActive('link') ? 'Add' : 'Remove'
                    }}
                </button>
            </div>
            <p v-if="linkProblem" class="text-destructive" role="alert">
                Use a full address, for example https://example.com.
            </p>
        </div>
        <EditorContent :editor="editor" />
        <MediaPicker
            v-if="hasPicked"
            v-model:open="isPicking"
            :kind="picker"
            @pick="insert"
        />
    </div>
</template>
