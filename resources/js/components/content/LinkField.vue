<script setup lang="ts">
import { ref, useId } from 'vue';
import MediaPicker from '@/components/content/MediaPicker.vue';
import TextField from '@/components/form/TextField.vue';
import { Button } from '@/components/ui/button';
import type { Option } from '@/types';

defineProps<{
    label: string;
    links: Option[];
    hint?: string;
    error?: string;
    optional?: boolean;
}>();
const model = defineModel<string | null>();
const isOpen = ref(false);
const id = useId();
</script>

<template>
    <div class="flex items-start gap-2">
        <TextField
            v-model="model"
            class="flex-1"
            :label="label"
            :hint="hint"
            :error="error"
            :optional="optional"
            :list="id"
            placeholder="/about or https://…"
            autocomplete="off"
        />
        <datalist :id="id">
            <option
                v-for="link in links"
                :key="link.value"
                :value="link.value"
                :label="link.label"
            />
        </datalist>
        <Button
            type="button"
            variant="outline"
            class="mt-[1.625rem] h-10"
            @click="isOpen = true"
            >Document</Button
        >
        <MediaPicker
            v-model:open="isOpen"
            kind="document"
            @pick="model = $event.url"
        />
    </div>
</template>
