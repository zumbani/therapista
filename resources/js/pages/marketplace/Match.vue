<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import ChoiceCards from '@/components/form/ChoiceCards.vue';
import Combobox from '@/components/form/Combobox.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import LocationField from '@/components/marketplace/LocationField.vue';
import type { Place } from '@/components/marketplace/LocationField.vue';
import TherapistCard from '@/components/marketplace/TherapistCard.vue';
import EmergencyNotice from '@/components/site/EmergencyNotice.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import type {
    Option,
    Paginated,
    SchemeOption,
    Seo,
    TherapistCard as Card,
} from '@/types';

const props = defineProps<{
    options: {
        categories: Option[];
        languages: Option[];
        populations: Option[];
        schemes: SchemeOption[];
    };
    answers: Record<string, string>;
    matches: Paginated<Card> | null;
    relaxed: string[];
    seo: Seo;
}>();

const step = ref(0);
const answers = reactive<Record<string, string | number | null>>({
    specialisation: props.answers.specialisation ?? null,
    for: props.answers.for ?? null,
    mode: props.answers.mode ?? null,
    province: null,
    city: null,
    suburb: null,
    scheme: props.answers.scheme ?? null,
    plan: props.answers.plan ?? null,
    max_fee: props.answers.max_fee ?? null,
    language: props.answers.language ?? null,
});
const mode = ref(props.answers.mode ?? 'any');
const plans = computed(
    () =>
        props.options.schemes.find((row) => row.value === answers.scheme)
            ?.plans ?? [],
);
const steps = [
    'What would you like help with?',
    'How would you like to meet?',
    'How will you pay?',
];

function setPlace(place: Place | null) {
    answers.province = place?.province ?? null;
    answers.city = place?.city ?? null;
    answers.suburb = place?.suburb ?? null;
}

function next() {
    if (step.value < steps.length - 1) {
        step.value++;

        return;
    }

    answers.mode = mode.value === 'any' ? null : mode.value;
    const query = Object.fromEntries(
        Object.entries(answers).filter(([, value]) => value),
    ) as Record<string, string>;
    router.get(
        '/find-your-match',
        Object.keys(query).length ? query : { sort: 'relevance' },
    );
}

const wishes: Record<string, string> = {
    language: 'language',
    max_fee: 'budget',
    for: 'who it is for',
    plan: 'medical aid plan',
    city: 'city',
    specialisation: 'specialisation',
};
const searchUrl = computed(
    () => `/therapists?${new URLSearchParams(props.answers).toString()}`,
);
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-10" :class="{ 'max-w-3xl': !matches }">
        <template v-if="matches">
            <h1 class="display text-4xl">
                {{
                    matches.total
                        ? 'Practitioners who may suit you'
                        : 'No matches yet'
                }}
            </h1>
            <p class="mt-3 max-w-2xl leading-relaxed text-muted-foreground">
                These match the practical answers you gave. This is not a
                diagnosis or clinical advice, and we did not store your answers.
            </p>
            <p
                v-if="relaxed.length && matches.total"
                class="mt-4 max-w-2xl rounded-lg bg-warn-soft p-3 text-sm"
            >
                Nobody matched everything, so we left out your
                {{ relaxed.map((key) => wishes[key]).join(' and ') }}.
            </p>
            <div class="mt-8 grid gap-5 lg:grid-cols-2">
                <h2 class="sr-only">Practitioners</h2>
                <TherapistCard
                    v-for="item in matches.data"
                    :key="item.id"
                    :therapist="item"
                />
            </div>
            <EmptyState
                v-if="!matches.total"
                title="Try fewer answers"
                text="New practitioners join regularly. Online sessions often have more options."
            />
            <div class="mt-8 flex flex-wrap gap-3">
                <Button variant="outline" as-child
                    ><Link href="/find-your-match">Start again</Link></Button
                >
                <Button v-if="matches.total && !relaxed.length" as-child
                    ><Link :href="searchUrl"
                        >See all {{ matches.total }} in search</Link
                    ></Button
                >
            </div>
        </template>

        <template v-else>
            <h1 class="display text-4xl">Help me choose</h1>
            <p class="mt-3 leading-relaxed text-muted-foreground">
                Three short steps about practical things. Skip anything you
                like. We do not store your answers.
            </p>
            <form class="panel mt-8" @submit.prevent="next">
                <p class="text-sm text-muted-foreground" aria-live="polite">
                    Step {{ step + 1 }} of {{ steps.length }}
                </p>
                <h2 class="display mt-1 text-2xl">{{ steps[step] }}</h2>
                <div class="mt-6 grid gap-6">
                    <template v-if="step === 0">
                        <Combobox
                            :model-value="answers.specialisation"
                            label="Concern or approach"
                            :options="options.categories"
                            placeholder="Anxiety, grief, couples…"
                            @update:model-value="
                                answers.specialisation =
                                    ($event as string) ?? null
                            "
                        />
                        <SelectField
                            v-model="answers.for"
                            label="Who is it for?"
                            placeholder="No preference"
                            :options="options.populations"
                        />
                        <SelectField
                            v-model="answers.language"
                            label="Language"
                            placeholder="No preference"
                            :options="options.languages"
                        />
                    </template>
                    <template v-else-if="step === 1">
                        <ChoiceCards
                            v-model="mode"
                            legend="Consultation"
                            hide-legend
                            columns="sm:grid-cols-3"
                            :options="[
                                { value: 'any', label: 'Either is fine' },
                                { value: 'online', label: 'Online' },
                                { value: 'in_person', label: 'Face-to-face' },
                            ]"
                        />
                        <LocationField
                            v-if="mode !== 'online'"
                            label="Where are you?"
                            @select="setPlace"
                        />
                    </template>
                    <template v-else>
                        <Combobox
                            :model-value="answers.scheme"
                            label="Medical aid"
                            :options="options.schemes"
                            placeholder="Leave empty if you pay yourself"
                            @update:model-value="
                                answers.scheme = ($event as string) ?? null;
                                answers.plan = null;
                            "
                        />
                        <SelectField
                            v-if="plans.length"
                            v-model="answers.plan"
                            label="Plan"
                            placeholder="I am not sure"
                            :options="plans"
                        />
                        <TextField
                            v-model="answers.max_fee"
                            label="Most you would pay for a session"
                            prefix="R"
                            type="number"
                            min="0"
                            optional
                        />
                    </template>
                </div>
                <div class="mt-8 flex justify-between gap-3">
                    <Button
                        v-if="step > 0"
                        type="button"
                        variant="ghost"
                        @click="step--"
                        >Back</Button
                    >
                    <Button type="submit" class="ml-auto">{{
                        step < steps.length - 1 ? 'Next' : 'Show practitioners'
                    }}</Button>
                </div>
            </form>
            <EmergencyNotice class="mt-8" />
        </template>
    </div>
</template>
