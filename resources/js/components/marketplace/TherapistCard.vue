<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { CalendarCheck, Heart, Scale, ShieldPlus, Star } from '@lucide/vue';
import { computed } from 'vue';
import ModeTags from '@/components/site/ModeTags.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import VerifiedBadge from '@/components/site/VerifiedBadge.vue';
import { Button } from '@/components/ui/button';
import { useCompare } from '@/composables/useCompare';
import type { TherapistCard } from '@/types';

const props = defineProps<{
    therapist: TherapistCard;
    favourite?: boolean;
    featured?: boolean;
    /** A shorter card for rows of three or four. */
    compact?: boolean;
}>();

const user = computed(() => usePage().props.auth.user);
const { has, toggle, isFull } = useCompare();
const isCompared = computed(() => has(props.therapist.slug));
const url = computed(() => `/therapists/${props.therapist.slug}`);
const status = computed(
    () =>
        ({
            accepting: ['Accepting new clients', 'bg-good'],
            limited: ['Limited availability', 'bg-warn'],
            not_accepting: ['Not accepting new clients', 'bg-muted-foreground'],
        })[props.therapist.client_status],
);

function save() {
    router.post(
        `${url.value}/favourite`,
        {},
        { preserveScroll: true, preserveState: true },
    );
}
</script>

<template>
    <article
        class="relative flex h-full flex-col rounded-xl border bg-card transition-shadow hover:shadow-md"
        :class="{ 'border-t-4 border-t-primary shadow-sm': featured }"
    >
        <div class="flex flex-1 gap-4 p-5" :class="{ 'flex-col': compact }">
            <PersonAvatar
                :name="therapist.name"
                :photo="therapist.photo"
                class="shrink-0"
                :class="compact ? 'w-20' : 'w-20 self-start sm:w-28'"
            />
            <div class="min-w-0 flex-1">
                <p
                    v-if="featured"
                    class="mb-2 flex w-fit items-center gap-1 rounded-md bg-secondary px-2 py-0.5 text-xs font-semibold text-secondary-foreground"
                >
                    <Star class="size-3 fill-current" aria-hidden="true" />
                    Featured
                </p>
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h3 class="font-display text-xl leading-tight font-medium">
                        <Link
                            :href="url"
                            class="after:absolute after:inset-0 after:rounded-xl hover:text-primary"
                            >{{ therapist.name }}</Link
                        >
                    </h3>
                    <VerifiedBadge v-if="therapist.verified" short />
                </div>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    {{ therapist.title
                    }}<template v-if="therapist.location">
                        in {{ therapist.location
                        }}<template v-if="therapist.other_locations">
                            and {{ therapist.other_locations }} more</template
                        ></template
                    >
                </p>
                <p
                    v-if="!compact && therapist.intro"
                    class="mt-3 line-clamp-2 text-sm leading-relaxed"
                >
                    {{ therapist.intro }}
                </p>
                <p
                    v-if="therapist.specialisations.length"
                    class="mt-3 text-sm leading-relaxed"
                >
                    <span class="sr-only">Works with </span
                    >{{
                        therapist.specialisations
                            .slice(0, compact ? 3 : 4)
                            .join(', ')
                    }}<span
                        v-if="therapist.more_specialisations"
                        class="text-muted-foreground"
                    >
                        and more</span
                    >
                </p>
                <div class="mt-3">
                    <ModeTags
                        :online="therapist.online"
                        :in-person="therapist.in_person"
                    />
                </div>
                <div
                    v-if="therapist.medical_aid.match"
                    class="mt-3 rounded-lg bg-mist p-3 text-sm"
                >
                    <p class="font-medium">
                        Accepts {{ therapist.medical_aid.match.scheme }}:
                        <span class="font-normal">{{
                            therapist.medical_aid.match.plans
                        }}</span>
                    </p>
                    <p
                        v-if="therapist.medical_aid.match.note"
                        class="mt-0.5 text-muted-foreground"
                    >
                        {{ therapist.medical_aid.match.note }}
                    </p>
                </div>
                <p
                    v-else-if="therapist.medical_aid.schemes.length"
                    class="mt-3 flex items-start gap-1.5 text-sm text-muted-foreground"
                >
                    <ShieldPlus
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <span
                        >{{ therapist.medical_aid.schemes.join(', ')
                        }}<template v-if="therapist.medical_aid.more">
                            and {{ therapist.medical_aid.more }} more</template
                        ></span
                    >
                </p>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 border-t px-5 py-3"
        >
            <div class="text-sm">
                <p v-if="therapist.fee_from">
                    <span class="text-muted-foreground">{{
                        therapist.fee_varies ? 'From ' : ''
                    }}</span
                    ><strong class="text-base">{{ therapist.fee_from }}</strong>
                </p>
                <p
                    v-if="therapist.can_book && therapist.next_available"
                    class="flex items-center gap-1.5 text-primary"
                >
                    <CalendarCheck class="size-4" aria-hidden="true" />{{
                        therapist.next_available
                    }}
                </p>
                <p
                    v-else
                    class="flex items-center gap-1.5 text-muted-foreground"
                >
                    <span
                        class="size-2 rounded-full"
                        :class="status[1]"
                        aria-hidden="true"
                    />{{ status[0] }}
                </p>
            </div>
            <div class="relative z-10 flex items-center gap-1">
                <Button
                    v-if="user"
                    variant="ghost"
                    size="icon"
                    :aria-label="`${favourite ? 'Remove' : 'Save'} ${therapist.name}`"
                    :aria-pressed="favourite ?? false"
                    @click="save"
                >
                    <Heart
                        class="size-5"
                        :class="{ 'fill-clay text-clay': favourite }"
                    />
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    :aria-label="`${isCompared ? 'Remove from comparison' : 'Compare'}: ${therapist.name}`"
                    :aria-pressed="isCompared"
                    :disabled="isFull && !isCompared"
                    @click="toggle(therapist)"
                >
                    <Scale
                        class="size-5"
                        :class="{ 'text-primary': isCompared }"
                    />
                </Button>
                <Button variant="outline" size="sm" as-child
                    ><Link :href="url"
                        >View profile<span class="sr-only">
                            of {{ therapist.name }}</span
                        ></Link
                    ></Button
                >
            </div>
        </div>
    </article>
</template>
