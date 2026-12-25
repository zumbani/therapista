<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import TherapistCard from '@/components/marketplace/TherapistCard.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type { TherapistCard as Card } from '@/types';

defineProps<{ therapists: Card[] }>();
</script>

<template>
    <PageShell
        title="Saved therapists"
        description="Only you can see this list. The practitioners are not told."
    >
        <div v-if="therapists.length" class="grid gap-5 xl:grid-cols-2">
            <h2 class="sr-only">Practitioners</h2>
            <TherapistCard
                v-for="item in therapists"
                :key="item.id"
                :therapist="item"
                favourite
            />
        </div>
        <EmptyState
            v-else
            title="Nobody saved yet"
            text="Choose the heart on a profile to keep it here."
        >
            <Button as-child
                ><Link href="/therapists">Find a therapist</Link></Button
            >
        </EmptyState>
    </PageShell>
</template>
