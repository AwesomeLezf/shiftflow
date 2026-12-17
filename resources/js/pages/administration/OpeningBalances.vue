<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminPagination from '@/components/administration/AdminPagination.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { index as leaveTypes } from '@/routes/administration/leave-types';
import { index, show, store } from '@/routes/administration/opening-balances';
import { unitLabels } from '@/types/leave';
import type {
    LeaveBalance,
    LeaveEmployee,
    LeaveType,
    Paginated,
} from '@/types/leave';

const props = defineProps<{
    year: number;
    balances: Paginated<LeaveBalance>;
    employees: LeaveEmployee[];
    pools: Pick<LeaveType, 'id' | 'name' | 'unit'>[];
}>();
const { locale, t } = useLocale();
const yearFilter = useForm({ year: props.year });
const form = useForm({
    employee_profile_id: null as number | null,
    leave_type_id: null as number | null,
    year: props.year,
    amount: '',
    reason: '',
});

watch(
    () => props.year,
    (year) => {
        yearFilter.year = year;
        form.year = year;
    },
);

const employeesByName = computed(() =>
    [...props.employees].sort((a, b) =>
        a.user.name.localeCompare(b.user.name, locale.value),
    ),
);
const amountFormat = computed(
    () => new Intl.NumberFormat(locale.value, { maximumFractionDigits: 2 }),
);
const pool = computed(() =>
    props.pools.find((candidate) => candidate.id === form.leave_type_id),
);

function edit(balance: LeaveBalance) {
    form.employee_profile_id = balance.employee_profile_id;
    form.leave_type_id = balance.leave_type_id;
    form.year = balance.year;
    const value = String(balance.amount_hundredths / 100);
    form.amount = locale.value === 'pl' ? value.replace('.', ',') : value;
    form.reason = '';
    form.clearErrors();
}

function save() {
    form.post(store().url, {
        preserveScroll: true,
        onSuccess: () => form.reset('amount', 'reason'),
    });
}
</script>

<template>
    <AdminSection
        :title="t('Opening balances')"
        section="leave"
        leave-section="balances"
    >
        <div
            class="grid items-start gap-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]"
        >
            <div class="grid gap-4">
                <form
                    class="flex flex-wrap items-end gap-3"
                    @submit.prevent="
                        yearFilter.get(index().url, {
                            preserveState: true,
                            replace: true,
                        })
                    "
                >
                    <AdminField
                        id="balance-filter-year"
                        :label="t('Balance year')"
                    >
                        <Input
                            id="balance-filter-year"
                            v-model="yearFilter.year"
                            type="number"
                            min="1900"
                            max="9999"
                            required
                        />
                    </AdminField>
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="yearFilter.processing"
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
                                <th scope="col" class="p-3">
                                    {{ t('Employee') }}
                                </th>
                                <th scope="col" class="p-3">
                                    {{ t('Balance pool') }}
                                </th>
                                <th scope="col" class="p-3">
                                    {{ t('Opening balance') }}
                                </th>
                                <th scope="col" class="p-3">
                                    <span class="sr-only">{{
                                        t('Actions')
                                    }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="balance in balances.data"
                                :key="balance.id"
                                class="border-t"
                            >
                                <td class="p-3">
                                    {{ balance.employee.user.name }}
                                </td>
                                <td class="p-3">
                                    {{ balance.leave_type.name }}
                                </td>
                                <td class="p-3 tabular-nums">
                                    {{
                                        amountFormat.format(
                                            balance.amount_hundredths / 100,
                                        )
                                    }}
                                    ·
                                    {{ t(unitLabels[balance.leave_type.unit]) }}
                                </td>
                                <td class="p-3">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            type="button"
                                            @click="edit(balance)"
                                            >{{ t('Edit') }}</Button
                                        >
                                        <Link
                                            :href="show(balance.id)"
                                            class="underline underline-offset-4"
                                            >{{ t('History') }}</Link
                                        >
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p
                    v-else
                    class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
                >
                    {{ t('No opening balances for this year.') }}
                </p>
                <AdminPagination
                    :pages="balances"
                    :label="t('Opening balance pages')"
                />
            </div>

            <form
                v-if="pools.length && employees.length"
                class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5"
                @submit.prevent="save"
            >
                <h2 class="font-semibold">{{ t('Set opening balance') }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Enter the total opening amount for the employee, pool, and year.',
                        )
                    }}
                </p>
                <AdminField
                    id="balance-employee"
                    :label="t('Employee')"
                    :error="form.errors.employee_profile_id"
                    v-slot="{ errorId }"
                >
                    <AdminSelect
                        id="balance-employee"
                        v-model="form.employee_profile_id"
                        required
                        :aria-describedby="errorId"
                    >
                        <option :value="null" disabled>
                            {{ t('Choose an employee') }}
                        </option>
                        <option
                            v-for="employee in employeesByName"
                            :key="employee.id"
                            :value="employee.id"
                        >
                            {{ employee.user.name }} ({{ employee.user.email }})
                        </option>
                    </AdminSelect>
                </AdminField>
                <AdminField
                    id="balance-pool"
                    :label="t('Balance pool')"
                    :error="form.errors.leave_type_id"
                    v-slot="{ errorId }"
                >
                    <AdminSelect
                        id="balance-pool"
                        v-model="form.leave_type_id"
                        required
                        :aria-describedby="errorId"
                    >
                        <option :value="null" disabled>
                            {{ t('Choose a balance pool') }}
                        </option>
                        <option
                            v-for="item in pools"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }} · {{ t(unitLabels[item.unit]) }}
                        </option>
                    </AdminSelect>
                </AdminField>
                <div class="grid grid-cols-2 gap-3">
                    <AdminField
                        id="balance-year"
                        :label="t('Balance year')"
                        :error="form.errors.year"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="balance-year"
                            v-model="form.year"
                            type="number"
                            min="1900"
                            max="9999"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="balance-amount"
                        :label="pool ? t(unitLabels[pool.unit]) : t('Amount')"
                        :error="form.errors.amount"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="balance-amount"
                            v-model="form.amount"
                            inputmode="decimal"
                            maxlength="9"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                </div>
                <AdminField
                    id="balance-reason"
                    :label="t('Reason')"
                    :error="form.errors.reason"
                    v-slot="{ errorId }"
                >
                    <Input
                        id="balance-reason"
                        v-model="form.reason"
                        maxlength="255"
                        required
                        :aria-describedby="errorId"
                    />
                </AdminField>
                <Button
                    type="submit"
                    class="w-fit"
                    :disabled="form.processing"
                    >{{ t('Save opening balance') }}</Button
                >
            </form>
            <div
                v-else
                class="grid gap-2 rounded-xl border bg-card p-4 text-sm"
            >
                <p v-if="!employees.length">
                    {{
                        t('Add an employee before setting an opening balance.')
                    }}
                </p>
                <p v-if="!pools.length">
                    {{
                        t(
                            'Add a leave type with its own balance before setting an opening balance.',
                        )
                    }}
                </p>
                <Link
                    v-if="!pools.length"
                    :href="leaveTypes()"
                    class="w-fit font-medium underline underline-offset-4"
                    >{{ t('Leave types') }}</Link
                >
            </div>
        </div>
    </AdminSection>
</template>
