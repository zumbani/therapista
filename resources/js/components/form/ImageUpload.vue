<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, useTemplateRef } from 'vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    kind: 'photo' | 'cover';
    current: string | null;
    label: string;
    hint: string;
}>();
const input = useTemplateRef<HTMLInputElement>('input');
const isSending = ref(false);
const error = ref('');

function send(event: Event) {
    const image = (event.target as HTMLInputElement).files?.[0];

    if (!image) {
        return;
    }

    error.value = '';
    router.post(
        '/practice/setup/photo',
        { kind: props.kind, image },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onStart: () => (isSending.value = true),
            onFinish: () => {
                isSending.value = false;

                if (input.value) {
                    input.value.value = '';
                }
            },
            onError: (errors) => (error.value = errors.image ?? errors.form),
        },
    );
}

const remove = () =>
    router.delete(`/practice/setup/photo/${props.kind}`, {
        preserveScroll: true,
        preserveState: true,
    });
</script>

<template>
    <div class="flex flex-wrap items-center gap-5">
        <slot />
        <div>
            <p class="text-sm font-medium">{{ label }}</p>
            <p class="mt-0.5 text-xs text-muted-foreground">{{ hint }}</p>
            <div class="mt-2 flex gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="isSending"
                    @click="input?.click()"
                    >{{
                        isSending
                            ? 'Uploading…'
                            : current
                              ? 'Replace'
                              : 'Choose a file'
                    }}</Button
                >
                <Button
                    v-if="current"
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="remove"
                    >Remove</Button
                >
            </div>
            <p v-if="error" class="mt-1 text-sm text-destructive" role="alert">
                {{ error }}
            </p>
        </div>
        <input
            ref="input"
            type="file"
            class="hidden"
            accept="image/jpeg,image/png,image/webp"
            :aria-label="label"
            @change="send"
        />
    </div>
</template>
