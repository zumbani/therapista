import { mergeAttributes, Node } from '@tiptap/core';

/** The parts of an article that ordinary formatting does not have. ArticleHtml on the server knows the same ones. */

const sites = {
    youtube:
        /^https?:\/\/(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([\w-]{11})(?:[?&#/].*)?$/,
    vimeo: /^https?:\/\/(?:www\.|player\.)?vimeo\.com\/(?:video\/)?(\d{6,12})(?:[?#/].*)?$/,
};

/** "youtube:abc" for the address of a video on a site we allow, otherwise null. */
export function videoFrom(address: string): string | null {
    for (const [site, pattern] of Object.entries(sites)) {
        const id = pattern.exec(address.trim())?.[1];

        if (id) {
            return `${site}:${id}`;
        }
    }

    return null;
}

const players: Record<string, string> = {
    youtube: 'https://www.youtube-nocookie.com/embed/',
    vimeo: 'https://player.vimeo.com/video/',
};

export const Figure = Node.create({
    name: 'figure',
    group: 'block',
    content: 'inline*',
    marks: 'bold italic link',
    draggable: true,
    isolating: true,
    addAttributes: () => ({
        src: {
            default: '',
            parseHTML: (element) =>
                element.querySelector('img')?.getAttribute('src'),
            renderHTML: () => ({}),
        },
        alt: {
            default: '',
            parseHTML: (element) =>
                element.querySelector('img')?.getAttribute('alt') ?? '',
            renderHTML: () => ({}),
        },
        size: {
            default: 'full',
            parseHTML: (element) => element.dataset.size ?? 'full',
            renderHTML: ({ size }) => ({ 'data-size': size }),
        },
        align: {
            default: 'center',
            parseHTML: (element) => element.dataset.align ?? 'center',
            renderHTML: ({ align }) => ({ 'data-align': align }),
        },
    }),
    parseHTML: () => [{ tag: 'figure', contentElement: 'figcaption' }],
    renderHTML: ({ node, HTMLAttributes }) => [
        'figure',
        HTMLAttributes,
        ['img', { src: node.attrs.src, alt: node.attrs.alt }],
        ['figcaption', 0],
    ],
});

export const Video = Node.create({
    name: 'video',
    group: 'block',
    atom: true,
    draggable: true,
    addAttributes: () => ({
        video: {
            default: '',
            parseHTML: (element) => element.dataset.video,
            renderHTML: ({ video }) => ({ 'data-video': video }),
        },
    }),
    parseHTML: () => [{ tag: 'div[data-video]' }],
    renderHTML: ({ HTMLAttributes }) => ['div', HTMLAttributes],
    addNodeView:
        () =>
        ({ node }) => {
            const [site, id] = String(node.attrs.video).split(':');
            const dom = document.createElement('div');
            dom.dataset.video = node.attrs.video;
            const frame = document.createElement('iframe');
            frame.src = `${players[site] ?? ''}${id}`;
            frame.title = 'Video';
            // Clicks select the video instead of playing it.
            frame.style.pointerEvents = 'none';
            dom.append(frame);

            return { dom };
        },
});

/** A number in the text that points to a source. The number itself follows the list of sources. */
export const Citation = Node.create<{ numberOf: (key: string) => number }>({
    name: 'citation',
    group: 'inline',
    inline: true,
    atom: true,
    addOptions: () => ({ numberOf: () => 0 }),
    addAttributes: () => ({
        ref: {
            default: '',
            parseHTML: (element) => element.dataset.ref,
            renderHTML: ({ ref }) => ({ 'data-ref': ref }),
        },
    }),
    parseHTML: () => [{ tag: 'sup[data-ref]' }],
    renderHTML: ({ HTMLAttributes }) => [
        'sup',
        mergeAttributes(HTMLAttributes),
    ],
    renderText: () => '',
    addNodeView() {
        return ({ node }) => {
            const dom = document.createElement('sup');
            dom.dataset.ref = node.attrs.ref;
            const number = this.options.numberOf(node.attrs.ref);
            dom.textContent = number ? `[${number}]` : '[?]';
            dom.title = number
                ? `Source ${number}`
                : 'This source was removed. Delete the mark or add the source again.';

            return { dom };
        };
    },
});
