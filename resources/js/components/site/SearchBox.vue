<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import TextField from '@/components/form/TextField.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    url: string;
    value?: string;
    label: string;
    /** Other filters to keep while searching. */
    keep?: Record<string, string | null | undefined>;
}>();
const term = ref(props.value ?? '');
const search = () =>
    router.get(
        props.url,
        Object.fromEntries(
            Object.entries({ ...props.keep, q: term.value }).filter(
                ([, value]) => value,
            ),
        ) as Record<string, string>,
        { preserveState: true },
    );
</script>

<template>
    <form role="search" class="flex items-end gap-2" @submit.prevent="search">
        <TextField
            v-model="term"
            type="search"
            :label="label"
            :placeholder="label"
            hide-label
            class="w-64"
        />
        <Button type="submit" variant="outline">Search</Button>
    </form>
</template>
