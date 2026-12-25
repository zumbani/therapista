<script setup lang="ts" generic="T extends string | number">
import { useId } from 'vue';

defineProps<{
    legend: string;
    options: {
        value: T;
        label: string;
        description?: string | null;
        disabled?: boolean;
    }[];
    error?: string;
    columns?: string;
    hideLegend?: boolean;
}>();

const model = defineModel<T | null>();
const name = useId();
</script>

<template>
    <fieldset>
        <legend :class="hideLegend ? 'sr-only' : 'mb-2 text-sm font-medium'">
            {{ legend }}
        </legend>
        <div class="grid gap-3" :class="columns ?? 'sm:grid-cols-2'">
            <label
                v-for="option in options"
                :key="option.value"
                class="flex cursor-pointer gap-3 rounded-lg border border-input/60 bg-card p-4 text-sm transition-colors hover:border-primary has-checked:border-primary has-checked:bg-mist has-focus-visible:ring-[3px] has-focus-visible:ring-ring/40 has-disabled:cursor-not-allowed has-disabled:opacity-55"
            >
                <input
                    v-model="model"
                    type="radio"
                    :name="name"
                    :value="option.value"
                    :disabled="option.disabled"
                    class="mt-0.5 size-4 shrink-0 accent-primary"
                />
                <span>
                    <slot :option="option">
                        <span class="block font-medium">{{
                            option.label
                        }}</span>
                        <span
                            v-if="option.description"
                            class="mt-0.5 block text-muted-foreground"
                            >{{ option.description }}</span
                        >
                    </slot>
                </span>
            </label>
        </div>
        <p v-if="error" class="mt-2 text-sm text-destructive" role="alert">
            {{ error }}
        </p>
    </fieldset>
</template>
