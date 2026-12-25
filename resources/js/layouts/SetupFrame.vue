<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check, CircleAlert } from '@lucide/vue';
import { computed } from 'vue';
import FormErrors from '@/components/form/FormErrors.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type { Setup } from '@/types';

/** The sign-up steps, which become the profile editor once the listing exists. */
const props = defineProps<{
    setup: Setup;
    step: string;
    title: string;
    description: string;
    errorKeys?: string[];
    /** Hide the link to the next step when the page has its own. */
    noNext?: boolean;
}>();

const index = computed(() =>
    props.setup.steps.findIndex((item) => item.key === props.step),
);
const current = computed(() => props.setup.steps[index.value]);
const next = computed(() => props.setup.steps[index.value + 1]);
const previous = computed(() => props.setup.steps[index.value - 1]);
</script>

<template>
    <PageShell :title="title" :description="description">
        <template v-if="!setup.submitted" #above>
            <p class="mb-1 text-sm text-muted-foreground">
                Step {{ index + 1 }} of {{ setup.steps.length }}
            </p>
        </template>
        <div
            class="grid grid-cols-1 gap-8 lg:grid-cols-[13rem_minmax(0,1fr)] lg:gap-12"
        >
            <nav aria-label="Profile steps">
                <ol
                    class="flex gap-1 overflow-x-auto pb-2 lg:sticky lg:top-6 lg:flex-col lg:pb-0"
                >
                    <li
                        v-for="item in setup.steps"
                        :key="item.key"
                        class="shrink-0"
                    >
                        <Link
                            :href="item.href"
                            class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm hover:bg-accent"
                            :class="
                                item.key === step
                                    ? 'bg-secondary font-medium text-secondary-foreground'
                                    : 'text-muted-foreground'
                            "
                            :aria-current="
                                item.key === step ? 'step' : undefined
                            "
                        >
                            <span
                                class="flex size-5 shrink-0 items-center justify-center rounded-full border"
                                :class="
                                    item.done
                                        ? 'border-good bg-good text-background'
                                        : 'border-input'
                                "
                                ><Check
                                    v-if="item.done"
                                    class="size-3.5"
                                    aria-hidden="true"
                            /></span>
                            {{ item.label
                            }}<span class="sr-only">{{
                                item.done ? ' (done)' : ' (not done)'
                            }}</span>
                        </Link>
                    </li>
                </ol>
            </nav>
            <div class="min-w-0">
                <p
                    v-if="setup.submitted && current?.missing"
                    class="mb-6 flex gap-2 rounded-lg bg-warn-soft p-3 text-sm"
                >
                    <CircleAlert
                        class="mt-0.5 size-4 shrink-0 text-warn"
                        aria-hidden="true"
                    />{{ current.missing }}
                </p>
                <FormErrors :keys="errorKeys" class="mb-6" />
                <slot />
                <div
                    v-if="!noNext"
                    class="mt-10 flex justify-between gap-3 border-t pt-6"
                >
                    <Button v-if="previous" variant="ghost" as-child
                        ><Link :href="previous.href"
                            >Back to {{ previous.label.toLowerCase() }}</Link
                        ></Button
                    >
                    <Button
                        v-if="next"
                        variant="outline"
                        class="ml-auto"
                        as-child
                        ><Link :href="next.href"
                            >Next: {{ next.label.toLowerCase() }}</Link
                        ></Button
                    >
                </div>
            </div>
        </div>
    </PageShell>
</template>
