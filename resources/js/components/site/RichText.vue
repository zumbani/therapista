<script lang="ts">
import type { Token, Tokens } from 'marked';
import { defineComponent, h } from 'vue';
import type { PropType, VNodeChild } from 'vue';
import NoticeText from '@/components/content/NoticeText.vue';
import { decode, isSafeLink, readRichText } from '@/lib/richText';

/**
 * Shows text from the small editor. It builds elements one by one and never inserts
 * HTML, so nothing a visitor types can run or change the page.
 */
export default defineComponent({
    props: {
        text: { type: String as PropType<string | null>, default: '' },
        /** Words in bold that start the first paragraph. */
        lead: { type: String, default: '' },
        /** For text from visitors: show links as words, so nobody is sent anywhere. */
        noLinks: Boolean,
        /** Turn {emergency} and the like into telephone numbers. */
        numbers: Boolean,
        linkClass: { type: String, default: undefined },
    },
    setup(props, { slots }) {
        const text = (value: string): VNodeChild =>
            props.numbers
                ? h(NoticeText, {
                      text: decode(value),
                      linkClass: props.linkClass,
                  })
                : decode(value);
        const all = (tokens: Token[] = []): VNodeChild[] => tokens.map(element);

        function link(token: Tokens.Link): VNodeChild {
            if (props.noLinks || !isSafeLink(token.href)) {
                return token.text === token.href
                    ? token.href
                    : [...all(token.tokens), ` (${token.href})`];
            }

            return h(
                'a',
                {
                    href: decode(token.href),
                    class: props.linkClass,
                    rel: 'nofollow noopener ugc',
                },
                all(token.tokens),
            );
        }

        function element(token: Token): VNodeChild {
            switch (token.type) {
                case 'space':
                    return null;
                case 'br':
                    return h('br');
                case 'strong':
                case 'em':
                case 'paragraph':
                    return h(
                        token.type === 'paragraph' ? 'p' : token.type,
                        all(token.tokens),
                    );
                case 'link':
                    return link(token as Tokens.Link);
                case 'list': {
                    const list = token as Tokens.List;

                    return h(
                        list.ordered ? 'ol' : 'ul',
                        list.ordered && list.start !== 1
                            ? { start: Number(list.start) }
                            : {},
                        list.items.map((item) => h('li', all(item.tokens))),
                    );
                }
                default:
                    return 'tokens' in token && token.tokens?.length
                        ? all(token.tokens)
                        : text('text' in token ? token.text : token.raw);
            }
        }

        return () => {
            const tokens = readRichText(props.text ?? '').filter(
                (token) => token.type !== 'space',
            );
            const blocks = tokens.map((token) =>
                token.type === 'paragraph'
                    ? { isText: true, content: all(token.tokens) }
                    : { isText: false, content: [element(token)] },
            );

            // The lead and the ending share a line with the text where they can.
            if (props.lead) {
                const lead = [h('strong', props.lead), ' '];

                if (blocks[0]?.isText) {
                    blocks[0].content.unshift(...lead);
                } else {
                    blocks.unshift({ isText: true, content: lead });
                }
            }

            const ending = slots.default?.();

            if (ending) {
                const last = blocks.at(-1);

                if (last?.isText) {
                    last.content.push(' ', ...ending);
                } else {
                    blocks.push({ isText: true, content: ending });
                }
            }

            return h(
                'div',
                { class: 'rich-text' },
                blocks.map((block) =>
                    block.isText ? h('p', block.content) : block.content,
                ),
            );
        };
    },
});
</script>
