<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import TextField from '@/components/form/TextField.vue';
import Modal from '@/components/site/Modal.vue';
import { useNavigation } from '@/composables/useNavigation';
import { toUrl } from '@/lib/utils';

/** Type a few letters to open a page, or to look up a therapist. */
const open = defineModel<boolean>('open', { required: true });
const term = ref('');
const { groups } = useNavigation();
const page = usePage();

const pages = computed(() =>
    groups.value.flatMap((group) =>
        group.items.flatMap((item) =>
            (item.items ?? [item]).map((entry) => ({
                title: entry.title,
                within: item.items ? item.title : '',
                href: toUrl(entry.href!),
            })),
        ),
    ),
);
const results = computed(() => {
    const words = term.value.toLowerCase().split(/\s+/).filter(Boolean);
    const found = pages.value.filter((entry) =>
        words.every((word) =>
            `${entry.title} ${entry.within}`.toLowerCase().includes(word),
        ),
    );

    if (
        words.length &&
        page.props.auth.permissions.includes('view therapists')
    ) {
        found.push({
            title: `Look for “${term.value.trim()}” in all therapists`,
            within: '',
            href: `/admin/therapists?q=${encodeURIComponent(term.value.trim())}`,
        });
    }

    return found;
});

watch(open, () => (term.value = ''));

function go() {
    if (results.value[0]) {
        open.value = false;
        router.visit(results.value[0].href);
    }
}
</script>

<template>
    <Modal v-model:open="open" title="Search or go to">
        <form role="search" @submit.prevent="go">
            <TextField
                v-model="term"
                type="search"
                label="A page or a name"
                autocomplete="off"
            />
        </form>
        <ul class="max-h-80 overflow-y-auto">
            <li v-for="(entry, index) in results" :key="entry.href">
                <Link
                    :href="entry.href"
                    class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm hover:bg-accent"
                    :class="{ 'bg-accent': term && index === 0 }"
                    @click="open = false"
                >
                    <Search
                        v-if="entry.href.includes('?')"
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <ArrowRight
                        v-else
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span>{{ entry.title }}</span>
                    <span
                        v-if="entry.within"
                        class="ml-auto text-xs text-muted-foreground"
                        >{{ entry.within }}</span
                    >
                </Link>
            </li>
            <li
                v-if="!results.length"
                class="px-3 py-2.5 text-sm text-muted-foreground"
            >
                No page has that name.
            </li>
        </ul>
    </Modal>
</template>
