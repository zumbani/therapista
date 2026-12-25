<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed, ref } from 'vue';
import BarList from '@/components/charts/BarList.vue';
import LineChart from '@/components/charts/LineChart.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import PageShell from '@/components/site/PageShell.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';
import { addDays, shortDate } from '@/lib/dates';
import type { Option } from '@/types';

const props = defineProps<{
    reports: Option[];
    key?: string;
    from: string;
    to: string;
    report: {
        title: string;
        columns: string[];
        rows: (string | number | null)[][];
        chart: 'line' | 'bar' | null;
        value: number;
    };
}>();
const report = ref<string | number | null>(
    props.reports.find((item) => item.label === props.report.title)?.value ??
        null,
);
const from = ref(props.from);
const to = ref(props.to);
const show = () =>
    router.get(`/admin/reports/${report.value}`, {
        from: from.value,
        to: to.value,
    });
const exportUrl = (format: string) =>
    `/admin/reports/${report.value}/export?format=${format}&from=${props.from}&to=${props.to}`;

// Daily reports leave out empty days. On the line they count as zero.
function everyDay() {
    const totals = new Map(
        props.report.rows.map((row) => [
            row[0],
            Number(row[props.report.value]),
        ]),
    );
    const days = [];

    for (let date = props.from; date <= props.to; date = addDays(date, 1)) {
        days.push({ label: shortDate(date), value: totals.get(date) ?? 0 });
    }

    return days;
}

const byRow = () =>
    props.report.rows.map((row) => ({
        label: row
            .slice(0, props.report.value)
            .filter((cell) => typeof cell === 'string')
            .join(', '),
        value: Number(row[props.report.value]),
    }));
const points = computed(() =>
    props.report.chart === 'line' ? everyDay() : byRow(),
);
</script>

<template>
    <PageShell :title="props.report.title">
        <template #actions>
            <Button
                v-for="format in ['csv', 'xlsx']"
                :key="format"
                variant="outline"
                as-child
                ><a :href="exportUrl(format)"
                    ><Download aria-hidden="true" />{{
                        format === 'csv' ? 'CSV' : 'Excel'
                    }}</a
                ></Button
            >
        </template>
        <form class="flex flex-wrap items-end gap-4" @submit.prevent="show">
            <SelectField
                v-model="report"
                class="w-64"
                label="Report"
                :options="reports"
            />
            <TextField v-model="from" type="date" label="From" />
            <TextField v-model="to" type="date" label="Until" />
            <Button type="submit">Show</Button>
        </form>
        <template v-if="props.report.rows.length">
            <section
                v-if="
                    props.report.chart &&
                    points.some((point) => point.value > 0)
                "
                class="panel mt-8"
            >
                <h2 class="mb-4 font-semibold">
                    {{ props.report.columns[props.report.value] }}
                </h2>
                <LineChart
                    v-if="props.report.chart === 'line'"
                    :label="props.report.columns[props.report.value]"
                    :points="points"
                />
                <BarList
                    v-else
                    :items="
                        points.filter((point) => point.value > 0).slice(0, 12)
                    "
                />
            </section>
            <TableBox class="mt-8">
                <thead>
                    <tr>
                        <th
                            v-for="column in props.report.columns"
                            :key="column"
                        >
                            {{ column }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, index) in props.report.rows" :key="index">
                        <td
                            v-for="(cell, column) in row"
                            :key="column"
                            class="tabular-nums"
                        >
                            {{ cell }}
                        </td>
                    </tr>
                </tbody>
            </TableBox>
        </template>
        <EmptyState
            v-else
            class="mt-8"
            title="Nothing in this period"
            text="Choose a longer period."
        />
    </PageShell>
</template>
