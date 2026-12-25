<script setup lang="ts">
import { Check, Minus } from '@lucide/vue';
import type { PlanComparison } from '@/types';

defineProps<{ comparison: PlanComparison }>();
</script>

<template>
    <div class="overflow-x-auto rounded-xl border bg-card" tabindex="0">
        <table class="w-full min-w-lg text-left text-sm">
            <caption class="sr-only">
                What each package includes
            </caption>
            <thead>
                <tr class="border-b">
                    <th scope="col" class="p-4 font-medium">Included</th>
                    <th
                        v-for="plan in comparison.plans"
                        :key="plan.key"
                        scope="col"
                        class="w-32 p-4 text-center font-display text-lg font-medium"
                    >
                        {{ plan.name }}
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <tr v-for="feature in comparison.features" :key="feature.name">
                    <th scope="row" class="p-4 font-normal">
                        {{ feature.name }}
                        <span
                            v-if="feature.description"
                            class="mt-0.5 block text-xs text-muted-foreground"
                            >{{ feature.description }}</span
                        >
                    </th>
                    <td
                        v-for="plan in comparison.plans"
                        :key="plan.key"
                        class="p-4 text-center"
                    >
                        <template
                            v-if="typeof feature.values[plan.key] === 'string'"
                            >{{ feature.values[plan.key] }}</template
                        >
                        <Check
                            v-else-if="feature.values[plan.key]"
                            class="mx-auto size-5 text-good"
                            aria-label="Included"
                            role="img"
                        />
                        <Minus
                            v-else
                            class="mx-auto size-5 text-muted-foreground"
                            aria-label="Not included"
                            role="img"
                        />
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
