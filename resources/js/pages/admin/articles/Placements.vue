<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Trash2 } from '@lucide/vue';
import { reactive, ref } from 'vue';
import Combobox from '@/components/form/Combobox.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type { Option } from '@/types';

type Row = {
    article_id: number;
    title: string;
    author: string;
    is_live: boolean;
    is_over: boolean;
    starts_at: string | null;
    ends_at: string | null;
};
const props = defineProps<{
    placements: {
        value: string;
        label: string;
        help: string;
        articles: Row[];
    }[];
    articles: Option[];
}>();

const lists = reactive(
    props.placements.map((item) => ({
        ...item,
        articles: item.articles.map((row) => ({ ...row })),
        isDirty: false,
    })),
);
type List = (typeof lists)[number];
const saving = ref<string | null>(null);

function add(list: List, id: number | null) {
    const article = props.articles.find((item) => item.value === id);

    if (article && !list.articles.some((row) => row.article_id === id)) {
        list.articles.push({
            article_id: Number(article.value),
            title: article.label,
            author: article.description ?? '',
            is_live: true,
            is_over: false,
            starts_at: null,
            ends_at: null,
        });
        list.isDirty = true;
    }
}

function move(list: List, index: number, by: number) {
    list.articles.splice(index + by, 0, ...list.articles.splice(index, 1));
    list.isDirty = true;
}

const save = (list: List) =>
    router.put(
        `/admin/articles/placements/${list.value}`,
        {
            articles: list.articles.map((row) => ({
                article_id: row.article_id,
                starts_at: row.starts_at || null,
                ends_at: row.ends_at || null,
            })),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (saving.value = list.value),
            onFinish: () => (saving.value = null),
            onSuccess: () => (list.isDirty = false),
        },
    );
const problems = Array.from({ length: 20 }, (_, index) => [
    `articles.${index}.ends_at`,
    `articles.${index}.article_id`,
]).flat();
</script>

<template>
    <PageShell
        title="Featured positions"
        description="Choose which published articles stand out, in which order, and from when until when. Times are South African."
    >
        <FormErrors class="mb-5" :keys="problems" />
        <div class="grid items-start gap-6 xl:grid-cols-2">
            <section v-for="list in lists" :key="list.value" class="panel">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-semibold">{{ list.label }}</h2>
                    <Button
                        type="button"
                        size="sm"
                        :disabled="!list.isDirty || saving === list.value"
                        @click="save(list)"
                        >Save</Button
                    >
                </div>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ list.help }}
                </p>
                <ol v-if="list.articles.length" class="mt-4 divide-y border-y">
                    <li
                        v-for="(row, index) in list.articles"
                        :key="row.article_id"
                        class="py-3"
                    >
                        <div class="flex items-start gap-1">
                            <p class="min-w-0 flex-1 text-sm">
                                <strong class="font-medium">{{
                                    row.title
                                }}</strong>
                                <span class="block text-muted-foreground"
                                    >{{ row.author
                                    }}<template v-if="!row.is_live"
                                        >. Offline, so not shown</template
                                    ><template v-else-if="row.is_over"
                                        >. Ended</template
                                    ></span
                                >
                            </p>
                            <button
                                type="button"
                                class="rounded p-2 hover:bg-accent disabled:opacity-30"
                                :disabled="index === 0"
                                :aria-label="`Move ${row.title} up`"
                                @click="move(list, index, -1)"
                            >
                                <ArrowUp class="size-4" />
                            </button>
                            <button
                                type="button"
                                class="rounded p-2 hover:bg-accent disabled:opacity-30"
                                :disabled="index === list.articles.length - 1"
                                :aria-label="`Move ${row.title} down`"
                                @click="move(list, index, 1)"
                            >
                                <ArrowDown class="size-4" />
                            </button>
                            <button
                                type="button"
                                class="rounded p-2 text-muted-foreground hover:text-destructive"
                                :aria-label="`Remove ${row.title}`"
                                @click="
                                    list.articles.splice(index, 1);
                                    list.isDirty = true;
                                "
                            >
                                <Trash2 class="size-4" />
                            </button>
                        </div>
                        <div class="mt-2 grid gap-3 2xl:grid-cols-2">
                            <TextField
                                v-model="row.starts_at"
                                type="datetime-local"
                                label="From"
                                optional
                                @input="list.isDirty = true"
                            />
                            <TextField
                                v-model="row.ends_at"
                                type="datetime-local"
                                label="Until"
                                optional
                                @input="list.isDirty = true"
                            />
                        </div>
                    </li>
                </ol>
                <Combobox
                    :key="list.articles.length"
                    :model-value="null"
                    class="mt-4"
                    label="Add an article"
                    placeholder="Search by title"
                    :options="articles"
                    @update:model-value="add(list, $event as number | null)"
                />
            </section>
        </div>
    </PageShell>
</template>
