<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Component } from 'vue';
import ImageField from '@/components/content/ImageField.vue';
import VersionList from '@/components/content/VersionList.vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import Combobox from '@/components/form/Combobox.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type { Option, Version } from '@/types';

type Value = string | number | boolean | number[] | null;
type FieldType =
    | 'text'
    | 'textarea'
    | 'plain'
    | 'markdown'
    | 'image'
    | 'number'
    | 'money'
    | 'toggle'
    | 'date'
    | 'datetime'
    | 'select'
    | 'relation';
type FormField = {
    name: string;
    label: string;
    type: FieldType;
    help: string | null;
    required: boolean;
    options: Option[] | null;
};

const props = defineProps<{
    resource: {
        key: string;
        label: string;
        singular: string;
        can_merge: boolean;
    };
    id: number | null;
    title: string | null;
    fields: FormField[];
    values: Record<string, Value>;
    mergeOptions: Option[];
    address: string | null;
    versions: Version[];
}>();
const page = usePage();
const base = `/admin/data/${props.resource.key}`;
const form = useForm<Record<string, Value>>({ ...props.values });
const merge = useForm({ into: null as string | number | null });
const mergeName = computed(
    () =>
        props.mergeOptions.find((option) => option.value === merge.into)?.label,
);

// Long option lists get the searchable control; short ones the native one.
function control(field: FormField): Component {
    if (field.type === 'relation') {
        return Combobox;
    }

    if (field.type === 'select') {
        return (field.options?.length ?? 0) > 20 ? Combobox : SelectField;
    }

    if (field.type === 'image') {
        return ImageField;
    }

    return field.type === 'toggle'
        ? CheckField
        : ['textarea', 'plain', 'markdown'].includes(field.type)
          ? AreaField
          : TextField;
}

function extras(field: FormField): Record<string, unknown> {
    switch (field.type) {
        case 'relation':
            return { options: field.options ?? [], multiple: true };
        case 'select':
            return { options: field.options ?? [], placeholder: 'Choose one' };
        case 'textarea':
            return { rows: 4 };
        case 'plain':
            return { rows: 3, plain: true };
        case 'markdown':
            return { rows: 18, tools: 'page' };
        case 'number':
            return { type: 'number', step: 'any' };
        case 'money':
            return { type: 'number', step: '0.01', prefix: 'R' };
        case 'date':
            return { type: 'date' };
        case 'datetime':
            return { type: 'datetime-local' };
        default:
            return {};
    }
}

// Start again from what was stored, which may include an address made from the title.
const options = { preserveState: 'errors' } as const;
const error = (name: string) =>
    Object.entries(page.props.errors ?? {}).find(
        ([key]) => key === name || key.startsWith(`${name}.`),
    )?.[1];
const save = () =>
    props.id
        ? form.put(`${base}/${props.id}`, options)
        : form.post(base, options);
</script>

<template>
    <PageShell :title="title ?? `Add ${resource.singular}`" narrow>
        <template #above>
            <Link :href="base" class="link text-sm">{{ resource.label }}</Link>
        </template>
        <template v-if="address" #actions>
            <Button variant="outline" as-child
                ><a :href="address" target="_blank" rel="noopener"
                    >View on the site</a
                ></Button
            >
        </template>
        <FormErrors :keys="['delete']" class="mb-6" />
        <form class="panel grid gap-5" @submit.prevent="save">
            <component
                :is="control(field)"
                v-for="field in fields"
                :key="field.name"
                v-model="form[field.name]"
                :label="field.label"
                :hint="field.help ?? undefined"
                :error="error(field.name)"
                v-bind="{
                    ...extras(field),
                    ...(field.type === 'toggle' || field.type === 'relation'
                        ? {}
                        : { optional: !field.required }),
                }"
            />
            <Button
                type="submit"
                class="justify-self-start"
                :disabled="form.processing"
                >Save</Button
            >
        </form>
        <VersionList
            v-if="versions.length > 1"
            :versions="versions"
            class="mt-12 border-t pt-8"
            confirm="Restore"
            note="The text goes back to what it was at that time, and visitors see it at once if the page is published."
        />
        <section v-if="id && resource.can_merge" class="mt-12 border-t pt-8">
            <h2 class="display text-2xl">Merge a duplicate</h2>
            <p class="mt-1 mb-4 text-sm text-muted-foreground">
                Everyone using “{{ title }}” moves to the other one, and its
                address redirects.
            </p>
            <div class="flex flex-wrap items-end gap-3">
                <Combobox
                    v-model="merge.into"
                    class="w-80"
                    label="Merge into"
                    :options="mergeOptions"
                />
                <ConfirmButton
                    v-if="merge.into"
                    :title="`Merge into ${mergeName}?`"
                    description="This cannot be undone."
                    confirm="Merge"
                    :url="`${base}/${id}/merge`"
                    :data="{ into: merge.into }"
                    >Merge</ConfirmButton
                >
            </div>
        </section>
        <section v-if="id" class="mt-12 border-t pt-8">
            <ConfirmButton
                :title="`Delete ${title}?`"
                description="If it is in use you will be asked to switch it off instead."
                confirm="Delete"
                method="delete"
                :url="`${base}/${id}`"
                :error-keys="['delete']"
                >Delete {{ resource.singular }}</ConfirmButton
            >
        </section>
    </PageShell>
</template>
