<script setup lang="ts">
import { plainText } from '@/lib/richText';
import RichText from '@/components/site/RichText.vue';
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import TextField from '@/components/form/TextField.vue';
import CategoryIcon from '@/components/marketplace/CategoryIcon.vue';
import Crumbs from '@/components/site/Crumbs.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { useContent } from '@/composables/useContent';
import type { Seo, SiteContent } from '@/types';

const props = defineProps<{
    content: SiteContent;
    groups: {
        name: string;
        description: string | null;
        items: {
            name: string;
            slug: string;
            description: string | null;
            icon: string | null;
        }[];
    }[];
    seo: Seo;
}>();
const { text } = useContent(() => props.content);

const term = ref('');
const shown = computed(() =>
    props.groups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) =>
                `${item.name} ${item.description ?? ''}`
                    .toLowerCase()
                    .includes(term.value.trim().toLowerCase()),
            ),
        }))
        .filter((group) => group.items.length),
);
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-8">
        <Crumbs :items="seo.breadcrumbs" />
        <h1 class="display mt-3 text-4xl">{{ text('intro.heading') }}</h1>
        <RichText
            class="mt-3 max-w-2xl leading-relaxed text-muted-foreground"
            :text="text('intro.text')"
        />
        <TextField
            v-model="term"
            type="search"
            class="mt-6 max-w-md"
            label="Filter this list"
            placeholder="For example grief or EMDR"
        />

        <section v-for="group in shown" :key="group.name" class="mt-12">
            <h2 class="display text-2xl">{{ group.name }}</h2>
            <RichText
                v-if="group.description"
                class="mt-1 text-sm text-muted-foreground"
                :text="group.description"
            />
            <ul class="mt-5 grid gap-x-10 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="item in group.items"
                    :key="item.slug"
                    class="flex gap-3 border-t py-4"
                >
                    <CategoryIcon
                        :name="item.icon"
                        class="mt-0.5 size-5 shrink-0 text-primary"
                    />
                    <div>
                        <Link
                            :href="`/specialisations/${item.slug}`"
                            class="font-medium hover:text-primary hover:underline"
                            >{{ item.name }}</Link
                        >
                        <p
                            v-if="item.description"
                            class="mt-0.5 line-clamp-2 text-sm text-muted-foreground"
                        >
                            {{ plainText(item.description) }}
                        </p>
                    </div>
                </li>
            </ul>
        </section>
        <EmptyState
            v-if="!shown.length"
            class="mt-10"
            title="Nothing matches that word"
            text="Try a simpler word, or answer a few questions and we will suggest practitioners."
        >
            <Link href="/find-your-match" class="link">Help me choose</Link>
        </EmptyState>
    </div>
</template>
