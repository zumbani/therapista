<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import Modal from '@/components/site/Modal.vue';
import { Button } from '@/components/ui/button';
import type { ButtonVariants } from '@/components/ui/button';

/** A button that asks first, optionally for a reason, then sends the request. */
const props = withDefaults(
    defineProps<{
        title: string;
        description: string;
        confirm: string;
        url: string;
        method?: 'post' | 'put' | 'patch' | 'delete';
        data?: Record<string, string | number | boolean>;
        reason?: string;
        reasonRequired?: boolean;
        /** For visitors, whose links are not shown as links. */
        noLinks?: boolean;
        variant?: ButtonVariants['variant'];
        size?: ButtonVariants['size'];
        destructive?: boolean;
        errorKeys?: string[];
    }>(),
    { method: 'post', variant: 'outline', size: 'default', destructive: true },
);

const isOpen = ref(false);
const isSending = ref(false);
const reason = ref('');

function send() {
    router.visit(props.url, {
        method: props.method,
        data: {
            ...props.data,
            ...(props.reason ? { reason: reason.value } : {}),
        },
        preserveScroll: true,
        onStart: () => (isSending.value = true),
        onFinish: () => (isSending.value = false),
        onSuccess: () => {
            isOpen.value = false;
            reason.value = '';
        },
    });
}
</script>

<template>
    <Button
        type="button"
        :variant="variant"
        :size="size"
        v-bind="$attrs"
        @click="isOpen = true"
    >
        <slot />
    </Button>
    <Modal v-model:open="isOpen" :title="title" :description="description">
        <form class="grid gap-4" @submit.prevent="send">
            <AreaField
                v-if="reason !== undefined && props.reason"
                v-model="reason"
                :label="props.reason"
                :no-links="noLinks"
                :required="reasonRequired"
                :optional="!reasonRequired"
                :maxlength="400"
                :rows="3"
            />
            <FormErrors
                :keys="['reason', 'delete', 'location', ...(errorKeys ?? [])]"
            />
            <div class="flex flex-wrap justify-end gap-3">
                <Button type="button" variant="ghost" @click="isOpen = false"
                    >Go back</Button
                >
                <Button
                    type="submit"
                    :variant="destructive ? 'destructive' : 'default'"
                    :disabled="isSending || (reasonRequired && !reason.trim())"
                    >{{ confirm }}</Button
                >
            </div>
        </form>
    </Modal>
</template>
