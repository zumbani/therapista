<script setup lang="ts">
defineProps<{ title: string; text?: string }>();
</script>

<template>
    <div class="rounded-xl border border-dashed px-6 py-12 text-center">
        <p class="font-display text-xl">{{ title }}</p>
        <p
            v-if="text"
            class="mx-auto mt-2 max-w-md text-sm text-muted-foreground"
        >
            {{ text }}
        </p>
        <div class="mt-5 flex flex-wrap justify-center gap-3"><slot /></div>
    </div>
</template>
