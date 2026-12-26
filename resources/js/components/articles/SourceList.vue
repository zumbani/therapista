<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import TextField from '@/components/form/TextField.vue';
import { Button } from '@/components/ui/button';
import type { ArticleSource } from '@/types';

/** The bibliography. Its order gives the numbers in the text. */
defineProps<{ errors: Record<string, string> }>();
const model = defineModel<ArticleSource[]>({ required: true });
const open = ref<string | null>(null);

function add() {
    const key = Array.from(
        crypto.getRandomValues(new Uint8Array(8)),
        (byte) => 'abcdefghijklmnopqrstuvwxyz234567'[byte % 32],
    ).join('');
    model.value = [
        ...model.value,
        {
            key,
            title: '',
            author: null,
            publication: null,
            published_on: null,
            doi: null,
            url: null,
            notes: null,
        },
    ];
    open.value = key;
}

function move(index: number, by: number) {
    const rows = [...model.value];
    rows.splice(index + by, 0, ...rows.splice(index, 1));
    model.value = rows;
}
const fields = [
    { name: 'author', label: 'Author', hint: undefined, max: 300 },
    {
        name: 'publication',
        label: 'Journal, book or website',
        hint: undefined,
        max: 200,
    },
    {
        name: 'published_on',
        label: 'Date',
        hint: 'For example 2024 or 12 March 2024.',
        max: 40,
    },
    {
        name: 'doi',
        label: 'DOI',
        hint: 'For example 10.1000/xyz123.',
        max: 150,
    },
    { name: 'url', label: 'Web address', hint: undefined, max: 500 },
    { name: 'notes', label: 'Notes', hint: undefined, max: 500 },
] as const;
defineExpose({ add });
</script>

<template>
    <section class="panel" aria-labelledby="sources-heading">
        <h2 id="sources-heading" class="font-semibold">Sources</h2>
        <p class="mt-1 text-sm text-muted-foreground">
            List only sources you have read, and check that readers can find
            them. Use the bookmark button in the text to cite one.
        </p>
        <ol v-if="model.length" class="mt-4 divide-y border-y">
            <li v-for="(source, index) in model" :key="source.key" class="py-3">
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="min-w-0 flex-1 text-left text-sm font-medium"
                        :aria-expanded="open === source.key"
                        @click="open = open === source.key ? null : source.key"
                    >
                        [{{ index + 1 }}] {{ source.title || 'New source' }}
                    </button>
                    <button
                        type="button"
                        class="rounded p-2 hover:bg-accent disabled:opacity-30"
                        :disabled="index === 0"
                        :aria-label="`Move source ${index + 1} up`"
                        @click="move(index, -1)"
                    >
                        <ArrowUp class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded p-2 hover:bg-accent disabled:opacity-30"
                        :disabled="index === model.length - 1"
                        :aria-label="`Move source ${index + 1} down`"
                        @click="move(index, 1)"
                    >
                        <ArrowDown class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded p-2 text-muted-foreground hover:text-destructive"
                        :aria-label="`Remove source ${index + 1}`"
                        @click="model = model.filter((row) => row !== source)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </div>
                <div
                    v-if="
                        open === source.key ||
                        Object.keys(errors).some((key) =>
                            key.startsWith(`references.${index}.`),
                        )
                    "
                    class="mt-3 grid gap-4 sm:grid-cols-2"
                >
                    <TextField
                        v-model="source.title"
                        v-focus="open === source.key && !source.title"
                        label="Title"
                        class="sm:col-span-2"
                        :maxlength="300"
                        :error="errors[`references.${index}.title`]"
                        required
                    />
                    <TextField
                        v-for="field in fields"
                        :key="field.name"
                        v-model="source[field.name]"
                        :label="field.label"
                        :hint="field.hint"
                        :maxlength="field.max"
                        :error="errors[`references.${index}.${field.name}`]"
                        optional
                    />
                </div>
            </li>
        </ol>
        <Button type="button" variant="outline" class="mt-4" @click="add"
            ><Plus /> Add a source</Button
        >
    </section>
</template>
