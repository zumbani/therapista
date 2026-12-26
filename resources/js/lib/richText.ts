import { Marked } from 'marked';
import type { Token, Tokens } from 'marked';

/**
 * What the small editor writes: paragraphs, bold, italic, lists and links, kept as
 * Markdown. Anything else, such as "# 1" or "<b>", stays the words that were typed.
 */
const ignore = () => undefined;

export const basicMarked = () =>
    new Marked({
        breaks: true,
        tokenizer: {
            heading: ignore,
            lheading: ignore,
            blockquote: ignore,
            code: ignore,
            fences: ignore,
            html: ignore,
            table: ignore,
            hr: ignore,
            def: ignore,
            tag: ignore,
            codespan: ignore,
            del: ignore,
        },
    });

const entities: Record<string, string> = {
    '&amp;': '&',
    '&lt;': '<',
    '&gt;': '>',
    '&quot;': '"',
    '&#39;': "'",
    '&nbsp;': '\u00a0',
};
export const decode = (text: string) =>
    text.replace(
        /&(?:amp|lt|gt|quot|#39|nbsp);/g,
        (entity) => entities[entity],
    );

const reader = basicMarked();
export const readRichText = (text: string): Token[] => reader.lexer(text);

/** Links other than web, email, telephone and pages on this site are not followed. */
export const isSafeLink = (href: string) =>
    /^(https?:\/\/|mailto:|tel:|\/(?!\/)|#)/i.test(href);

function words(token: Token): string {
    switch (token.type) {
        case 'br':
        case 'space':
            return ' ';
        case 'list':
            return ` ${(token as Tokens.List).items.map(words).join(', ')}`;
        default:
            return 'tokens' in token && token.tokens?.length
                ? token.tokens.map(words).join('')
                : decode('text' in token ? String(token.text) : token.raw);
    }
}

/** The words alone, for single lines and short summaries. */
export const plainText = (text: string | null | undefined): string =>
    readRichText(text ?? '')
        .map(words)
        .join(' ')
        .replace(/\s+/g, ' ')
        .trim();
