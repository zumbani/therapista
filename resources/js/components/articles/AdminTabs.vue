<script setup lang="ts">
import TabLinks from '@/components/site/TabLinks.vue';

/** Moves between the parts of the editors' desk. */
const props = defineProps<{
    current: 'queue' | 'all' | 'deleted';
    waiting?: number;
}>();
</script>

<template>
    <TabLinks
        label="Articles"
        :items="[
            {
                label: 'Review queue',
                href: '/admin/articles',
                active: props.current === 'queue',
                count: waiting,
            },
            {
                label: 'All articles',
                href: '/admin/articles?view=all',
                active: props.current === 'all',
            },
            {
                label: 'Deleted',
                href: '/admin/articles?view=deleted',
                active: props.current === 'deleted',
            },
        ]"
    />
</template>
