<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import Accordion from '@/components/marketplace/Accordion.vue';
import PlanTable from '@/components/marketplace/PlanTable.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import type { PlanComparison, Seo } from '@/types';

defineProps<{
    plans: PlanComparison;
    faqs: { question: string; answer: string }[];
    seo: Seo;
}>();
const yearly = ref(false);
const steps = [
    [
        'Create your account',
        'Choose your profession and tell us who you are registered with.',
    ],
    [
        'Build your profile',
        'Add your services, fees, locations, medical aid plans and how you work.',
    ],
    [
        'Send your documents',
        'Our team checks your registration and qualifications.',
    ],
    ['Go live', 'Clients can find you and get in touch directly.'],
];
</script>

<template>
    <SeoHead :seo="seo" />
    <section class="bg-mist">
        <div class="shell py-16 sm:py-24">
            <h1 class="display max-w-3xl text-4xl leading-tight sm:text-6xl">
                Be found by the clients you can help
            </h1>
            <p
                class="mt-5 max-w-2xl text-lg leading-relaxed text-muted-foreground"
            >
                Therapista brings together psychologists, counsellors, social
                workers and other therapists across South Africa. You set your
                fees and keep all of them.
            </p>
            <div class="mt-8 flex flex-wrap gap-3">
                <Button size="lg" as-child
                    ><Link href="/register?type=therapist"
                        >Create your profile</Link
                    ></Button
                >
                <Button size="lg" variant="outline" as-child
                    ><a href="#packages">Compare packages</a></Button
                >
            </div>
        </div>
    </section>

    <section class="shell pt-16">
        <h2 class="display text-3xl">From sign-up to your first enquiry</h2>
        <ol class="mt-8 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
            <li
                v-for="(step, index) in steps"
                :key="step[0]"
                class="border-t-2 border-primary pt-5"
            >
                <p class="font-display text-2xl text-primary">
                    {{ index + 1 }}
                </p>
                <h3 class="mt-1 font-semibold">{{ step[0] }}</h3>
                <p class="mt-1 text-sm leading-relaxed text-muted-foreground">
                    {{ step[1] }}
                </p>
            </li>
        </ol>
    </section>

    <section id="packages" class="shell scroll-mt-20 pt-20">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="display text-3xl">Packages</h2>
                <p class="mt-2 max-w-xl text-muted-foreground">
                    Your package decides which tools you have. It never changes
                    your place in the search results.
                </p>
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
                        >First {{ plan.trial_days }} days free. No card needed
                        to start.</template
                    >
                    <template v-else>Cancel at any time.</template>
                </p>
                <Button
                    class="mt-6 self-start"
                    :variant="
                        index === plans.plans.length - 1 ? 'default' : 'outline'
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
        v-if="faqs.length"
        class="shell grid gap-8 pt-20 lg:grid-cols-[1fr_2fr]"
    >
        <h2 class="display text-3xl">Questions from practitioners</h2>
        <Accordion :items="faqs" />
    </section>
</template>
