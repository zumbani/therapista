<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { Toaster } from '@/components/ui/sonner';

defineProps<{ title?: string; description?: string }>();
</script>

<template>
    <div class="flex min-h-svh flex-col items-center bg-mist px-4 py-10">
        <header>
            <Link href="/" aria-label="Therapista home"
                ><AppLogo variant="full" class="h-20"
            /></Link>
        </header>
        <main class="panel mt-8 w-full max-w-md sm:p-8">
            <h1 class="display text-2xl">{{ title }}</h1>
            <p v-if="description" class="mt-1 text-sm text-muted-foreground">
                {{ description }}
            </p>
            <div class="mt-6"><slot /></div>
        </main>
        <Toaster position="top-center" />
    </div>
</template>
