<script setup lang="ts">
import { computed, useId } from 'vue';

const props = defineProps<{
    label: string;
    error?: string;
    hint?: string;
    required?: boolean;
    optional?: boolean;
    /** Keep the label for screen readers only. */
    hideLabel?: boolean;
}>();

const id = useId();
const describedBy = computed(
    () =>
        [props.hint && `${id}-hint`, props.error && `${id}-error`]
            .filter(Boolean)
            .join(' ') || undefined,
);

// A label moves the focus to an input by itself, but not to the formatting editor.
const focus = () => {
    const element = document.getElementById(id);

    if (element?.isContentEditable) {
        element.focus();
    }
};
</script>

<template>
    <div class="grid content-start gap-1.5">
        <label
            @click="focus"
            :for="id"
            :class="hideLabel ? 'sr-only' : 'text-sm font-medium'"
        >
            {{ label }}
            <span v-if="optional" class="font-normal text-muted-foreground">
                (optional)</span
            >
        </label>
        <slot
            :id="id"
            :aria-describedby="describedBy"
            :aria-invalid="error ? true : undefined"
            :aria-required="required || undefined"
        />
        <p
            v-if="hint"
            :id="`${id}-hint`"
            class="text-xs leading-relaxed text-muted-foreground"
        >
            {{ hint }}
        </p>
        <p
            v-if="error"
            :id="`${id}-error`"
            class="text-sm text-destructive"
            role="alert"
        >
            {{ error }}
        </p>
    </div>
</template>
