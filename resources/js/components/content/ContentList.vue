<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import ContentField from '@/components/content/ContentField.vue';
import { Button } from '@/components/ui/button';
import type { ContentListDefinition, ContentRow, Option } from '@/types';

/** Rows an administrator can add, remove and reorder, such as menu links or steps. */
const props = defineProps<{
    field: ContentListDefinition;
    links: Option[];
    name: string;
    errors: Record<string, string>;
}>();
const rows = defineModel<ContentRow[]>({ required: true });

const move = (from: number, to: number) => {
    const next = [...rows.value];
    next.splice(to, 0, ...next.splice(from, 1));
    rows.value = next;
};
const add = () =>
    (rows.value = [
        ...rows.value,
        Object.fromEntries(
            Object.keys(props.field.fields).map((key) => [key, '']),
        ),
    ]);
const remove = (index: number) =>
    (rows.value = rows.value.filter((_, other) => other !== index));
</script>

<template>
    <fieldset>
        <legend class="text-sm font-medium">{{ field.label }}</legend>
        <ol class="mt-2 grid gap-3">
            <li
                v-for="(row, index) in rows"
                :key="index"
                class="flex items-start gap-2 rounded-lg bg-mist p-3"
            >
                <div
                    class="grid flex-1 gap-3"
                    :class="{ 'md:grid-cols-2': field.fields.url }"
                >
                    <ContentField
                        v-for="(item, key) in field.fields"
                        :key="key"
                        v-model="row[key]"
                        :field="item"
                        :links="links"
                        :error="errors[`${name}.${index}.${key}`]"
                    />
                </div>
                <div class="flex flex-col">
                    <button
                        type="button"
                        class="rounded p-1.5 hover:bg-accent disabled:opacity-30"
                        :disabled="index === 0"
                        :aria-label="`Move ${field.item} ${index + 1} up`"
                        @click="move(index, index - 1)"
                    >
                        <ArrowUp class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded p-1.5 hover:bg-accent disabled:opacity-30"
                        :disabled="index === rows.length - 1"
                        :aria-label="`Move ${field.item} ${index + 1} down`"
                        @click="move(index, index + 1)"
                    >
                        <ArrowDown class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded p-1.5 text-destructive hover:bg-accent"
                        :aria-label="`Remove ${field.item} ${index + 1}`"
                        @click="remove(index)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </div>
            </li>
        </ol>
        <Button
            v-if="rows.length < 20"
            type="button"
            variant="outline"
            size="sm"
            class="mt-3"
            @click="add"
            ><Plus aria-hidden="true" />Add {{ field.item }}</Button
        >
    </fieldset>
</template>
