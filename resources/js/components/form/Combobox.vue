<script setup lang="ts">
import { Check, ChevronDown, X } from '@lucide/vue';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxGroup,
    ComboboxInput,
    ComboboxItem,
    ComboboxItemIndicator,
    ComboboxLabel,
    ComboboxPortal,
    ComboboxRoot,
    ComboboxTrigger,
    ComboboxViewport,
} from 'reka-ui';
import { computed, ref } from 'vue';
import Field from '@/components/form/Field.vue';
import type { Option } from '@/types';

/** A searchable list for one choice, or for several with `multiple`. */
const props = defineProps<{
    label: string;
    options: Option[];
    multiple?: boolean;
    placeholder?: string;
    error?: string;
    hint?: string;
    hideLabel?: boolean;
    optional?: boolean;
    /** Leave the chosen items out of the field, when the page lists them elsewhere. */
    hideChosen?: boolean;
}>();

type Value = string | number;
const model = defineModel<Value | Value[] | null>();
const search = ref('');
const isOpen = ref(false);

const normalise = (text: string) =>
    text
        .toLowerCase()
        .normalize('NFD')
        .replace(/[^a-z0-9]+/g, ' ');

const groups = computed(() => {
    const term = normalise(search.value).trim();
    const words = term.split(' ').filter(Boolean);
    const result = new Map<string, Option[]>();

    for (const option of props.options) {
        const text = normalise(
            `${option.label} ${option.keywords ?? ''} ${option.group ?? ''}`,
        );

        if (words.every((word) => text.includes(word))) {
            const key = option.group ?? '';
            result.set(key, [...(result.get(key) ?? []), option]);
        }
    }

    return [...result];
});

const chosen = computed(() =>
    Array.isArray(model.value)
        ? props.options.filter((option) =>
              (model.value as Value[]).includes(option.value),
          )
        : [],
);

const display = (value: unknown) =>
    props.multiple
        ? ''
        : (props.options.find((option) => option.value === value)?.label ?? '');

function remove(value: Value) {
    model.value = (model.value as Value[]).filter((item) => item !== value);
}
</script>

<template>
    <Field
        v-slot="field"
        :label="label"
        :error="error"
        :hint="hint"
        :hide-label="hideLabel"
        :optional="optional"
    >
        <ComboboxRoot
            v-model="model as Value"
            v-model:open="isOpen"
            :multiple="multiple"
            ignore-filter
            open-on-click
            class="relative"
        >
            <ComboboxAnchor
                class="control flex min-h-10 flex-wrap items-center gap-1.5 py-1.5 pr-16 focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/35"
            >
                <template v-if="multiple && !hideChosen">
                    <span
                        v-for="option in chosen"
                        :key="option.value"
                        class="inline-flex items-center gap-1 rounded-md bg-secondary py-0.5 pr-0.5 pl-2 text-sm text-secondary-foreground"
                    >
                        {{ option.label }}
                        <button
                            type="button"
                            class="rounded p-1 hover:bg-foreground/10"
                            :aria-label="`Remove ${option.label}`"
                            @click.stop="remove(option.value)"
                        >
                            <X class="size-3.5" />
                        </button>
                    </span>
                </template>
                <ComboboxInput
                    v-bind="field"
                    v-model="search"
                    :display-value="display"
                    :placeholder="
                        chosen.length && !hideChosen ? '' : placeholder
                    "
                    class="min-w-24 flex-1 bg-transparent py-0.5 outline-none placeholder:text-muted-foreground"
                    autocomplete="off"
                />
                <button
                    v-if="!multiple && model"
                    type="button"
                    class="absolute top-1/2 right-9 -translate-y-1/2 rounded p-1 text-muted-foreground hover:text-foreground"
                    :aria-label="`Clear ${label}`"
                    @click.stop="
                        model = null;
                        search = '';
                    "
                >
                    <X class="size-4" />
                </button>
                <ComboboxTrigger
                    class="absolute top-1/2 right-2 -translate-y-1/2 rounded p-1 text-muted-foreground"
                    :aria-label="`Show ${label} options`"
                >
                    <ChevronDown class="size-4" />
                </ComboboxTrigger>
            </ComboboxAnchor>

            <ComboboxPortal>
                <ComboboxContent
                    position="popper"
                    :side-offset="6"
                    class="z-50 w-(--reka-combobox-trigger-width) min-w-64 overflow-hidden rounded-lg border bg-popover text-popover-foreground shadow-lg"
                >
                    <ComboboxViewport class="max-h-72 overflow-y-auto p-1.5">
                        <ComboboxEmpty
                            class="px-3 py-6 text-center text-sm text-muted-foreground"
                        >
                            Nothing matches. Try another word.
                        </ComboboxEmpty>
                        <ComboboxGroup
                            v-for="[name, items] in groups"
                            :key="name"
                        >
                            <ComboboxLabel
                                v-if="name"
                                class="px-3 pt-3 pb-1 text-xs font-semibold text-muted-foreground"
                                >{{ name }}</ComboboxLabel
                            >
                            <ComboboxItem
                                v-for="option in items"
                                :key="option.value"
                                :value="option.value"
                                :text-value="option.label"
                                class="flex cursor-pointer items-start gap-2 rounded-md px-3 py-2 text-sm outline-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                            >
                                <span class="flex-1">
                                    {{ option.label }}
                                    <span
                                        v-if="option.description"
                                        class="mt-0.5 line-clamp-1 block text-xs text-muted-foreground"
                                        >{{ option.description }}</span
                                    >
                                </span>
                                <ComboboxItemIndicator>
                                    <Check class="mt-0.5 size-4 text-primary" />
                                </ComboboxItemIndicator>
                            </ComboboxItem>
                        </ComboboxGroup>
                    </ComboboxViewport>
                </ComboboxContent>
            </ComboboxPortal>
        </ComboboxRoot>
    </Field>
</template>
