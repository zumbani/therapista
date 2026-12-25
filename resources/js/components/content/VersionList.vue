<script setup lang="ts">
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import type { Version } from '@/types';

defineProps<{ versions: Version[]; note: string; confirm: string }>();
</script>

<template>
    <section>
        <h2 class="display text-2xl">Earlier versions</h2>
        <ul class="mt-4 max-h-80 divide-y overflow-y-auto border-y">
            <li
                v-for="version in versions"
                :key="version.id"
                class="flex flex-wrap items-center justify-between gap-3 py-2.5 text-sm"
            >
                <span
                    >{{ version.when }}, {{ version.who
                    }}<template v-if="version.current"> (now)</template></span
                >
                <ConfirmButton
                    v-if="!version.current"
                    size="sm"
                    :title="`Go back to ${version.when}?`"
                    :description="note"
                    :confirm="confirm"
                    :destructive="false"
                    :url="`/admin/website/versions/${version.id}/restore`"
                    >Restore</ConfirmButton
                >
            </li>
        </ul>
    </section>
</template>
