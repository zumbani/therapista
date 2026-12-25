<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

defineProps<{ title: string; text: string }>();
</script>

<template>
    <div class="rounded-2xl bg-mist p-8 sm:p-10">
        <h2 class="display text-2xl">{{ title }}</h2>
        <p class="mt-2 max-w-xl leading-relaxed text-muted-foreground">
            {{ text }} This is part of the Premium package.
        </p>
        <Button class="mt-6" as-child
            ><Link href="/practice/subscription">See packages</Link></Button
        >
    </div>
</template>
