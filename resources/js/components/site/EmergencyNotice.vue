<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { LifeBuoy } from '@lucide/vue';

const site = usePage().props.site;
const dial = (number: string) => `tel:${number.replace(/\s/g, '')}`;
</script>

<template>
    <aside
        class="flex gap-3 rounded-xl bg-clay-soft p-4 text-sm leading-relaxed"
        aria-label="Emergency information"
    >
        <LifeBuoy class="mt-0.5 size-5 shrink-0 text-clay" aria-hidden="true" />
        <p>
            <strong>Therapista is not an emergency service.</strong> If someone
            is in danger, call <a href="tel:112" class="link">112</a> or go to
            the nearest emergency department. The Suicide Crisis Helpline is
            <a :href="dial(site.suicide_line)" class="link whitespace-nowrap">{{
                site.suicide_line
            }}</a
            >. <Link href="/emergency-help" class="link">More numbers</Link>
        </p>
    </aside>
</template>
