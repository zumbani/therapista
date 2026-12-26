<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import Accordion from '@/components/marketplace/Accordion.vue';
import PlanTable from '@/components/marketplace/PlanTable.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import { useContent } from '@/composables/useContent';
import type { PlanComparison, Seo, SiteContent } from '@/types';

const props = defineProps<{
    content: SiteContent;
    plans: PlanComparison;
    faqs: { question: string; answer: string }[];
    seo: Seo;
}>();
const { text, rows, shows } = useContent(() => props.content);
const yearly = ref(false);
</script>

<template>
    <SeoHead :seo="seo" />
    <section class="bg-mist">
        <div class="shell py-16 sm:py-24">
            <h1 class="display max-w-3xl text-4xl leading-tight sm:text-6xl">
                {{ text('hero.heading') }}
            </h1>
            <RichText
                class="mt-5 max-w-2xl text-lg leading-relaxed text-muted-foreground"
                :text="text('hero.text')"
            />
            <div class="mt-8 flex flex-wrap gap-3">
                <Button size="lg" as-child
                    ><Link href="/register?type=therapist">{{
                        text('hero.button')
                    }}</Link></Button
                >
                <Button
                    v-if="shows('packages')"
                    size="lg"
                    variant="outline"
                    as-child
                    ><a href="#packages">Compare packages</a></Button
                >
            </div>
        </div>
    </section>

    <template v-for="section in content.order" :key="section"
        ><section v-if="section === 'steps'" class="shell pt-20">
            <h2 class="display text-3xl">{{ text('steps.heading') }}</h2>
            <ol class="mt-8 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
                <li
                    v-for="(step, index) in rows('steps.items')"
                    :key="index"
                    class="border-t-2 border-primary pt-5"
                >
                    <p class="font-display text-2xl text-primary">
                        {{ index + 1 }}
                    </p>
                    <h3 class="mt-1 font-semibold">{{ step.title }}</h3>
                    <RichText
                        class="mt-1 text-sm leading-relaxed text-muted-foreground"
                        :text="step.text"
                    />
                </li>
            </ol>
        </section>
        <section
            v-else-if="section === 'packages'"
            id="packages"
            class="shell scroll-mt-20 pt-20"
        >
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 class="display text-3xl">
                        {{ text('packages.heading') }}
                    </h2>
                    <RichText
                        class="mt-2 max-w-xl text-muted-foreground"
                        :text="text('packages.text')"
                    />
                </div>
                <div
                    class="flex rounded-lg bg-secondary p-1 text-sm"
                    role="group"
                    aria-label="Billing period"
                >
                    <button
                        v-for="option in [false, true]"
                        :key="String(option)"
                        type="button"
                        class="rounded-md px-4 py-2 font-medium"
                        :class="
                            yearly === option
                                ? 'bg-card shadow-sm'
                                : 'text-muted-foreground'
                        "
                        :aria-pressed="yearly === option"
                        @click="yearly = option"
                    >
                        {{ option ? 'Yearly' : 'Monthly' }}
                    </button>
                </div>
            </div>
            <div class="mt-8 grid gap-5 md:grid-cols-2">
                <div
                    v-for="(plan, index) in plans.plans"
                    :key="plan.key"
                    class="flex flex-col rounded-2xl border p-6 sm:p-8"
                    :class="
                        index === plans.plans.length - 1
                            ? 'border-primary bg-card'
                            : 'bg-card'
                    "
                >
                    <h3 class="font-display text-2xl font-medium">
                        {{ plan.name }}
                    </h3>
                    <p class="mt-1 text-muted-foreground">{{ plan.tagline }}</p>
                    <p class="mt-6">
                        <span class="font-display text-4xl font-medium">{{
                            yearly ? plan.annual : plan.monthly
                        }}</span>
                        <span class="text-muted-foreground">
                            a {{ yearly ? 'year' : 'month' }}</span
                        >
                    </p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        <template v-if="yearly"
                            >You save {{ plan.annual_saving }} a year.</template
                        >
                        <template v-else-if="plan.trial_days"
                            >First {{ plan.trial_days }} days free. No card
                            needed to start.</template
                        >
                        <template v-else>Cancel at any time.</template>
                    </p>
                    <Button
                        class="mt-6 self-start"
                        :variant="
                            index === plans.plans.length - 1
                                ? 'default'
                                : 'outline'
                        "
                        as-child
                        ><Link href="/register?type=therapist"
                            >Start with {{ plan.name }}</Link
                        ></Button
                    >
                </div>
            </div>
            <PlanTable :comparison="plans" class="mt-8" />
        </section>
        <section
            v-else-if="section === 'faqs' && faqs.length"
            class="shell grid gap-8 pt-20 lg:grid-cols-[1fr_2fr]"
        >
            <h2 class="display text-3xl">{{ text('faqs.heading') }}</h2>
            <Accordion :items="faqs" /></section
    ></template>
</template>
