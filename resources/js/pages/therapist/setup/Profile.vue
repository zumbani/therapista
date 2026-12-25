<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import Combobox from '@/components/form/Combobox.vue';
import ImageUpload from '@/components/form/ImageUpload.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import { Button } from '@/components/ui/button';
import SetupFrame from '@/layouts/SetupFrame.vue';
import type { Option, Setup } from '@/types';

type ProfileData = {
    display_name: string;
    professional_title: string | null;
    short_intro: string | null;
    biography: string | null;
    philosophy: string | null;
    treatment_approach: string | null;
    online_session_details: string | null;
    payment_arrangements: string | null;
    gender: string | null;
    years_experience: number | null;
    website: string | null;
    telephone: string | null;
    whatsapp: string | null;
    show_telephone: boolean;
    show_whatsapp: boolean;
    client_status: string;
    languages: number[];
    populations: number[];
    social_links: { platform: string; url: string }[];
};
const props = defineProps<{
    setup: Setup;
    isVerified: boolean;
    profile: ProfileData;
    photo: string | null;
    cover: string | null;
    canUseCover: boolean;
    languages: { id: number; name: string }[];
    populations: { id: number; name: string; age_range: string | null }[];
    clientStatuses: Option[];
    platforms: string[];
}>();

const urlStart = 'https://';
const platformOptions = props.platforms.map((item) => ({
    value: item,
    label: item === 'x' ? 'X' : item[0].toUpperCase() + item.slice(1),
}));
const form = useForm({ ...props.profile });
const errorAt = (key: string) => (form.errors as Record<string, string>)[key];
const save = () =>
    form.put('/practice/setup/profile', {
        preserveScroll: 'errors',
        onSuccess: () => {
            if (!props.setup.submitted) {
                router.visit('/practice/setup/preview');
            }
        },
    });

function addLink() {
    const platform = props.platforms.find(
        (item) => !form.social_links.some((link) => link.platform === item),
    );

    if (platform) {
        form.social_links.push({ platform, url: '' });
    }
}
</script>

