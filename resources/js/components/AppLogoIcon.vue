<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps<{ className?: HTMLAttributes['class'] }>();
</script>

<!-- Two chairs' worth of space between two people, drawn as one path. -->
<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        fill="none"
        aria-hidden="true"
        :class="className"
        v-bind="$attrs"
    >
        <path
            d="M6 14c0-5 4-8 8.5-8S23 9.5 23 14s-3 6.5-3 11 3.500 9 8 9 6-3.500 6-7.5"
            stroke="currentColor"
            stroke-width="4.5"
            stroke-linecap="round"
        />
        <circle cx="31" cy="12" r="4" fill="currentColor" opacity=".75" />
        <circle cx="10" cy="29" r="4" fill="currentColor" opacity=".45" />
    </svg>
</template>
