<script setup lang="ts">
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps<{ label?: string; hint?: string; error?: string }>();

const model = defineModel<boolean>();
const id = useId();
</script>

<template>
    <div :class="$attrs.class">
        <label :for="id" class="flex cursor-pointer items-start gap-3 text-sm">
            <input
                :id="id"
                v-model="model"
                type="checkbox"
                class="mt-0.5 size-5 shrink-0 cursor-pointer rounded accent-primary"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="
                    error || hint ? `${id}-description` : undefined
                "
                v-bind="{ ...$attrs, class: undefined }"
            />
            <span class="leading-relaxed">
                <slot>{{ label }}</slot>
            </span>
        </label>
        <p
            v-if="error || hint"
            :id="`${id}-description`"
            class="mt-1 pl-8 text-sm"
            :class="
                error ? 'text-destructive' : 'text-xs text-muted-foreground'
            "
        >
            {{ error ?? hint }}
        </p>
    </div>
</template>
