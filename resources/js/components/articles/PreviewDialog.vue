<script setup lang="ts">
import { Monitor, Smartphone, Tablet } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

/** The article exactly as readers will see it, on three kinds of screen. */
defineProps<{ url: string }>();
const open = defineModel<boolean>('open', { required: true });
const devices = [
    { name: 'Computer', icon: Monitor, width: 1280 },
    { name: 'Tablet', icon: Tablet, width: 820 },
    { name: 'Phone', icon: Smartphone, width: 390 },
];
const device = ref(devices[0]);
const room = ref(0);
// A computer page is made smaller to fit, so that it keeps its real layout.
const scale = computed(() =>
    room.value ? Math.min(1, room.value / device.value.width) : 1,
);
const measure = (element: unknown) => {
    if (element instanceof HTMLElement) {
        room.value = element.clientWidth;
    }
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="flex h-[calc(100dvh-2rem)] max-w-[calc(100vw-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[84rem]"
        >
            <div
                class="flex flex-wrap items-center gap-x-6 gap-y-2 border-b px-5 py-3 pr-14"
            >
                <DialogTitle class="text-base">Preview</DialogTitle>
                <DialogDescription class="sr-only"
                    >How the article looks to readers</DialogDescription
                >
                <div
                    class="flex gap-1"
                    role="group"
                    aria-label="Kind of screen"
                >
                    <button
                        v-for="item in devices"
                        :key="item.name"
                        type="button"
                        class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm"
                        :class="
                            device === item
                                ? 'bg-accent text-primary'
                                : 'text-muted-foreground hover:bg-accent'
                        "
                        :aria-pressed="device === item"
                        @click="device = item"
                    >
                        <component :is="item.icon" class="size-4" />
                        {{ item.name }}
                    </button>
                </div>
            </div>
            <div :ref="measure" class="min-h-0 flex-1 overflow-hidden bg-muted">
                <iframe
                    :src="url"
                    title="Preview of the article"
                    class="block origin-top-left border-x bg-background"
                    :style="{
                        width: `${device.width}px`,
                        height: `${100 / scale}%`,
                        transform: `scale(${scale})`,
                        marginLeft: `${Math.max(0, (room - device.width * scale) / 2)}px`,
                    }"
                />
            </div>
        </DialogContent>
    </Dialog>
</template>
