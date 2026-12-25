<script setup lang="ts">
import { BadgeCheck } from '@lucide/vue';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';

defineProps<{ short?: boolean }>();
const explanation =
    'Our team checked this practitioner’s registration, qualifications and professional title. It is not a guarantee of treatment quality or outcome.';
</script>

<template>
    <TooltipProvider :delay-duration="150">
        <Tooltip>
            <TooltipTrigger as-child>
                <span
                    tabindex="0"
                    class="relative z-10 inline-flex items-center gap-1 rounded-md bg-good-soft px-2 py-0.5 text-xs font-medium whitespace-nowrap text-good"
                >
                    <BadgeCheck class="size-3.5" aria-hidden="true" />
                    {{ short ? 'Verified' : 'Verified by Therapista' }}
                </span>
            </TooltipTrigger>
            <TooltipContent class="max-w-64 text-sm leading-relaxed">{{
                explanation
            }}</TooltipContent>
        </Tooltip>
    </TooltipProvider>
</template>
