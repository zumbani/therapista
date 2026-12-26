<script setup lang="ts">
import KnowledgeGrid from '@/components/articles/KnowledgeGrid.vue';
import type { KnowledgeCard } from '@/types';
import RichText from '@/components/site/RichText.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Accessibility,
    Bus,
    CarFront,
    ExternalLink,
    Heart,
    MapPin,
    MessageCircle,
    Phone,
    Star,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import BookingPicker from '@/components/marketplace/BookingPicker.vue';
import type { BookingChoice } from '@/components/marketplace/BookingPicker.vue';
import EnquiryForm from '@/components/marketplace/EnquiryForm.vue';
import MedicalAidNotice from '@/components/marketplace/MedicalAidNotice.vue';
import TherapistCard from '@/components/marketplace/TherapistCard.vue';
import WaitingListForm from '@/components/marketplace/WaitingListForm.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import Crumbs from '@/components/site/Crumbs.vue';
import EmergencyNotice from '@/components/site/EmergencyNotice.vue';
import Modal from '@/components/site/Modal.vue';
import ModeTags from '@/components/site/ModeTags.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import VerifiedBadge from '@/components/site/VerifiedBadge.vue';
import { Button } from '@/components/ui/button';
import { useContent } from '@/composables/useContent';
import type {
    Challenge,
    Seo,
    TherapistCard as Card,
    TherapistProfile,
} from '@/types';

const props = defineProps<{
    therapist: TherapistProfile;
    isPreview: boolean;
    isFavourite: boolean;
    reviews: {
        average: number | null;
        count: number;
        items: {
            id: number;
            name: string;
            rating: number;
            body: string;
            date: string;
            response: string | null;
        }[];
    };
    related: Card[];
    articles: KnowledgeCard[];
    challenge: Challenge;
    seo: Seo;
}>();

const user = computed(() => usePage().props.auth.user);
const url = computed(() => `/therapists/${props.therapist.slug}`);
const notices = useContent(() => usePage().props.layout.notices);
const isWaiting = ref(false);
const numbers = ref<Record<string, string>>({});
const contactFailed = ref(false);
const choice = ref<BookingChoice>({
    service: null,
    mode: null,
    location: null,
    channel: null,
    starts_at: null,
});

const status = computed(
    () =>
        ({
            accepting: 'Accepting new clients',
            limited: 'Limited availability for new clients',
            not_accepting: 'Not accepting new clients at the moment',
        })[props.therapist.client_status],
);
const canBook = computed(
    () =>
        props.therapist.can_book &&
        props.therapist.client_status !== 'not_accepting',
);
const sections = computed(() =>
    [
        { id: 'about', label: 'About', show: true },
        { id: 'services', label: 'Services and fees', show: true },
        {
            id: 'medical-aid',
            label: 'Medical aid',
            show: true,
        },
        { id: 'credentials', label: 'Credentials', show: true },
        {
            id: 'locations',
            label: 'Locations',
            show: props.therapist.locations.length > 0,
        },
        { id: 'book', label: 'Open times', show: canBook.value },
        { id: 'reviews', label: 'Reviews', show: props.reviews.count > 0 },
    ].filter((section) => section.show),
);

function continueBooking() {
    const { service, mode, location, starts_at } = choice.value;
    router.get(
        `${url.value}/book`,
        Object.fromEntries(
            Object.entries({ service, mode, location, starts_at }).filter(
                ([, value]) => value,
            ),
        ) as Record<string, string | number>,
    );
}

async function reveal(kind: 'telephone' | 'whatsapp') {
    contactFailed.value = false;
    const token = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '';
    const response = await fetch(`${url.value}/contact`, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token),
        },
        body: JSON.stringify({ kind }),
    }).catch(() => null);

    if (response?.ok) {
        numbers.value = {
            ...numbers.value,
            [kind]: (await response.json()).number,
        };
    } else {
        contactFailed.value = true;
    }
}

const whatsappLink = (number: string) =>
    `https://wa.me/${number.replace(/\D/g, '').replace(/^0/, '27')}`;
const qualificationTypes: Record<string, string> = {
    highest: 'Highest qualification',
    qualification: 'Qualification',
    training: 'Training',
    specialist_training: 'Specialist training',
};
const save = () =>
    router.post(`${url.value}/favourite`, {}, { preserveScroll: true });
</script>

