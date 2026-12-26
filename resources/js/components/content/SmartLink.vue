<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

/** For addresses typed by an administrator: a page here, another site or a file. */
const props = defineProps<{ href: string }>();
const isPage = computed(
    () => props.href.startsWith('/') && !props.href.startsWith('/storage/'),
);
</script>

<template>
    <Link v-if="isPage" :href="href"><slot /></Link>
    <a v-else :href="href" rel="noopener"><slot /></a>
</template>
