<script setup lang="ts">
import { UserCog } from '@lucide/vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import type { ButtonVariants } from '@/components/ui/button';

defineProps<{
    id: number;
    name: string;
    variant?: ButtonVariants['variant'];
    size?: ButtonVariants['size'];
}>();
</script>

<template>
    <ConfirmButton
        :title="`Sign in as ${name}?`"
        description="You work in their practice area for up to an hour. Client messages and private notes stay hidden, and what you do is recorded with your name and the reason."
        reason="Reason"
        reason-required
        confirm="Sign in"
        :destructive="false"
        :variant="variant"
        :size="size"
        :url="`/admin/therapists/${id}/impersonate`"
        :aria-label="`Sign in as ${name}`"
        ><UserCog aria-hidden="true" />Sign in as</ConfirmButton
    >
</template>
