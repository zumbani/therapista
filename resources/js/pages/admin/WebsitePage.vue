<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted } from 'vue';
import ContentField from '@/components/content/ContentField.vue';
import ContentList from '@/components/content/ContentList.vue';
import VersionList from '@/components/content/VersionList.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import type {
    ContentListDefinition,
    ContentRow,
    ContentSection,
    Option,
    Version,
} from '@/types';

const props = defineProps<{
    page: { key: string; label: string; url: string; has_draft: boolean };
    sections: Record<string, ContentSection>;
    values: {
        order: string[];
        hidden: string[];
        text: Record<string, Record<string, string | ContentRow[]>>;
    };
    links: Option[];
    versions: Version[];
}>();
const base = `/admin/website/${props.page.key}`;
const form = useForm({
    publish: false,
    ...(JSON.parse(JSON.stringify(props.values)) as typeof props.values),
});
const errors = computed(() => form.errors as Record<string, string>);
const movable = computed(() =>
    form.order.filter((key) => !props.sections[key].fixed),
);
const canMove = computed(() => movable.value.length > 1);

/** Trades places with the next section that can move, so fixed ones stay put. */
function move(key: string, by: number) {
    const other = movable.value[movable.value.indexOf(key) + by];
    form.order = form.order.map((item) =>
        item === key ? other : item === other ? key : item,
    );
}

function toggle(key: string) {
    form.hidden = form.hidden.includes(key)
        ? form.hidden.filter((item) => item !== key)
        : [...form.hidden, key];
}

function save(publish: boolean) {
    form.publish = publish;
    form.put(base, { preserveScroll: true, preserveState: 'errors' });
}

// Leaving with unsaved words asks first.
const question = 'You have changes that are not saved. Leave without them?';
const warn = (event: BeforeUnloadEvent) => {
    if (form.isDirty) {
        event.preventDefault();
    }
};
const stop = router.on('before', (event) => {
    const { method, prefetch } = event.detail.visit;

    if (method === 'get' && !prefetch && form.isDirty) {
        return window.confirm(question);
    }
});
onMounted(() => window.addEventListener('beforeunload', warn));
onBeforeUnmount(() => {
    stop();
    window.removeEventListener('beforeunload', warn);
});
</script>

<template>
    <PageShell :title="page.label" narrow>
        <template #above
            ><Link href="/admin/website" class="link text-sm"
                >Page wording</Link
            ></template
        >
        <template #actions>
            <Button variant="outline" as-child
                ><a
                    :href="page.has_draft ? `${page.url}?preview=1` : page.url"
                    target="_blank"
                    rel="noopener"
                    >{{
                        page.has_draft ? 'Preview draft' : 'View on the site'
                    }}</a
                ></Button
            >
        </template>
        <p
            v-if="page.has_draft"
            class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-warn-soft p-3 text-sm"
        >
            You are editing a draft. Visitors still see the published version.
            <ConfirmButton
                size="sm"
                title="Discard this draft?"
                description="The page keeps its published wording."
                confirm="Discard draft"
                method="delete"
                :url="`${base}/draft`"
                >Discard draft</ConfirmButton
            >
        </p>
        <form class="grid gap-6" @submit.prevent="save(false)">
            <FormErrors />
            <section
                v-for="key in form.order"
                :key="key"
                class="panel"
                :aria-labelledby="`section-${key}`"
            >
                <header class="flex flex-wrap items-center gap-2">
                    <h2
                        :id="`section-${key}`"
                        class="mr-auto text-lg font-semibold"
                    >
                        {{ sections[key].label }}
                        <span
                            v-if="form.hidden.includes(key)"
                            class="ml-1 text-sm font-normal text-muted-foreground"
                            >Hidden</span
                        >
                    </h2>
                    <template v-if="!sections[key].fixed">
                        <template v-if="canMove">
                            <button
                                type="button"
                                class="rounded p-2 hover:bg-accent disabled:opacity-30"
                                :disabled="movable[0] === key"
                                :aria-label="`Move ${sections[key].label} up`"
                                @click="move(key, -1)"
                            >
                                <ArrowUp class="size-4" />
                            </button>
                            <button
                                type="button"
                                class="rounded p-2 hover:bg-accent disabled:opacity-30"
                                :disabled="movable.at(-1) === key"
                                :aria-label="`Move ${sections[key].label} down`"
                                @click="move(key, 1)"
                            >
                                <ArrowDown class="size-4" />
                            </button>
                        </template>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :aria-label="`${form.hidden.includes(key) ? 'Show' : 'Hide'} ${sections[key].label}`"
                            @click="toggle(key)"
                            >{{
                                form.hidden.includes(key) ? 'Show' : 'Hide'
                            }}</Button
                        >
                    </template>
                </header>
                <p
                    v-if="sections[key].help"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    {{ sections[key].help }}
                </p>
                <div class="mt-4 grid gap-5">
                    <template
                        v-for="(field, name) in sections[key].fields"
                        :key="name"
                    >
                        <ContentList
                            v-if="field.type === 'list'"
                            v-model="form.text[key][name] as ContentRow[]"
                            :field="field as ContentListDefinition"
                            :links="links"
                            :name="`text.${key}.${name}`"
                            :errors="errors"
                        />
                        <ContentField
                            v-else
                            v-model="form.text[key][name] as string"
                            :field="field"
                            :links="links"
                            :error="errors[`text.${key}.${name}`]"
                        />
                    </template>
                </div>
            </section>
            <div
                class="sticky bottom-0 z-10 flex flex-wrap items-center gap-3 border-t bg-background py-4"
            >
                <Button
                    type="button"
                    :disabled="form.processing"
                    @click="save(true)"
                    >Publish</Button
                >
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="form.processing"
                    >Save draft</Button
                >
                <span
                    v-if="form.isDirty"
                    class="text-sm text-muted-foreground"
                    role="status"
                    >Not saved yet</span
                >
            </div>
        </form>
        <VersionList
            v-if="versions.length > 1"
            class="mt-10"
            :versions="versions"
            confirm="Open as draft"
            note="It opens as a draft, so you can look at it before you publish it. Any draft you have now is replaced."
        />
    </PageShell>
</template>
