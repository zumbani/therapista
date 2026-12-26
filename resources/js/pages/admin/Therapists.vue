<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import SignInAs from '@/components/admin/SignInAs.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Modal from '@/components/site/Modal.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import SearchBox from '@/components/site/SearchBox.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';
import type { Option, Paginated } from '@/types';

const props = defineProps<{
    can: { edit: boolean; impersonate: boolean };
    filters: Record<string, string>;
    verificationOptions: Option[];
    plans: Option[];
    therapists: Paginated<{
        id: number;
        name: string;
        email: string;
        discipline: string | null;
        verification: string;
        verification_label: string;
        plan: string | null;
        subscription_label: string | null;
        listed: boolean;
        suspended: boolean;
        joined: string;
    }>;
}>();
const filter = (key: string, value: unknown) =>
    router.get(
        '/admin/therapists',
        Object.fromEntries(
            Object.entries({ ...props.filters, [key]: value }).filter(
                ([, item]) => item,
            ),
        ) as Record<string, string>,
        { preserveState: true },
    );
const isAdding = ref(false);
const person = useForm({ first_name: '', last_name: '', email: '', phone: '' });
</script>

<template>
    <PageShell title="Therapists">
        <template v-if="can.edit" #actions>
            <Button @click="isAdding = true"
                ><Plus aria-hidden="true" />Add therapist</Button
            >
        </template>
        <div class="flex flex-wrap items-end gap-4">
            <SearchBox
                url="/admin/therapists"
                label="Name, email or registration number"
                :value="filters.q"
                :keep="filters"
            />
            <SelectField
                label="Verification"
                placeholder="Any"
                :model-value="filters.verification ?? null"
                :options="verificationOptions"
                @update:model-value="filter('verification', $event)"
            />
            <SelectField
                label="Listing"
                placeholder="Any"
                :model-value="filters.listing ?? null"
                :options="[
                    { value: 'listed', label: 'Listed' },
                    { value: 'unlisted', label: 'Not listed' },
                    { value: 'suspended', label: 'Suspended' },
                ]"
                @update:model-value="filter('listing', $event)"
            />
            <SelectField
                label="Package"
                placeholder="Any"
                :model-value="filters.plan ?? null"
                :options="plans"
                @update:model-value="filter('plan', $event)"
            />
        </div>
        <TableBox v-if="therapists.data.length" class="mt-6">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Profession</th>
                    <th>Verification</th>
                    <th>Package</th>
                    <th>Listing</th>
                    <th>Joined</th>
                    <th v-if="can.impersonate">
                        <span class="sr-only">Actions</span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in therapists.data" :key="row.id">
                    <td>
                        <Link
                            :href="`/admin/therapists/${row.id}`"
                            class="link"
                            >{{ row.name }}</Link
                        >
                        <span class="block text-muted-foreground">{{
                            row.email
                        }}</span>
                    </td>
                    <td>{{ row.discipline ?? 'Not chosen' }}</td>
                    <td>
                        <StatusBadge
                            :status="row.verification"
                            :label="row.verification_label"
                        />
                    </td>
                    <td>
                        {{ row.plan ?? 'None'
                        }}<span class="block text-muted-foreground">{{
                            row.subscription_label
                        }}</span>
                    </td>
                    <td>
                        {{
                            row.suspended
                                ? 'Suspended'
                                : row.listed
                                  ? 'Listed'
                                  : 'Not listed'
                        }}
                    </td>
                    <td class="whitespace-nowrap">{{ row.joined }}</td>
                    <td v-if="can.impersonate">
                        <SignInAs
                            v-if="!row.suspended"
                            :id="row.id"
                            :name="row.name"
                            size="sm"
                        />
                    </td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState v-else class="mt-6" title="Nobody matches" />
        <Pager :page="therapists" class="mt-6" />
        <Modal
            v-model:open="isAdding"
            title="Add a therapist"
            description="They receive an email to set their own password. Until then you can prepare their profile by signing in as them."
        >
            <form
                class="grid gap-4 sm:grid-cols-2"
                @submit.prevent="person.post('/admin/therapists')"
            >
                <TextField
                    v-model="person.first_name"
                    label="First name"
                    required
                    :error="person.errors.first_name"
                />
                <TextField
                    v-model="person.last_name"
                    label="Last name"
                    required
                    :error="person.errors.last_name"
                />
                <TextField
                    v-model="person.email"
                    type="email"
                    label="Email"
                    required
                    :error="person.errors.email"
                />
                <TextField
                    v-model="person.phone"
                    type="tel"
                    label="Phone"
                    required
                    :error="person.errors.phone"
                />
                <FormErrors class="sm:col-span-2" :keys="['form']" />
                <div class="flex justify-end gap-3 sm:col-span-2">
                    <Button
                        type="button"
                        variant="ghost"
                        @click="isAdding = false"
                        >Go back</Button
                    >
                    <Button type="submit" :disabled="person.processing"
                        >Add therapist</Button
                    >
                </div>
            </form>
        </Modal>
    </PageShell>
</template>
