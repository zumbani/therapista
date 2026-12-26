<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { LifeBuoy } from '@lucide/vue';
import RichText from '@/components/site/RichText.vue';
import { useContent } from '@/composables/useContent';

const page = usePage();
const { text } = useContent(() => page.props.layout.notices);
</script>

<template>
    <aside
        class="flex gap-3 rounded-xl bg-clay-soft p-4 text-sm leading-relaxed"
        aria-label="Emergency information"
    >
        <LifeBuoy class="mt-0.5 size-5 shrink-0 text-clay" aria-hidden="true" />
        <RichText
            :lead="text('emergency.title')"
            :text="text('emergency.text')"
            numbers
            link-class="link"
            ><Link href="/emergency-help" class="link"
                >More numbers</Link
            ></RichText
        >
    </aside>
</template>
