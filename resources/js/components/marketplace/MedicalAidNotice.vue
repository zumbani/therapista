<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { usePage } from '@inertiajs/vue3';
import { useContent } from '@/composables/useContent';

const page = usePage();
const { text } = useContent(() => page.props.layout.notices);
</script>

<template>
    <RichText
        class="rounded-xl bg-clay-soft/60 p-4 text-sm leading-relaxed"
        :text="text('medical_aid.text')"
    />
</template>
