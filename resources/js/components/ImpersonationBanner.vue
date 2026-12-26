<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { UserCog } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';

/** Shown on every page while an administrator is signed in as a therapist. */
const therapist = computed(() => usePage().props.auth.impersonating);
const isLeaving = ref(false);

function leave() {
    // Pages fetched ahead belong to the therapist's side.
    router.flushAll();
    router.post(
        '/impersonation/stop',
        {},
        {
            onStart: () => (isLeaving.value = true),
            onFinish: () => (isLeaving.value = false),
        },
    );
}
</script>

<template>
    <div
        v-if="therapist"
        class="sticky top-0 z-50 flex flex-wrap items-center justify-center gap-x-4 gap-y-2 border-b bg-deep px-4 py-2 text-sm text-deep-foreground"
        role="status"
    >
        <span class="flex items-center gap-2"
            ><UserCog class="size-4 shrink-0" aria-hidden="true" /><span
                >You are signed in as
                <strong>{{ therapist.display_name }}</strong>. What you do is
                recorded.</span
            ></span
        >
        <Button
            size="sm"
            variant="secondary"
            :disabled="isLeaving"
            @click="leave"
            >Return to admin</Button
        >
    </div>
</template>
