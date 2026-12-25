<script setup lang="ts">
import Field from '@/components/form/Field.vue';

defineOptions({ inheritAttrs: false });
defineProps<{
    label: string;
    type?: string;
    error?: string;
    hint?: string;
    required?: boolean;
    optional?: boolean;
    hideLabel?: boolean;
    prefix?: string;
}>();

const model = defineModel<string | number | null>();
</script>

<template>
    <Field
        v-slot="field"
        :label="label"
        :error="error"
        :hint="hint"
        :required="required"
        :optional="optional"
        :hide-label="hideLabel"
        :class="$attrs.class"
    >
        <span class="relative block">
            <span
                v-if="prefix"
                class="absolute inset-y-0 left-3 flex items-center text-sm text-muted-foreground"
                aria-hidden="true"
                >{{ prefix }}</span
            >
            <input
                v-model="model"
                v-bind="{ ...field, ...$attrs, class: undefined }"
                :type="type ?? 'text'"
                class="control h-10"
                :class="{ 'pl-8': prefix }"
            />
        </span>
    </Field>
</template>
