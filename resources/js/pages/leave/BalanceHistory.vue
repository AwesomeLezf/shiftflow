<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminPagination from '@/components/administration/AdminPagination.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import InputError from '@/components/InputError.vue';
import BalanceSection from '@/components/leave/BalanceSection.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { adjust, index as adminIndex } from '@/routes/administration/balances';
import { index } from '@/routes/balances';
import { show } from '@/routes/leave-requests';
import { balanceEventLabels, unitLabels } from '@/types/leave';
import type {
    BalanceHistoryEntry,
    BalanceSummary,
    Paginated,
} from '@/types/leave';

const props = defineProps<{
    balance: BalanceSummary;
    history: Paginated<BalanceHistoryEntry>;
    isAdmin: boolean;
    timezone: string;
    operationId: string | null;
}>();

const { locale, t } = useLocale();
const { formatDate, formatAmount } = useLeaveFormat();
const dateTime = computed(
    () =>
        new Intl.DateTimeFormat(locale.value, {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: props.timezone,
        }),
);
const form = useForm({
    direction: 'increase',
    amount: '',
    reason: '',
    operation_id: props.operationId,
});
const back = computed(() =>
    props.isAdmin
        ? adminIndex({
              query: {
                  year: props.balance.year,
                  employee: props.balance.employee_id,
              },
          })
        : index({ query: { year: props.balance.year } }),
);

function save() {
    form.post(adjust(props.balance.id).url, {
        preserveState: 'errors',
        preserveScroll: true,
    });
}
</script>

<template>
    <BalanceSection :title="t('Balance history')" :is-admin="isAdmin">
        <template #actions>
            <Button as-child variant="outline"
                ><Link :href="back">{{ t('Balances') }}</Link></Button
            >
        </template>

        <section class="grid gap-3 rounded-xl border bg-card p-4 sm:p-5">
            <div>
                <h2 class="font-semibold">{{ balance.pool_name }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ balance.employee_name }} · {{ balance.year }} ·
                    {{ t(unitLabels[balance.unit]) }}
                </p>
            </div>
            <dl
                class="grid grid-cols-2 gap-3 text-sm"
                :class="
                    balance.opening_hundredths
                        ? 'sm:grid-cols-5'
                        : 'sm:grid-cols-4'
                "
            >
                <div v-if="balance.opening_hundredths">
                    <dt class="text-muted-foreground">
                        {{ t('Opening balance') }}
                    </dt>
                    <dd class="tabular-nums">
                        {{ formatAmount(balance.opening_hundredths) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('Balance entries') }}
                    </dt>
                    <dd class="tabular-nums">
                        {{ formatAmount(balance.movements_hundredths) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">{{ t('Reserved') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatAmount(balance.reserved_hundredths) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">{{ t('Used') }}</dt>
                    <dd class="tabular-nums">
                        {{ formatAmount(balance.used_hundredths) }}
                    </dd>
                </div>
                <div>
                    <dt class="font-medium">{{ t('Available') }}</dt>
                    <dd class="font-semibold tabular-nums">
                        {{ formatAmount(balance.available_hundredths) }}
                    </dd>
                </div>
            </dl>
        </section>

        <form
            v-if="isAdmin"
            class="grid max-w-3xl gap-4 rounded-xl border bg-card p-4 sm:p-5"
            @submit.prevent="save"
        >
            <h2 class="font-semibold">{{ t('Adjust balance') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <AdminField
                    id="adjustment-direction"
                    :label="t('Adjustment direction')"
                    :error="form.errors.direction"
                    v-slot="{ errorId }"
                >
                    <AdminSelect
                        id="adjustment-direction"
                        v-model="form.direction"
                        :aria-describedby="errorId"
                    >
                        <option value="increase">{{ t('Increase') }}</option>
                        <option value="decrease">{{ t('Decrease') }}</option>
                    </AdminSelect>
                </AdminField>
                <AdminField
                    id="adjustment-amount"
                    :label="t('Amount')"
                    :error="form.errors.amount"
                    v-slot="{ errorId }"
                >
                    <Input
                        id="adjustment-amount"
                        v-model="form.amount"
                        inputmode="decimal"
                        maxlength="9"
                        required
                        :aria-describedby="errorId"
                    />
                </AdminField>
            </div>
            <AdminField
                id="adjustment-reason"
                :label="t('Reason')"
                :error="form.errors.reason"
                v-slot="{ errorId }"
            >
                <Input
                    id="adjustment-reason"
                    v-model="form.reason"
                    maxlength="255"
                    required
                    :aria-describedby="errorId"
                />
            </AdminField>
            <InputError :message="form.errors.operation_id" />
            <Button type="submit" class="w-fit" :disabled="form.processing">{{
                t('Save adjustment')
            }}</Button>
        </form>

        <div
            v-if="history.data.length"
            class="overflow-x-auto rounded-xl border bg-card"
        >
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th scope="col" class="p-3">{{ t('Date') }}</th>
                        <th scope="col" class="p-3">{{ t('Entry') }}</th>
                        <th scope="col" class="p-3">{{ t('Change') }}</th>
                        <th scope="col" class="p-3">{{ t('Details') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="event in history.data"
                        :key="event.kind + '-' + event.id"
                        class="border-t"
                    >
                        <td class="p-3 whitespace-nowrap">
                            <time :datetime="event.occurred_at">{{
                                dateTime.format(new Date(event.occurred_at))
                            }}</time>
                        </td>
                        <th scope="row" class="p-3 font-medium">
                            {{ t(balanceEventLabels[event.kind]) }}
                        </th>
                        <td class="p-3 tabular-nums">
                            {{ event.amount_hundredths > 0 ? '+' : ''
                            }}{{ formatAmount(event.amount_hundredths) }}
                        </td>
                        <td class="p-3">
                            <p
                                v-if="event.effective_on"
                                class="text-muted-foreground"
                            >
                                {{ t('Effective date') }} ·
                                {{ formatDate(event.effective_on) }}
                            </p>
                            <p v-if="event.actor">{{ event.actor }}</p>
                            <p v-if="event.reason" class="wrap-anywhere">
                                {{ event.reason }}
                            </p>
                            <Link
                                v-if="event.request_id !== null && !isAdmin"
                                :href="show(event.request_id)"
                                class="underline underline-offset-4"
                                >{{ t('View request') }}</Link
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-else
            class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
        >
            {{ t('No balance entries yet.') }}
        </p>
        <AdminPagination :pages="history" :label="t('Balance history pages')" />
    </BalanceSection>
</template>
