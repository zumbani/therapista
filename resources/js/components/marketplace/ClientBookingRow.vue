<script setup lang="ts">
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import type { ClientBooking } from '@/types';

defineProps<{ booking: ClientBooking }>();
</script>

<template>
    <li class="flex flex-wrap items-center gap-4 py-4">
        <PersonAvatar
            :name="booking.therapist.name"
            :photo="booking.therapist.photo"
            class="w-14"
        />
        <div class="min-w-48 flex-1">
            <p class="flex flex-wrap items-center gap-2 font-medium">
                {{ booking.date_label }}, {{ booking.time }}
                <StatusBadge
                    :status="booking.status"
                    :label="booking.status_label"
                />
            </p>
            <p class="text-sm text-muted-foreground">
                {{ booking.service }} with {{ booking.therapist.name }},
                {{ booking.mode_label.toLowerCase()
                }}<template v-if="booking.location_name">
                    at {{ booking.location_name }}</template
                >
            </p>
        </div>
        <Button variant="outline" size="sm" as-child
            ><a :href="booking.manage_url">{{
                booking.is_upcoming ? 'View or change' : 'View'
            }}</a></Button
        >
    </li>
</template>
