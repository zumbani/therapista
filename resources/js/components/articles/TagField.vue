<script setup lang="ts">
import { X } from '@lucide/vue';
import { ref } from 'vue';
import Field from '@/components/form/Field.vue';

/** Words typed one after another, each finished with Enter or a comma. */
defineProps<{ label: string; hint?: string; error?: string }>();
const model = defineModel<string[]>({ required: true });
const word = ref('');
const MAXIMUM = 10;

function add() {
    const found = word.value
        .split(',')
        .map((item) => item.trim().slice(0, 50))
        .filter(
            (item, index, all) =>
                item &&
                all.indexOf(item) === index &&
                !model.value.some(
                    (tag) => tag.toLowerCase() === item.toLowerCase(),
                ),
        );
    word.value = '';

    if (found.length) {
        model.value = [...model.value, ...found].slice(0, MAXIMUM);
    }
}
const remove = (tag: string) =>
    (model.value = model.value.filter((item) => item !== tag));
</script>

<template>
    <Field v-slot="field" :label="label" :hint="hint" :error="error">
        <span
            class="control flex min-h-10 flex-wrap items-center gap-1.5 py-1.5 focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/35"
        >
            <span
                v-for="tag in model"
                :key="tag"
                class="inline-flex items-center gap-1 rounded-md bg-secondary py-0.5 pr-0.5 pl-2 text-sm text-secondary-foreground"
            >
                {{ tag }}
                <button
                    type="button"
                    class="rounded p-1 hover:bg-foreground/10"
                    :aria-label="`Remove ${tag}`"
                    @click="remove(tag)"
                >
                    <X class="size-3.5" />
                </button>
            </span>
            <input
                v-if="model.length < MAXIMUM"
                v-model="word"
                v-bind="field"
                class="min-w-24 flex-1 bg-transparent py-0.5 outline-none"
                autocomplete="off"
                @keydown.enter.prevent="add"
                @keydown="
                    ($event as KeyboardEvent).key === ',' &&
                    ($event.preventDefault(), add())
                "
                @keydown.backspace="!word && remove(model.at(-1) ?? '')"
                @blur="add"
            />
        </span>
    </Field>
</template>
