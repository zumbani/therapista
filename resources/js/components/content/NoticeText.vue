<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** A notice in which {emergency}, {suicide_line} and {mental_health_line} become numbers to tap. */
const props = defineProps<{ text: string; linkClass?: string }>();
const site = usePage().props.site;
const numbers: Record<string, string> = {
    '{emergency}': site.emergency,
    '{suicide_line}': site.suicide_line,
    '{mental_health_line}': site.mental_health_line,
};
const parts = computed(() =>
    props.text.split(/(\{(?:emergency|suicide_line|mental_health_line)\})/),
);
</script>

<template>
    <template v-for="(part, index) in parts" :key="index"
        ><a
            v-if="numbers[part]"
            :href="`tel:${numbers[part].replace(/\s/g, '')}`"
            class="whitespace-nowrap"
            :class="linkClass"
            >{{ numbers[part] }}</a
        ><template v-else>{{ part }}</template></template
    >
</template>
