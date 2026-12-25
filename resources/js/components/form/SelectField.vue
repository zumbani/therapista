<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import Field from '@/components/form/Field.vue';
import type { Option } from '@/types';

defineOptions({ inheritAttrs: false });
const props = defineProps<{
    label: string;
    options: Option[];
    placeholder?: string;
    error?: string;
    hint?: string;
    required?: boolean;
    optional?: boolean;
    hideLabel?: boolean;
}>();

const model = defineModel<string | number | null>();

const groups = computed(() => {
    const result = new Map<string, Option[]>();

    for (const option of props.options) {
        const key = option.group ?? '';
        result.set(key, [...(result.get(key) ?? []), option]);
    }

    return [...result];
});

// An empty choice means "nothing chosen", and the server expects null for that.
const value = computed({
    get: () => model.value ?? '',
    set: (chosen) => {
        model.value = chosen === '' ? null : chosen;
    },
});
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
            <select
                v-model="value"
                v-bind="{ ...field, ...$attrs, class: undefined }"
                class="control h-10 appearance-none pr-9"
            >
                <option v-if="placeholder !== undefined" value="">
                    {{ placeholder }}
                </option>
                <template v-for="[name, items] in groups" :key="name">
                    <optgroup v-if="name" :label="name">
                        <option
                            v-for="option in items"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </optgroup>
                    <template v-else>
                        <option
                            v-for="option in items"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </template>
                </template>
            </select>
            <ChevronDown
                class="pointer-events-none absolute top-3 right-3 size-4 text-muted-foreground"
                aria-hidden="true"
            />
        </span>
    </Field>
</template>