<template>
    <SetupFrame
        :setup="setup"
        step="profile"
        title="Your profile"
        description="Write to one person who is thinking about contacting you. Plain words work better than technical ones."
    >
        <section class="grid gap-6 border-b pb-8">
            <ImageUpload
                kind="photo"
                :current="photo"
                label="Profile photo"
                hint="A clear photo of your face. JPG, PNG or WebP up to 8 MB."
            >
                <PersonAvatar
                    :name="form.display_name || 'T'"
                    :photo="photo"
                    class="w-24"
                />
            </ImageUpload>
            <ImageUpload
                v-if="canUseCover"
                kind="cover"
                :current="cover"
                label="Cover photo"
                hint="A wide picture of your rooms, for example."
            >
                <img
                    v-if="cover"
                    :src="cover"
                    alt=""
                    class="aspect-[16/5] w-56 rounded-xl object-cover"
                />
            </ImageUpload>
        </section>
        <form class="mt-8 grid gap-10" @submit.prevent="save">
            <section class="grid gap-5 sm:grid-cols-2">
                <h2 class="font-semibold sm:col-span-2">Who you are</h2>
                <TextField
                    v-model="form.display_name"
                    label="Name on your profile"
                    required
                    :hint="
                        isVerified
                            ? 'Changing this sends your profile back for verification.'
                            : undefined
                    "
                    :error="form.errors.display_name"
                />
                <TextField
                    v-model="form.professional_title"
                    label="Professional title"
                    placeholder="Clinical psychologist"
                    :hint="
                        isVerified
                            ? 'Changing this sends your profile back for verification.'
                            : 'Use only a title you are registered to use.'
                    "
                    :error="form.errors.professional_title"
                />
                <AreaField
                    v-model="form.short_intro"
                    class="sm:col-span-2"
                    label="Short introduction"
                    hint="One or two sentences. Shown in search results."
                    :rows="2"
                    :maxlength="300"
                    :error="form.errors.short_intro"
                />
                <AreaField
                    v-model="form.biography"
                    class="sm:col-span-2"
                    label="About you"
                    :rows="8"
                    :maxlength="6000"
                    :error="form.errors.biography"
                />
                <AreaField
                    v-model="form.philosophy"
                    label="How you see therapy"
                    optional
                    :maxlength="3000"
                    :error="form.errors.philosophy"
                />
                <AreaField
                    v-model="form.treatment_approach"
                    label="How you work"
                    optional
                    :maxlength="3000"
                    :error="form.errors.treatment_approach"
                />
                <SelectField
                    v-model="form.gender"
                    label="Gender"
                    optional
                    placeholder="Prefer not to say"
                    hint="Some clients search by this. Leave it out if you like."
                    :options="[
                        { value: 'female', label: 'Woman' },
                        { value: 'male', label: 'Man' },
                        { value: 'non-binary', label: 'Non-binary' },
                    ]"
                    :error="form.errors.gender"
                />
                <SelectField
                    v-model="form.client_status"
                    label="New clients"
                    :options="clientStatuses"
                    :error="form.errors.client_status"
                />
            </section>

            <section class="grid gap-5 sm:grid-cols-2">
                <h2 class="font-semibold sm:col-span-2">Who you work with</h2>
                <Combobox
                    v-model="form.languages"
                    multiple
                    label="Languages you work in"
                    :options="
                        languages.map((item) => ({
                            value: item.id,
                            label: item.name,
                        }))
                    "
                    :error="form.errors.languages"
                />
                <Combobox
                    v-model="form.populations"
                    multiple
                    label="Client groups"
                    :options="
                        populations.map((item) => ({
                            value: item.id,
                            label: item.age_range
                                ? `${item.name} (${item.age_range})`
                                : item.name,
                        }))
                    "
                    :error="form.errors.populations"
                />
            </section>

            <section class="grid gap-5 sm:grid-cols-2">
                <h2 class="font-semibold sm:col-span-2">
                    Practical information
                </h2>
                <AreaField
                    v-model="form.payment_arrangements"
                    label="How clients pay you"
                    optional
                    :rows="3"
                    hint="For example EFT before the session. Do not add bank details."
                    :maxlength="2000"
                    :error="form.errors.payment_arrangements"
                />
                <AreaField
                    v-model="form.online_session_details"
                    label="How online sessions work"
                    optional
                    :rows="3"
                    :maxlength="2000"
                    :error="form.errors.online_session_details"
                />
            </section>

            <section class="grid gap-5 sm:grid-cols-2">
                <h2 class="font-semibold sm:col-span-2">Contact details</h2>
                <p class="-mt-3 text-sm text-muted-foreground sm:col-span-2">
                    Enquiries always reach you through the form. Numbers only
                    show if you tick the box, after a visitor asks for them.
                </p>
                <div class="grid content-start gap-3">
                    <TextField
                        v-model="form.telephone"
                        label="Telephone"
                        type="tel"
                        :error="form.errors.telephone"
                    />
                    <CheckField
                        v-model="form.show_telephone"
                        label="Show on my profile"
                    />
                </div>
                <div class="grid content-start gap-3">
                    <TextField
                        v-model="form.whatsapp"
                        label="WhatsApp"
                        type="tel"
                        :error="form.errors.whatsapp"
                    />
                    <CheckField
                        v-model="form.show_whatsapp"
                        label="Show on my profile"
                    />
                </div>
                <TextField
                    v-model="form.website"
                    class="sm:col-span-2"
                    label="Website"
                    type="url"
                    optional
                    :placeholder="urlStart"
                    :error="form.errors.website"
                />
                <div class="grid gap-3 sm:col-span-2">
                    <div
                        v-for="(link, index) in form.social_links"
                        :key="index"
                        class="grid grid-cols-[9rem_1fr_auto] items-end gap-3"
                    >
                        <SelectField
                            v-model="link.platform"
                            label="Platform"
                            :options="platformOptions"
                            :error="errorAt(`social_links.${index}.platform`)"
                        />
                        <TextField
                            v-model="link.url"
                            label="Address"
                            type="url"
                            :placeholder="urlStart"
                            :error="errorAt(`social_links.${index}.url`)"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Remove this link"
                            @click="form.social_links.splice(index, 1)"
                            ><Trash2
                        /></Button>
                    </div>
                    <Button
                        v-if="form.social_links.length < platforms.length"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="justify-self-start"
                        @click="addLink"
                        ><Plus aria-hidden="true" />Add a social media
                        link</Button
                    >
                </div>
            </section>
            <Button
                type="submit"
                class="justify-self-start"
                :disabled="form.processing"
                >{{
                    setup.submitted ? 'Save profile' : 'Save and see preview'
                }}</Button
            >
        </form>
    </SetupFrame>
</template>
