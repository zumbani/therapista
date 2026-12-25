<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import PageShell from '@/components/site/PageShell.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';

type StaffMember = {
    id: number;
    name: string;
    email: string;
    role: string;
    two_factor: boolean;
    last_login: string | null;
};
const props = defineProps<{
    staff: StaffMember[];
    roles: { value: string; label: string; permissions: string[] }[];
}>();
const page = usePage();
const form = useForm({
    email: '',
    first_name: '',
    last_name: '',
    role: null as string | null,
});
const permissions = computed(
    () => props.roles.find((role) => role.value === form.role)?.permissions,
);
const label = (value: string) =>
    props.roles.find((role) => role.value === value)?.label ?? value;
</script>

<template>
    <PageShell
        title="Staff"
        description="Everyone here must use two-factor login."
    >
        <TableBox>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Role</th>
                    <th>Two-factor login</th>
                    <th>Last login</th>
                    <th><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="member in staff" :key="member.id">
                    <td>
                        {{ member.name
                        }}<span class="block text-muted-foreground">{{
                            member.email
                        }}</span>
                    </td>
                    <td>{{ label(member.role) }}</td>
                    <td>{{ member.two_factor ? 'On' : 'Not yet' }}</td>
                    <td>{{ member.last_login ?? 'Never' }}</td>
                    <td>
                        <ConfirmButton
                            v-if="member.id !== page.props.auth.user?.id"
                            size="sm"
                            :title="`Remove ${member.name}?`"
                            description="They are logged out straight away. What they did stays in the audit log."
                            confirm="Remove access"
                            :url="`/admin/staff/${member.id}`"
                            method="delete"
                            :error-keys="['role']"
                            >Remove</ConfirmButton
                        >
                    </td>
                </tr>
            </tbody>
        </TableBox>
        <form
            class="mt-10 grid max-w-2xl gap-5 sm:grid-cols-2"
            @submit.prevent="
                form.post('/admin/staff', {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                })
            "
        >
            <div class="sm:col-span-2">
                <h2 class="display text-2xl">Add someone, or change a role</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Use the same email to change an existing role. New people
                    get an email to choose a password.
                </p>
                <FormErrors class="mt-3" />
            </div>
            <TextField
                v-model="form.first_name"
                label="First name"
                required
                :error="form.errors.first_name"
            />
            <TextField
                v-model="form.last_name"
                label="Last name"
                required
                :error="form.errors.last_name"
            />
            <TextField
                v-model="form.email"
                type="email"
                label="Work email"
                required
                :error="form.errors.email"
            />
            <SelectField
                v-model="form.role"
                label="Role"
                placeholder="Choose one"
                required
                :options="roles"
                :error="form.errors.role"
            />
            <p v-if="permissions" class="text-sm sm:col-span-2">
                This role can: {{ permissions.join(', ') }}.
            </p>
            <Button
                type="submit"
                class="justify-self-start"
                :disabled="form.processing"
                >Save</Button
            >
        </form>
    </PageShell>
</template>
