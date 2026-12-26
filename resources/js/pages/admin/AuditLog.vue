<script setup lang="ts">
import { plainText } from '@/lib/richText';
import EmptyState from '@/components/site/EmptyState.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import SearchBox from '@/components/site/SearchBox.vue';
import TableBox from '@/components/site/TableBox.vue';
import type { Paginated } from '@/types';

defineProps<{
    q: string;
    logs: Paginated<{
        id: number;
        action: string;
        summary: string | null;
        who: string;
        ip: string | null;
        subject: string | null;
        at: string;
    }>;
}>();
</script>

<template>
    <PageShell
        title="Audit log"
        description="Who changed what. Entries cannot be edited."
    >
        <SearchBox
            url="/admin/audit"
            label="Action, detail or person"
            :value="q"
        />
        <TableBox v-if="logs.data.length" class="mt-6">
            <thead>
                <tr>
                    <th>When</th>
                    <th>Who</th>
                    <th>What</th>
                    <th>On</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in logs.data" :key="row.id">
                    <td class="whitespace-nowrap">{{ row.at }}</td>
                    <td>
                        {{ row.who
                        }}<span class="block text-muted-foreground">{{
                            row.ip
                        }}</span>
                    </td>
                    <td class="break-words">
                        {{ row.action
                        }}<span
                            v-if="row.summary"
                            class="block text-muted-foreground"
                            >{{ plainText(row.summary) }}</span
                        >
                    </td>
                    <td class="whitespace-nowrap">{{ row.subject }}</td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState v-else class="mt-6" title="Nothing found" />
        <Pager :page="logs" class="mt-6" />
    </PageShell>
</template>
