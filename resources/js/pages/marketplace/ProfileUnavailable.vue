<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import TherapistCard from '@/components/marketplace/TherapistCard.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import type { Seo, TherapistCard as Card } from '@/types';

defineProps<{ related: Card[]; seo: Seo }>();
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-16">
        <h1 class="display text-4xl">This profile is not available</h1>
        <p class="mt-3 max-w-xl leading-relaxed text-muted-foreground">
            The practitioner is not listed on Therapista at the moment.<template
                v-if="related.length"
            >
                These practitioners work with similar concerns.</template
            >
        </p>
        <Button class="mt-6" as-child
            ><Link href="/therapists">Find a therapist</Link></Button
        >
        <div v-if="related.length" class="mt-10 grid gap-5 md:grid-cols-3">
            <h2 class="sr-only">Others who may suit you</h2>
            <TherapistCard
                v-for="item in related"
                :key="item.id"
                :therapist="item"
                compact
            />
        </div>
    </div>
</template>