<template>
    <SeoHead :seo="seo" />
    <p
        v-if="isPreview"
        class="bg-warn-soft px-4 py-3 text-center text-sm text-warn"
    >
        Only you can see this page. Your profile is not listed yet.
        <Link href="/practice" class="font-medium underline"
            >Back to your dashboard</Link
        >
    </p>

    <div class="shell pt-8">
        <Crumbs :items="seo.breadcrumbs" />

        <img
            v-if="therapist.cover"
            :src="therapist.cover"
            alt=""
            class="mt-5 aspect-[4/1] w-full rounded-2xl object-cover"
        />

        <header
            class="mt-6 grid gap-6 sm:grid-cols-[10rem_1fr] lg:grid-cols-[12rem_1fr]"
        >
            <PersonAvatar
                :name="therapist.name"
                :photo="therapist.photo"
                class="w-32 sm:w-full"
            />
            <div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <h1 class="display text-4xl">{{ therapist.name }}</h1>
                    <VerifiedBadge v-if="therapist.verified" />
                </div>
                <p class="mt-1 text-lg">
                    {{ therapist.title }}
                    <span
                        v-if="
                            therapist.discipline &&
                            therapist.discipline !== therapist.title
                        "
                        class="text-muted-foreground"
                        >({{ therapist.discipline }})</span
                    >
                </p>
                <p
                    v-if="therapist.location"
                    class="mt-1 flex items-center gap-1.5 text-muted-foreground"
                >
                    <MapPin class="size-4" aria-hidden="true" />{{
                        therapist.location
                    }}
                    <template v-if="therapist.other_locations"
                        >and {{ therapist.other_locations }} more</template
                    >
                </p>
                <RichText
                    v-if="therapist.intro"
                    class="mt-4 max-w-2xl leading-relaxed"
                    :text="therapist.intro"
                />
                <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2">
                    <ModeTags
                        :online="therapist.online"
                        :in-person="therapist.in_person"
                    />
                    <span class="text-sm">{{ status }}</span>
                </div>
                <div class="mt-6 flex flex-wrap gap-3">
                    <Button v-if="canBook" as-child
                        ><Link :href="`${url}/book`"
                            >Book appointment</Link
                        ></Button
                    >
                    <Button :variant="canBook ? 'outline' : 'default'" as-child
                        ><a href="#enquire">Send enquiry</a></Button
                    >
                    <Button
                        v-if="therapist.waiting_list"
                        variant="outline"
                        @click="isWaiting = true"
                        >Join waiting list</Button
                    >
                    <Button
                        v-if="user"
                        variant="ghost"
                        :aria-pressed="isFavourite"
                        @click="save"
                        ><Heart
                            :class="{ 'fill-clay text-clay': isFavourite }"
                        />
                        {{ isFavourite ? 'Saved' : 'Save' }}</Button
                    >
                </div>
            </div>
        </header>

        <nav
            class="sticky top-16 z-20 -mx-4 mt-10 overflow-x-auto border-b bg-background px-4 sm:mx-0 sm:px-0"
            aria-label="On this page"
        >
            <ul class="flex gap-6 text-sm whitespace-nowrap">
                <li v-for="section in sections" :key="section.id">
                    <a
                        :href="`#${section.id}`"
                        class="block border-b-2 border-transparent py-3 hover:border-primary hover:text-primary"
                        >{{ section.label }}</a
                    >
                </li>
            </ul>
        </nav>

        <div class="grid gap-12 pt-10 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="grid min-w-0 gap-14 *:scroll-mt-32">
                <section id="about">
                    <h2 class="display text-2xl">About</h2>
                    <RichText
                        v-if="therapist.biography"
                        class="mt-4 leading-relaxed"
                        :text="therapist.biography"
                    />
                    <template
                        v-for="part in [
                            ['How I see therapy', therapist.philosophy],
                            ['How I work', therapist.approach],
                        ]"
                        :key="part[0]"
                    >
                        <template v-if="part[1]">
                            <h3 class="mt-6 font-semibold">{{ part[0] }}</h3>
                            <RichText
                                class="mt-1 leading-relaxed"
                                :text="part[1]"
                            />
                        </template>
                    </template>

                    <div
                        v-for="group in therapist.specialisation_groups"
                        :key="group.name"
                        class="mt-7"
                    >
                        <h3 class="font-semibold">{{ group.name }}</h3>
                        <ul class="mt-2 flex flex-wrap gap-2">
                            <li v-for="item in group.items" :key="item.slug">
                                <Link
                                    :href="`/specialisations/${item.slug}`"
                                    class="inline-block rounded-lg px-3 py-1.5 text-sm hover:underline"
                                    :class="
                                        item.primary
                                            ? 'bg-secondary font-medium text-secondary-foreground'
                                            : 'bg-muted'
                                    "
                                    >{{ item.name
                                    }}<span v-if="item.primary" class="sr-only">
                                        (main focus)</span
                                    ></Link
                                >
                            </li>
                        </ul>
                    </div>
                    <dl class="mt-8 grid gap-6 sm:grid-cols-2">
                        <div v-if="therapist.languages.length">
                            <dt class="font-semibold">Languages</dt>
                            <dd class="mt-1 text-muted-foreground">
                                {{ therapist.languages.join(', ') }}
                            </dd>
                        </div>
                        <div v-if="therapist.populations.length">
                            <dt class="font-semibold">Works with</dt>
                            <dd class="mt-1 text-muted-foreground">
                                {{
                                    therapist.populations
                                        .map((item) =>
                                            item.age_range
                                                ? `${item.name} (${item.age_range})`
                                                : item.name,
                                        )
                                        .join(', ')
                                }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section id="services">
                    <h2 class="display text-2xl">Services and fees</h2>
                    <ul class="mt-4 divide-y border-y">
                        <li
                            v-for="service in therapist.services"
                            :key="service.id"
                            class="grid gap-4 py-5 md:grid-cols-[1fr_16rem]"
                        >
                            <div>
                                <h3 class="text-lg font-semibold">
                                    {{ service.name }}
                                </h3>
                                <RichText
                                    v-if="service.description"
                                    class="mt-1 leading-relaxed text-muted-foreground"
                                    :text="service.description"
                                />
                                <p
                                    v-if="service.populations.length"
                                    class="mt-2 text-sm text-muted-foreground"
                                >
                                    For {{ service.populations.join(', ') }}
                                </p>
                                <p class="mt-2 text-sm">
                                    {{
                                        service.accepts_medical_aid
                                            ? 'Medical aid accepted for this service'
                                            : 'Private payment only for this service'
                                    }}<template
                                        v-if="!service.accepts_new_clients"
                                        >. Not open to new clients.</template
                                    >
                                </p>
                            </div>
                            <ul class="space-y-2">
                                <li
                                    v-for="mode in service.modes"
                                    :key="mode.mode"
                                    class="rounded-lg bg-mist px-4 py-3 text-sm"
                                >
                                    <span
                                        class="flex justify-between gap-3 font-medium"
                                        ><span>{{
                                            mode.mode === 'online'
                                                ? 'Online'
                                                : 'Face-to-face'
                                        }}</span
                                        ><span>{{ mode.fee }}</span></span
                                    >
                                    <span class="text-muted-foreground"
                                        >{{ mode.duration }} minutes<template
                                            v-if="mode.channels.length"
                                            >,
                                            {{
                                                mode.channels
                                                    .map((item) =>
                                                        item.label.toLowerCase(),
                                                    )
                                                    .join(' or ')
                                            }}</template
                                        ></span
                                    >
                                </li>
                                <li v-if="canBook && service.is_bookable">
                                    <Link
                                        :href="`${url}/book?service=${service.id}`"
                                        class="link text-sm"
                                        >Book {{ service.name }}</Link
                                    >
                                </li>
                            </ul>
                        </li>
                    </ul>
                    <RichText
                        v-if="therapist.online_details"
                        class="mt-4 leading-relaxed"
                        lead="Online sessions:"
                        :text="therapist.online_details"
                    />
                    <RichText
                        v-if="therapist.payment_arrangements"
                        class="mt-3 leading-relaxed"
                        lead="Payment:"
                        :text="therapist.payment_arrangements"
                    />
                    <RichText
                        class="mt-3 text-sm text-muted-foreground"
                        :text="notices.text('payment.profile')"
                    />
                </section>

                <section id="medical-aid">
                    <h2 class="display text-2xl">Medical aid</h2>
                    <p
                        v-if="therapist.medical_aid.acceptance === 'no'"
                        class="mt-4"
                    >
                        This practitioner does not work with medical aids.
                        Sessions are paid privately.
                    </p>
                    <template v-else>
                        <p
                            v-if="
                                therapist.medical_aid.acceptance === 'selected'
                            "
                            class="mt-4"
                        >
                            Medical aid is accepted for some services only.
                        </p>
                        <ul class="mt-4 divide-y border-y">
                            <li
                                v-for="scheme in therapist.medical_schemes"
                                :key="scheme.slug"
                                class="py-4"
                            >
                                <h3 class="font-semibold">{{ scheme.name }}</h3>
                                <p class="mt-1">
                                    <template v-if="scheme.plan_scope === 'all'"
                                        >All plans</template
                                    >
                                    <template
                                        v-else-if="
                                            scheme.plan_scope === 'selected'
                                        "
                                        >{{ scheme.plans.join(', ') }}</template
                                    >
                                    <template v-else
                                        >Plans not confirmed. Ask the
                                        practitioner about yours.</template
                                    >
                                </p>
                                <p
                                    v-if="
                                        scheme.billing.length ||
                                        scheme.requirements.length ||
                                        scheme.covered_mode
                                    "
                                    class="mt-1 text-sm text-muted-foreground"
                                >
                                    {{
                                        [
                                            ...scheme.billing,
                                            ...scheme.requirements,
                                            scheme.covered_mode,
                                        ]
                                            .filter(Boolean)
                                            .join('. ')
                                    }}
                                </p>
                                <RichText
                                    v-for="note in [
                                        scheme.restrictions,
                                        scheme.conditions,
                                    ].filter(Boolean)"
                                    :key="note ?? ''"
                                    class="mt-1 text-sm text-muted-foreground"
                                    :text="note ?? ''"
                                />
                            </li>
                        </ul>
                        <p
                            v-if="therapist.medical_aid_updated"
                            class="mt-3 text-sm text-muted-foreground"
                        >
                            Updated by the practitioner on
                            {{ therapist.medical_aid_updated }}.
                        </p>
                        <MedicalAidNotice class="mt-4" />
                    </template>
                </section>

                <section id="credentials">
                    <h2 class="display text-2xl">Credentials</h2>
                    <ul class="mt-4 divide-y border-y">
                        <li
                            v-for="row in therapist.registrations"
                            :key="row.number"
                            class="flex flex-wrap items-center justify-between gap-3 py-4"
                        >
                            <div>
                                <p class="font-semibold">
                                    {{ row.abbreviation }} {{ row.number }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ row.authority
                                    }}<template v-if="row.category"
                                        >, {{ row.category }}</template
                                    >
                                </p>
                            </div>
                            <a
                                v-if="row.register_url"
                                :href="row.register_url"
                                target="_blank"
                                rel="noopener"
                                class="link inline-flex items-center gap-1 text-sm"
                                >Check the register<ExternalLink
                                    class="size-3.5"
                                    aria-hidden="true"
                                /><span class="sr-only"
                                    >(opens in a new tab)</span
                                ></a
                            >
                        </li>
                        <li
                            v-for="row in therapist.qualifications"
                            :key="row.name"
                            class="py-4"
                        >
                            <p class="font-semibold">{{ row.name }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    [
                                        qualificationTypes[row.type],
                                        row.institution,
                                        row.year,
                                    ]
                                        .filter(Boolean)
                                        .join(', ')
                                }}
                            </p>
                        </li>
                        <li
                            v-for="row in therapist.memberships"
                            :key="row.organisation"
                            class="py-4"
                        >
                            <p class="font-semibold">{{ row.organisation }}</p>
                            <p class="text-sm text-muted-foreground">
                                Member<template v-if="row.since_year">
                                    since {{ row.since_year }}</template
                                >
                            </p>
                        </li>
                    </ul>
                    <p
                        v-if="therapist.years_experience"
                        class="mt-4 text-muted-foreground"
                    >
                        {{ therapist.years_experience }}
                        {{
                            therapist.years_experience === 1 ? 'year' : 'years'
                        }}
                        of experience.
                    </p>
                    <p
                        v-if="therapist.verified"
                        class="mt-4 rounded-xl bg-good-soft p-4 text-sm leading-relaxed"
                    >
                        <strong>Verified by Therapista</strong
                        ><template v-if="therapist.verified_on">
                            in {{ therapist.verified_on }}</template
                        >. We checked the registration, qualifications and
                        professional title against documents and the public
                        register. This is not a guarantee of treatment quality
                        or outcome.
                    </p>
                    <p
                        v-else
                        class="mt-4 rounded-xl bg-muted p-4 text-sm leading-relaxed"
                    >
                        Therapista has not verified this practitioner’s
                        credentials yet. You can check the registration number
                        with the council.
                    </p>
                </section>

                <section v-if="therapist.locations.length" id="locations">
                    <h2 class="display text-2xl">Locations</h2>
                    <div class="mt-4 grid gap-5 md:grid-cols-2">
                        <div
                            v-for="place in therapist.locations"
                            :key="place.id"
                            class="panel"
                        >
                            <h3 class="font-semibold">{{ place.name }}</h3>
                            <p class="mt-1 text-muted-foreground">
                                {{ place.address ?? place.area }}
                            </p>
                            <p
                                v-if="!place.address"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                You receive the street address when you book.
                            </p>
                            <ul class="mt-3 space-y-1.5 text-sm">
                                <li v-if="place.wheelchair" class="flex gap-2">
                                    <Accessibility
                                        class="size-4 text-primary"
                                        aria-hidden="true"
                                    />Wheelchair accessible
                                </li>
                                <li v-if="place.parking" class="flex gap-2">
                                    <CarFront
                                        class="size-4 text-primary"
                                        aria-hidden="true"
                                    />Parking
                                </li>
                                <li
                                    v-if="place.public_transport"
                                    class="flex gap-2"
                                >
                                    <Bus
                                        class="size-4 text-primary"
                                        aria-hidden="true"
                                    />Close to public transport
                                </li>
                            </ul>
                            <RichText
                                v-if="place.accessibility_notes"
                                class="mt-2 text-sm text-muted-foreground"
                                :text="place.accessibility_notes"
                            />
                            <RichText
                                v-if="place.directions"
                                class="mt-2 text-sm text-muted-foreground"
                                :text="place.directions"
                            />
                            <a
                                :href="`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(place.map_query)}`"
                                target="_blank"
                                rel="noopener"
                                class="link mt-4 inline-flex items-center gap-1 text-sm"
                                >{{
                                    place.address
                                        ? 'Open in Google Maps'
                                        : 'See the area on Google Maps'
                                }}<ExternalLink
                                    class="size-3.5"
                                    aria-hidden="true"
                            /></a>
                        </div>
                    </div>
                </section>

                <section v-if="canBook" id="book">
                    <h2 class="display text-2xl">Open times</h2>
                    <p class="mt-2 text-muted-foreground">
                        {{
                            therapist.policies?.instant
                                ? 'Bookings are confirmed at once.'
                                : 'The practitioner confirms each booking request.'
                        }}
                    </p>
                    <div class="panel mt-4">
                        <BookingPicker
                            v-model="choice"
                            :therapist="therapist"
                        />
                        <Button
                            v-if="choice.starts_at"
                            class="mt-6"
                            @click="continueBooking"
                            >Continue with this time</Button
                        >
                    </div>
                    <p
                        v-if="therapist.policies"
                        class="mt-3 text-sm leading-relaxed text-muted-foreground"
                    >
                        You can cancel up to
                        {{ therapist.policies.cancel_notice_hours }} hours, and
                        move your appointment up to
                        {{ therapist.policies.reschedule_notice_hours }} hours,
                        before it starts.
                    </p>
                    <RichText
                        v-if="therapist.policies?.text"
                        class="mt-2 text-sm leading-relaxed text-muted-foreground"
                        :text="therapist.policies.text"
                    />
                </section>

                <section v-if="reviews.count" id="reviews">
                    <h2 class="display text-2xl">Reviews</h2>
                    <p class="mt-2 flex items-center gap-2">
                        <Star
                            class="size-5 fill-clay text-clay"
                            aria-hidden="true"
                        />
                        <strong>{{ reviews.average }} out of 5</strong>
                        <span class="text-muted-foreground"
                            >from {{ reviews.count }}
                            {{
                                reviews.count === 1 ? 'review' : 'reviews'
                            }}</span
                        >
                    </p>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Only people who booked and attended through Therapista
                        can write a review. Every review is checked first.
                    </p>
                    <ul class="mt-4 divide-y border-y">
                        <li
                            v-for="review in reviews.items"
                            :key="review.id"
                            class="py-5"
                        >
                            <p class="flex flex-wrap items-center gap-x-3">
                                <strong>{{ review.name }}</strong>
                                <span class="text-sm"
                                    >{{ review.rating }} out of 5</span
                                >
                                <span class="text-sm text-muted-foreground">{{
                                    review.date
                                }}</span>
                            </p>
                            <RichText
                                class="mt-2 leading-relaxed"
                                :text="review.body"
                                no-links
                            />
                            <RichText
                                v-if="review.response"
                                class="mt-3 rounded-lg bg-mist p-3 text-sm leading-relaxed"
                                :lead="`Reply from ${therapist.name}:`"
                                :text="review.response"
                            />
                            <ConfirmButton
                                no-links
                                variant="link"
                                size="sm"
                                class="mt-1 px-0 text-muted-foreground"
                                title="Report this review"
                                description="Our team will read it again."
                                reason="What is wrong with it?"
                                reason-required
                                confirm="Send report"
                                :destructive="false"
                                :url="`/reviews/${review.id}/report`"
                                >Report</ConfirmButton
                            >
                        </li>
                    </ul>
                </section>
            </div>

            <aside class="grid content-start gap-6">
                <div id="enquire" class="panel scroll-mt-32">
                    <h2 class="display text-2xl">Send an enquiry</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Your message goes only to {{ therapist.name }}.
                    </p>
                    <EnquiryForm
                        v-if="!isPreview"
                        :therapist="therapist"
                        :challenge="challenge"
                        class="mt-5"
                    />
                    <p v-else class="mt-4 text-sm">
                        Visitors see your enquiry form here.
                    </p>
                </div>
                <div
                    v-if="
                        !isPreview &&
                        (therapist.has_telephone ||
                            therapist.has_whatsapp ||
                            therapist.website ||
                            therapist.social_links.length)
                    "
                    class="panel grid gap-3"
                >
                    <h2 class="font-semibold">Other ways to reach them</h2>
                    <template v-if="therapist.has_telephone">
                        <a
                            v-if="numbers.telephone"
                            :href="`tel:${numbers.telephone.replace(/\s/g, '')}`"
                            class="link flex items-center gap-2"
                            ><Phone class="size-4" aria-hidden="true" />{{
                                numbers.telephone
                            }}</a
                        >
                        <Button
                            v-else
                            variant="outline"
                            class="justify-start"
                            @click="reveal('telephone')"
                            ><Phone aria-hidden="true" />Show telephone
                            number</Button
                        >
                    </template>
                    <template v-if="therapist.has_whatsapp">
                        <a
                            v-if="numbers.whatsapp"
                            :href="whatsappLink(numbers.whatsapp)"
                            target="_blank"
                            rel="noopener"
                            class="link flex items-center gap-2"
                            ><MessageCircle
                                class="size-4"
                                aria-hidden="true"
                            />WhatsApp {{ numbers.whatsapp }}</a
                        >
                        <Button
                            v-else
                            variant="outline"
                            class="justify-start"
                            @click="reveal('whatsapp')"
                            ><MessageCircle aria-hidden="true" />Show WhatsApp
                            number</Button
                        >
                    </template>
                    <p v-if="contactFailed" class="text-sm" role="alert">
                        We could not load the number. Please try again in a
                        minute.
                    </p>
                    <a
                        v-if="therapist.website"
                        :href="therapist.website"
                        target="_blank"
                        rel="noopener nofollow"
                        class="link flex items-center gap-2 text-sm"
                        ><ExternalLink
                            class="size-4"
                            aria-hidden="true"
                        />Practice website</a
                    >
                    <a
                        v-for="link in therapist.social_links"
                        :key="link.url"
                        :href="link.url"
                        target="_blank"
                        rel="noopener nofollow"
                        class="link flex items-center gap-2 text-sm capitalize"
                        ><ExternalLink class="size-4" aria-hidden="true" />{{
                            link.platform
                        }}</a
                    >
                </div>
                <EmergencyNotice />
            </aside>
        </div>

        <KnowledgeGrid
            v-if="articles.length"
            class="pt-20"
            :title="`Articles by ${therapist.name}`"
            :articles="articles"
            :more="{
                label: 'All articles',
                href: `/articles/authors/${therapist.slug}`,
            }"
        />
        <section v-if="related.length" class="pt-20">
            <h2 class="display text-2xl">Others who may suit you</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Chosen by shared specialisations and area.
            </p>
            <div class="mt-5 grid gap-5 md:grid-cols-3">
                <TherapistCard
                    v-for="item in related"
                    :key="item.id"
                    :therapist="item"
                    compact
                />
            </div>
        </section>
    </div>

    <Modal
        v-model:open="isWaiting"
        title="Join the waiting list"
        :description="`We email you when ${therapist.name} has space.`"
    >
        <WaitingListForm
            :therapist="therapist"
            :challenge="challenge"
            @done="isWaiting = false"
        />
    </Modal>
</template>
