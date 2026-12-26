<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import type { Component } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';

type Value = string | number | boolean | null;
const props = defineProps<{
    groups: Record<
        string,
        {
            key: string;
            label: string;
            type: 'string' | 'text' | 'integer' | 'boolean' | 'select';
            options?: Record<string, string>;
            value: Value;
            help?: string;
        }[]
    >;
}>();
const page = usePage();
const isSaving = ref(false);
const values = reactive<Record<string, Value>>(
    Object.fromEntries(
        Object.values(props.groups)
            .flat()
            .map((item) => [item.key, item.value]),
    ),
);
const save = () =>
    router.put(
        '/admin/settings',
        { values: { ...values } },
        {
            preserveScroll: true,
            onStart: () => (isSaving.value = true),
            onFinish: () => (isSaving.value = false),
        },
    );
const components: Record<string, Component> = {
    string: TextField,
    integer: TextField,
    text: AreaField,
    select: SelectField,
    boolean: CheckField,
};
</script>

<template>
    <PageShell title="Settings" narrow>
        <form class="grid gap-6" @submit.prevent="save">
            <fieldset
                v-for="(items, group) in groups"
                :key="group"
                class="panel grid gap-5"
                :aria-labelledby="`group-${group}`"
            >
                <h2 :id="`group-${group}`" class="display text-2xl">
                    {{ group }}
                </h2>
                <component
                    :is="components[item.type]"
                    v-for="item in items"
                    :key="item.key"
                    v-model="values[item.key]"
                    :label="item.label"
                    :hint="item.help"
                    :error="page.props.errors?.[item.key]"
                    v-bind="
                        item.type === 'integer'
                            ? { type: 'number' }
                            : item.type === 'select'
                              ? {
                                    options: Object.entries(
                                        item.options ?? {},
                                    ).map(([value, label]) => ({
                                        value,
                                        label,
                                    })),
                                }
                              : {}
                    "
                />
            </fieldset>
            <Button
                type="submit"
                class="justify-self-start"
                :disabled="isSaving"
                >Save settings</Button
            >
        </form>
    </PageShell>
</template>
