<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import TherapistCard from '@/components/marketplace/TherapistCard.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import type { Seo, TherapistCard as Card } from '@/types';

defineProps<{ therapists: Card[]; seo: Seo }>();
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="shell pt-10">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="display text-4xl">Recently viewed</h1>
            <Button v-if="therapists.length" variant="outline" as-child
                ><Link href="/recently-viewed" method="delete" as="button"
                    >Clear this list</Link
                ></Button
            >
        </div>
        <div v-if="therapists.length" class="mt-8 grid gap-5 lg:grid-cols-2">
            <h2 class="sr-only">Practitioners</h2>
            <TherapistCard
                v-for="item in therapists"
                :key="item.id"
                :therapist="item"
            />
        </div>
        <EmptyState
            v-else
            class="mt-8"
            title="No profiles viewed yet"
            text="Profiles you open appear here, on this device only."
        >
            <Button as-child
                ><Link href="/therapists">Find a therapist</Link></Button
            >
        </EmptyState>
    </div>
</template>
