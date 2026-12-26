<script setup lang="ts">
import { computed } from 'vue';
import ImageField from '@/components/content/ImageField.vue';
import LinkField from '@/components/content/LinkField.vue';
import MarkdownField from '@/components/content/MarkdownField.vue';
import AreaField from '@/components/form/AreaField.vue';
import TextField from '@/components/form/TextField.vue';
import type { ContentFieldDefinition, Option } from '@/types';

const props = defineProps<{
    field: ContentFieldDefinition;
    links: Option[];
    error?: string;
}>();
const model = defineModel<string>();
const controls = {
    text: TextField,
    area: AreaField,
    markdown: MarkdownField,
    image: ImageField,
    link: LinkField,
};
const extras = computed(
    () =>
        ({
            text: { maxlength: 200 },
            area: { maxlength: 1500, rows: 3 },
            markdown: { rows: 8 },
            image: {},
            link: { links: props.links },
        })[props.field.type],
);
</script>

<template>
    <component
        :is="controls[field.type]"
        v-model="model"
        :label="field.label"
        :hint="field.help"
        :optional="field.optional"
        :error="error"
        v-bind="extras"
    />
</template>
