<script setup lang="ts">
import { computed } from 'vue';
import Field from '@/components/form/Field.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps<{
    label: string;
    error?: string;
    hint?: string;
    required?: boolean;
    optional?: boolean;
    rows?: number;
    maxlength?: number;
}>();

const model = defineModel<string | null>();
const left = computed(() =>
    props.maxlength ? props.maxlength - (model.value?.length ?? 0) : null,
);
</script>

<template>
    <Field
        v-slot="field"
        :label="label"
        :error="error"
        :hint="hint"
        :required="required"
        :optional="optional"
        :class="$attrs.class"
    >
        <textarea
            v-model="model"
            v-bind="{ ...field, ...$attrs, class: undefined }"
            :rows="rows ?? 4"
            :maxlength="maxlength"
            class="control leading-relaxed"
        />
        <span
            v-if="left !== null && maxlength && left < maxlength / 4"
            class="text-right text-xs text-muted-foreground"
            >{{ left }} characters left</span
        >
    </Field>
</template>
