<script setup lang="ts">
import { ref } from 'vue';
import MediaPicker from '@/components/content/MediaPicker.vue';
import { Button } from '@/components/ui/button';

defineProps<{
    label: string;
    hint?: string;
    error?: string;
    optional?: boolean;
}>();
/** The picture's path in the media library. */
const model = defineModel<string | null>();
const isOpen = ref(false);
</script>

<template>
    <div role="group" :aria-label="label">
        <p class="text-sm font-medium">
            {{ label }}
            <span v-if="optional" class="font-normal text-muted-foreground"
                >(optional)</span
            >
        </p>
        <img
            v-if="model"
            :src="`/storage/${model}`"
            alt=""
            class="mt-2 max-h-48 rounded-lg"
        />
        <div class="mt-2 flex gap-2">
            <Button
                type="button"
                variant="outline"
                size="sm"
                @click="isOpen = true"
                >{{ model ? 'Change picture' : 'Choose a picture' }}</Button
            >
            <Button
                v-if="model"
                type="button"
                variant="ghost"
                size="sm"
                @click="model = null"
                >Remove</Button
            >
        </div>
        <p v-if="hint" class="mt-1.5 text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <p v-if="error" class="mt-1 text-sm text-destructive" role="alert">
            {{ error }}
        </p>
        <MediaPicker
            v-model:open="isOpen"
            kind="image"
            @pick="model = $event.path"
        />
    </div>
</template>
