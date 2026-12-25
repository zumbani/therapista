<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        /** "short" leaves out the tagline, which cannot be read at header size. */
        variant?: 'short' | 'full' | 'mark';
        /** For places that are dark in both themes, such as the footer. */
        onDark?: boolean;
    }>(),
    { variant: 'short', onDark: false },
);

const files = {
    short: { name: 'therapista-short', width: 659, height: 180 },
    full: { name: 'therapista', width: 1171, height: 320 },
    mark: { name: 'mark', width: 148, height: 160 },
};
const file = computed(() => files[props.variant]);
</script>

<!-- Decorative: every place that shows the logo already names the site. -->
<template>
    <span class="block shrink-0">
        <img
            v-if="!onDark"
            :src="`/images/logo/${file.name}.webp`"
            :width="file.width"
            :height="file.height"
            alt=""
            class="h-full w-auto dark:hidden"
        />
        <img
            :src="`/images/logo/${file.name}-on-dark.webp`"
            :width="file.width"
            :height="file.height"
            alt=""
            loading="lazy"
            class="h-full w-auto"
            :class="{ 'hidden dark:block': !onDark }"
        />
    </span>
</template>
