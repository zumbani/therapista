<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Combobox from '@/components/form/Combobox.vue';
import SelectField from '@/components/form/SelectField.vue';
import LocationField from '@/components/marketplace/LocationField.vue';
import type { Place } from '@/components/marketplace/LocationField.vue';
import MedicalAidNotice from '@/components/marketplace/MedicalAidNotice.vue';
import Crumbs from '@/components/site/Crumbs.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import { useContent } from '@/composables/useContent';
import type { Option, Seo, SiteContent } from '@/types';

type SchemeRow = {
    name: string;
    short_name: string;
    slug: string;
    membership: string;
    administrator: string | null;
    popular: boolean;
    plans: Option[];
};
const props = defineProps<{
    content: SiteContent;
    schemes: SchemeRow[];
    seo: Seo;
}>();
const { text } = useContent(() => props.content);

const scheme = ref<string | null>(null);
const plan = ref<string | number | null>(null);
const place = ref<Place | null>(null);
const mode = ref<string | null>(null);

const options = computed(() =>
    props.schemes.map((row) => ({
        value: row.slug,
        label: row.short_name,
        keywords: row.name,
        group: row.popular
            ? 'Most searched'
            : row.membership === 'open'
              ? 'Other open schemes'
              : 'Restricted schemes',
    })),
);
const plans = computed(
    () => props.schemes.find((row) => row.slug === scheme.value)?.plans ?? [],
);
const groups = computed(() => [
    {
        title: text('open.heading'),
        note: text('open.text'),
        rows: props.schemes.filter((row) => row.membership === 'open'),
    },
    {
        title: text('restricted.heading'),
        note: text('restricted.text'),
        rows: props.schemes.filter((row) => row.membership !== 'open'),
    },
]);

function search() {
    const query = {
        scheme: scheme.value,
        plan: plan.value,
        province: place.value?.province,
        city: place.value?.city,
        suburb: place.value?.suburb,
        mode: mode.value,
    };
    router.get(
        '/therapists',
        Object.fromEntries(
            Object.entries(query).filter(([, value]) => value),
        ) as Record<string, string>,
    );
}
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-8">
        <Crumbs :items="seo.breadcrumbs" />
        <h1 class="display mt-3 max-w-3xl text-4xl">
            {{ text('intro.heading') }}
        </h1>
        <RichText
            class="mt-3 max-w-2xl leading-relaxed text-muted-foreground"
            :text="text('intro.text')"
        />

        <form
            class="mt-8 grid gap-4 rounded-2xl bg-mist p-5 sm:p-6 md:grid-cols-2 lg:grid-cols-4"
            @submit.prevent="search"
        >
            <Combobox
                :model-value="scheme"
                label="Medical scheme"
                :options="options"
                placeholder="Search for your scheme"
                @update:model-value="
                    scheme = ($event as string) ?? null;
                    plan = null;
                "
            />
            <SelectField
                v-model="plan"
                label="Plan"
                :options="plans"
                :disabled="!plans.length"
                :placeholder="
                    scheme && !plans.length
                        ? 'No plans listed yet'
                        : 'I am not sure'
                "
            />
            <LocationField label="Where?" @select="place = $event" />
            <SelectField
                v-model="mode"
                label="Consultation"
                placeholder="Online or face-to-face"
                :options="[
                    { value: 'online', label: 'Online' },
                    { value: 'in_person', label: 'Face-to-face' },
                ]"
            />
            <Button
                type="submit"
                class="md:col-span-2 lg:col-span-1"
                :disabled="!scheme"
                >Search</Button
            >
        </form>
        <MedicalAidNotice class="mt-6 max-w-4xl" />

        <section v-for="group in groups" :key="group.title" class="mt-12">
            <h2 class="display text-2xl">{{ group.title }}</h2>
            <RichText
                class="mt-1 text-sm text-muted-foreground"
                :text="group.note"
            />
            <ul class="mt-4 grid gap-x-10 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="row in group.rows"
                    :key="row.slug"
                    class="border-t py-3"
                >
                    <Link
                        :href="`/medical-aid/${row.slug}`"
                        class="font-medium hover:text-primary hover:underline"
                        >{{ row.short_name }}</Link
                    >
                    <p class="text-sm text-muted-foreground">
                        <template v-if="row.plans.length"
                            >{{ row.plans.length }}
                            {{
                                row.plans.length === 1 ? 'plan' : 'plans'
                            }}</template
                        ><template v-else>{{ row.name }}</template>
                    </p>
                </li>
            </ul>
        </section>
    </div>
</template>
