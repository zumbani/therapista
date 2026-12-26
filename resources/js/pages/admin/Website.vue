<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageShell from '@/components/site/PageShell.vue';

type Row = {
    key: string;
    label: string;
    url: string;
    shared: boolean;
    has_draft: boolean;
    updated: string | null;
};
const props = defineProps<{ pages: Row[] }>();
const groups = computed(() => [
    { title: 'Pages', rows: props.pages.filter((row) => !row.shared) },
    {
        title: 'Shown on every page',
        rows: props.pages.filter((row) => row.shared),
    },
]);
</script>

<template>
    <PageShell
        title="Page wording"
        description="Change the words, pictures and order of sections on the main pages. Save a draft to look at it first, or publish straight away."
        narrow
    >
        <section v-for="group in groups" :key="group.title" class="panel mb-6">
            <h2 class="display text-2xl">{{ group.title }}</h2>
            <ul class="mt-2 -mb-3 divide-y">
                <li v-for="row in group.rows" :key="row.key">
                    <Link
                        :href="`/admin/website/${row.key}`"
                        class="flex flex-wrap items-center justify-between gap-x-4 py-3.5 hover:text-primary"
                    >
                        <span class="font-medium"
                            >{{ row.label
                            }}<span
                                v-if="!row.shared"
                                class="ml-2 text-sm font-normal text-muted-foreground"
                                >{{ row.url }}</span
                            ></span
                        >
                        <span class="text-sm text-muted-foreground"
                            ><strong
                                v-if="row.has_draft"
                                class="mr-3 rounded bg-warn-soft px-2 py-0.5 font-medium text-foreground"
                                >Draft waiting</strong
                            >{{
                                row.updated
                                    ? `Changed ${row.updated}`
                                    : 'Original wording'
                            }}</span
                        >
                    </Link>
                </li>
            </ul>
        </section>
        <p class="text-sm leading-relaxed text-muted-foreground">
            About, How it works, the legal pages and pages you add yourself are
            under
            <Link href="/admin/data/pages" class="link">Pages and articles</Link
            >.
        </p>
    </PageShell>
</template>
