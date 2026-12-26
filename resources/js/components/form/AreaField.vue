<script setup lang="ts">
import {
    computed,
    onBeforeUnmount,
    onMounted,
    shallowRef,
    useTemplateRef,
} from 'vue';
import Field from '@/components/form/Field.vue';
import type { EditorTools } from '@/types';

defineOptions({ inheritAttrs: false });
const props = withDefaults(
    defineProps<{
        label: string;
        error?: string;
        hint?: string;
        required?: boolean;
        optional?: boolean;
        rows?: number;
        maxlength?: number;
        /** basic: bold, italic, lists, links. article: headings and notes too. page: media as well. */
        tools?: EditorTools;
        /** For visitors, whose links would not be shown as links. */
        noLinks?: boolean;
        /** Where formatting cannot be shown, such as search results. */
        plain?: boolean;
    }>(),
    { rows: 4, tools: 'basic' },
);

/** Markdown, unless plain. */
const model = defineModel<string | null>();
const left = computed(() =>
    props.maxlength ? props.maxlength - (model.value?.length ?? 0) : null,
);

// The plain box works until the editor has loaded, or if it never does.
const box = useTemplateRef<HTMLTextAreaElement>('box');
const editor = shallowRef<
    (typeof import('@/components/form/RichEditor.vue'))['default'] | null
>(null);
const hadFocus = shallowRef(false);

async function load() {
    const loaded = await import('@/components/form/RichEditor.vue').catch(
        () => null,
    );
    hadFocus.value = document.activeElement === box.value;
    editor.value = loaded?.default ?? null;
}

// The editor is large, so it is fetched only when its box is about to be seen.
let observer: IntersectionObserver | undefined;
onMounted(() => {
    if (props.plain || !box.value) {
        return;
    }

    observer = new IntersectionObserver(
        (entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                observer?.disconnect();
                void load();
            }
        },
        { rootMargin: '300px' },
    );
    observer.observe(box.value);
});
onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <Field
        v-slot="field"
        :label="label"
        :error="error"
        :hint="hint"
        :required="required"
        :optional="optional"
        :class="$attrs.class"
    >
        <component
            :is="editor"
            v-if="editor"
            :model-value="model ?? null"
            :label="label"
            :tools="tools"
            :no-links="noLinks"
            :rows="rows"
            :field="field"
            :autofocus="hadFocus"
            @update:model-value="model = $event"
        />
        <textarea
            v-else
            ref="box"
            v-model="model"
            v-bind="{ ...field, ...$attrs, class: undefined }"
            :rows="rows"
            :maxlength="maxlength"
            class="control leading-relaxed"
        />
        <span
            v-if="left !== null && maxlength && left < maxlength / 4"
            class="text-right text-xs"
            :class="left < 0 ? 'text-destructive' : 'text-muted-foreground'"
            role="status"
            >{{
                left < 0
                    ? `${-left} characters too many`
                    : `${left} characters left`
            }}</span
        >
    </Field>
</template>
