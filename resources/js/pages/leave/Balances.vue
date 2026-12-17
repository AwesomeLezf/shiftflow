<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminPagination from '@/components/administration/AdminPagination.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import BalanceSection from '@/components/leave/BalanceSection.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import {
    index as adminIndex,
    show as adminShow,
} from '@/routes/administration/balances';
import { index as openingBalances } from '@/routes/administration/opening-balances';
import { index, show } from '@/routes/balances';
import { unitLabels } from '@/types/leave';
import type { BalanceSummary, LeaveEmployee, Paginated } from '@/types/leave';

const props = defineProps<{
    isAdmin: boolean;
    year: number;
    employeeId: number | null;
    employees: LeaveEmployee[];
    balances: Paginated<BalanceSummary>;
}>();

const { locale, t } = useLocale();
const { formatAmount } = useLeaveFormat();
const filters = useForm({
    employee: props.isAdmin ? props.employeeId : null,
    year: props.year,
});
const employeesByName = computed(() =>
    [...props.employees].sort((a, b) =>
        a.user.name.localeCompare(b.user.name, locale.value),
    ),
);

function filter() {
    filters.get((props.isAdmin ? adminIndex() : index()).url, {
        replace: true,
    });
}
</script>

<template>
    <BalanceSection :title="t('Balances')" :is-admin="isAdmin">
        <template v-if="isAdmin" #actions>
            <Button as-child variant="outline">
                <Link :href="openingBalances({ query: { year } })">{{
                    t('Opening balances')
                }}</Link>
            </Button>
        </template>

        <form class="flex flex-wrap items-end gap-3" @submit.prevent="filter">
            <AdminField
                v-if="isAdmin"
                id="balances-employee"
                :label="t('Employee')"
            >
                <AdminSelect id="balances-employee" v-model="filters.employee">
                    <option :value="null">{{ t('All employees') }}</option>
                    <option
                        v-for="employee in employeesByName"
                        :key="employee.id"
                        :value="employee.id"
                    >
                        {{ employee.user.name }}
                    </option>
                </AdminSelect>
            </AdminField>
            <AdminField id="balances-year" :label="t('Balance year')">
                <Input
                    id="balances-year"
                    v-model="filters.year"
                    type="number"
                    min="1900"
                    max="9999"
                    required
                />
            </AdminField>
            <Button
                type="submit"
                variant="outline"
                :disabled="filters.processing"
                >{{ t('Show balances') }}</Button
            >
        </form>

        <div
            v-if="balances.data.length"
            class="overflow-x-auto rounded-xl border bg-card"
        >
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th v-if="isAdmin" scope="col" class="p-3">
                            {{ t('Employee') }}
                        </th>
                        <th scope="col" class="p-3">{{ t('Balance pool') }}</th>
                        <th scope="col" class="p-3">{{ t('Available') }}</th>
                        <th scope="col" class="p-3">{{ t('Reserved') }}</th>
                        <th scope="col" class="p-3">{{ t('Used') }}</th>
                        <th scope="col" class="p-3">{{ t('Unit') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="balance in balances.data"
                        :key="balance.id"
                        class="border-t tabular-nums"
                    >
                        <td v-if="isAdmin" class="p-3">
                            {{ balance.employee_name }}
                        </td>
                        <th scope="row" class="p-3 font-medium">
                            <Link
                                :href="
                                    isAdmin
                                        ? adminShow(balance.id)
                                        : show(balance.id)
                                "
                                class="underline underline-offset-4"
                                >{{ balance.pool_name }}</Link
                            >
                        </th>
                        <td class="p-3">
                            {{ formatAmount(balance.available_hundredths) }}
                        </td>
                        <td class="p-3">
                            {{ formatAmount(balance.reserved_hundredths) }}
                        </td>
                        <td class="p-3">
                            {{ formatAmount(balance.used_hundredths) }}
                        </td>
                        <td class="p-3">{{ t(unitLabels[balance.unit]) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-else
            class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
        >
            {{ t('No balances for this year.') }}
        </p>
        <AdminPagination :pages="balances" :label="t('Balance list pages')" />
    </BalanceSection>
</template>
