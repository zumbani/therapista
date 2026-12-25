<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { useContent } from '@/composables/useContent';

const page = usePage();
const { text } = useContent(() => page.props.layout.notices);
</script>

<template>
    <p class="rounded-xl bg-clay-soft/60 p-4 text-sm leading-relaxed">
        {{ text('medical_aid.text') }}
    </p>
</template>
