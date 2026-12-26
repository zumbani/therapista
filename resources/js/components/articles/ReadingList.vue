<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import TextField from '@/components/form/TextField.vue';
import { Button } from '@/components/ui/button';

type Suggestion = { title: string; url: string };
defineProps<{ errors: Record<string, string> }>();
const model = defineModel<Suggestion[]>({ required: true });

const add = () => (model.value = [...model.value, { title: '', url: '' }]);
const remove = (index: number) =>
    (model.value = model.value.filter((_, other) => other !== index));
</script>

<template>
    <section class="panel" aria-labelledby="reading-heading">
        <h2 id="reading-heading" class="font-semibold">Suggested reading</h2>
        <p class="mt-1 text-sm text-muted-foreground">
            Pages you recommend, here on Therapista or elsewhere.
        </p>
        <ul v-if="model.length">
            <li
                v-for="(item, index) in model"
                :key="index"
                class="mt-4 grid grid-cols-[1fr_auto] items-start gap-3 sm:grid-cols-[1fr_1fr_auto]"
            >
                <TextField
                    v-model="item.title"
                    label="Title"
                    :maxlength="200"
                    :error="errors[`suggested_reading.${index}.title`]"
                />
                <TextField
                    v-model="item.url"
                    label="Web address"
                    :maxlength="500"
                    class="max-sm:col-start-1"
                    :error="errors[`suggested_reading.${index}.url`]"
                />
                <button
                    type="button"
                    class="mt-7 rounded p-2 text-muted-foreground hover:text-destructive max-sm:col-start-2 max-sm:row-start-1"
                    :aria-label="`Remove ${item.title || 'suggestion'}`"
                    @click="remove(index)"
                >
                    <Trash2 class="size-4" />
                </button>
            </li>
        </ul>
        <Button
            v-if="model.length < 10"
            type="button"
            variant="outline"
            class="mt-4"
            @click="add"
            ><Plus /> Add a suggestion</Button
        >
    </section>
</template>
