<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Star, X } from '@lucide/vue';
import { computed } from 'vue';
import Combobox from '@/components/form/Combobox.vue';
import { Button } from '@/components/ui/button';
import SetupFrame from '@/layouts/SetupFrame.vue';
import type { Option, Setup } from '@/types';

const props = defineProps<{
    setup: Setup;
    selected: { slug: string; primary: boolean }[];
    limit: number | null;
    options: Option[];
}>();

const form = useForm({
    categories: props.selected.map((item) => item.slug),
    primary: props.selected
        .filter((item) => item.primary)
        .map((item) => item.slug),
});
const chosen = computed(() =>
    form.categories
        .map((slug) => props.options.find((item) => item.value === slug))
        .filter((item): item is Option => !!item),
);
const isFull = computed(
    () => props.limit !== null && form.categories.length >= props.limit,
);

function choose(value: unknown) {
    const next = (value as string[]) ?? [];

    // Taking one away is always allowed, also when a smaller package leaves someone over the limit.
    if (
        next.length > form.categories.length &&
        props.limit !== null &&
        next.length > props.limit
    ) {
        return;
    }

    form.categories = next;
    form.primary = form.primary.filter((slug) => next.includes(slug));
}

const star = (slug: string) =>
    (form.primary = form.primary.includes(slug)
        ? form.primary.filter((item) => item !== slug)
        : [...form.primary, slug]);

const save = () =>
    form.put('/practice/setup/specialisations', {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults();

            if (!props.setup.submitted) {
                router.visit('/practice/setup/locations');
            }
        },
    });
</script>

<template>
    <SetupFrame
        :setup="setup"
        step="specialisations"
        title="Specialisations"
        description="Choose the concerns, approaches and client groups you have real training or experience in. Star up to five that you do most."
    >
        <form class="grid gap-6" @submit.prevent="save">
            <Combobox
                multiple
                hide-chosen
                label="Add a specialisation"
                :options="options"
                :model-value="form.categories"
                placeholder="Search for anxiety, EMDR, couples…"
                :hint="
                    limit === null
                        ? `${form.categories.length} chosen`
                        : `${form.categories.length} of ${limit} chosen${isFull ? '. Remove one to add another, or see the Premium package.' : ''}`
                "
                @update:model-value="choose"
            />
            <ul
                v-if="chosen.length"
                class="divide-y border-y"
                aria-label="Your specialisations"
            >
                <li
                    v-for="item in chosen"
                    :key="item.value"
                    class="flex items-center justify-between gap-3 py-2.5"
                >
                    <span>
                        <span class="font-medium">{{ item.label }}</span>
                        <span class="ml-2 text-sm text-muted-foreground">{{
                            item.group
                        }}</span>
                    </span>
                    <span class="flex shrink-0">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :aria-pressed="
                                form.primary.includes(String(item.value))
                            "
                            :disabled="
                                form.primary.length >= 5 &&
                                !form.primary.includes(String(item.value))
                            "
                            @click="star(String(item.value))"
                            ><Star
                                :class="{
                                    'fill-clay text-clay':
                                        form.primary.includes(
                                            String(item.value),
                                        ),
                                }"
                            />Main focus</Button
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            :aria-label="`Remove ${item.label}`"
                            @click="
                                choose(
                                    form.categories.filter(
                                        (slug) => slug !== item.value,
                                    ),
                                )
                            "
                            ><X
                        /></Button>
                    </span>
                </li>
            </ul>
            <p
                v-if="form.errors.categories || form.errors.primary"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ form.errors.categories || form.errors.primary }}
            </p>
            <Button
                type="submit"
                class="justify-self-start"
                :disabled="form.processing || !form.categories.length"
                >{{ setup.submitted ? 'Save' : 'Save and continue' }}</Button
            >
        </form>
    </SetupFrame>
</template>
