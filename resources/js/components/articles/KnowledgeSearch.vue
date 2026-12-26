<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import type { Option } from '@/types';

const props = defineProps<{
    categories: Option[];
    term?: string;
    category?: string;
}>();
const term = ref(props.term ?? '');
const category = ref(props.category ?? '');
const search = () =>
    router.get('/articles/search', {
        ...(term.value.trim() ? { q: term.value.trim() } : {}),
        ...(category.value ? { category: category.value } : {}),
    });
</script>

<template>
    <form
        role="search"
        class="flex flex-col gap-2 rounded-2xl border bg-card p-2 shadow-sm sm:flex-row sm:items-center"
        @submit.prevent="search"
    >
        <label class="flex flex-1 items-center gap-2 px-3">
            <Search class="size-5 text-muted-foreground" aria-hidden="true" />
            <span class="sr-only">Search articles</span>
            <input
                v-model="term"
                type="search"
                name="q"
                maxlength="100"
                class="h-11 min-w-0 flex-1 bg-transparent outline-none"
                placeholder="A topic, title or author"
            />
        </label>
        <select
            v-model="category"
            class="h-11 rounded-xl bg-muted/70 px-3 text-sm sm:max-w-56"
            aria-label="Category"
        >
            <option value="">All categories</option>
            <option
                v-for="item in categories"
                :key="item.value"
                :value="item.value"
            >
                {{ item.label }}
            </option>
        </select>
        <Button type="submit" class="h-11 px-6">Search</Button>
    </form>
</template>
