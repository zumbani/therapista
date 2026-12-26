<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import type { Contributor } from '@/types';

defineProps<{ person: Contributor }>();
</script>

<template>
    <div
        class="relative flex items-center gap-4 rounded-2xl border bg-card p-4 hover:shadow-md"
    >
        <PersonAvatar
            :name="person.name"
            :photo="person.photo"
            class="size-16 shrink-0 text-xl"
        />
        <p class="min-w-0 text-sm">
            <Link
                :href="`/articles/authors/${person.slug}`"
                class="block text-base font-medium after:absolute after:inset-0"
                >{{ person.name }}</Link
            >
            <span class="block text-muted-foreground">{{ person.title }}</span>
            <span class="mt-1 block"
                >{{ person.articles }}
                {{ person.articles === 1 ? 'article' : 'articles'
                }}<template v-if="person.recognitions.length"
                    >, {{ person.recognitions[0] }}</template
                ></span
            >
        </p>
    </div>
</template>
