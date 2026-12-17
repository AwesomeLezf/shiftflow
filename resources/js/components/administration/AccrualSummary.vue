<script setup lang="ts">
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { unitLabels } from '@/types/leave';
import { frequencyLabels } from '@/types/policies';
import type { AccrualCalculation } from '@/types/policies';

defineProps<{ calculation: AccrualCalculation; recorded: boolean }>();
const { t } = useLocale();
const { formatDate, formatAmount } = useLeaveFormat();
</script>

<template>
    <section
        class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5"
        aria-live="polite"
    >
        <header class="grid gap-1">
            <h2 class="font-semibold">
                {{ t(recorded ? 'Recorded calculation' : 'Accrual result') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ calculation.result.policy_name }} · {{ t('Effective from') }}
                {{ formatDate(calculation.result.effective_from) }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ calculation.result.pool_name }} ·
                {{ t(unitLabels[calculation.result.unit]) }} ·
                {{ t(frequencyLabels[calculation.result.frequency]) }} ·
                {{ formatDate(calculation.inputs.as_of) }}
            </p>
        </header>

        <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
            <div>
                <dt class="text-muted-foreground">
                    {{ t('Annual allowance') }}
                </dt>
                <dd class="font-medium tabular-nums">
                    {{
                        formatAmount(
                            calculation.result.annual_allowance_hundredths,
                        )
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">
                    {{ t('Calculated entitlement') }}
                </dt>
                <dd class="font-medium tabular-nums">
                    {{
                        formatAmount(calculation.result.entitlement_hundredths)
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">
                    {{ t('Accrued by preview date') }}
                </dt>
                <dd class="font-medium tabular-nums">
                    {{ formatAmount(calculation.result.accrued_hundredths) }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">
                    {{ t('Prior-year available balance') }}
                </dt>
                <dd class="font-medium tabular-nums">
                    {{
                        formatAmount(
                            calculation.inputs.previous_available_hundredths,
                        )
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">{{ t('Carryover') }}</dt>
                <dd class="font-medium tabular-nums">
                    {{ formatAmount(calculation.result.carryover_hundredths) }}
                </dd>
                <dd class="text-muted-foreground">
                    {{ t('Carryover limit') }} ·
                    {{
                        formatAmount(
                            calculation.result.carryover_limit_hundredths,
                        )
                    }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">
                    {{ t('Accrued plus carryover') }}
                </dt>
                <dd class="font-medium tabular-nums">
                    {{ formatAmount(calculation.result.total_hundredths) }}
                </dd>
            </div>
        </dl>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <caption class="mb-2 text-left font-medium">
                    {{ t('Grant schedule') }}
                </caption>
                <thead class="bg-muted/50">
                    <tr>
                        <th scope="col" class="p-2">{{ t('Date') }}</th>
                        <th scope="col" class="p-2">{{ t('Amount') }}</th>
                        <th scope="col" class="p-2">{{ t('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="grant in calculation.result.grants"
                        :key="grant.date"
                        class="border-t"
                    >
                        <td class="p-2">
                            <time :datetime="grant.date">{{
                                formatDate(grant.date)
                            }}</time>
                        </td>
                        <td class="p-2 tabular-nums">
                            {{ formatAmount(grant.amount_hundredths) }}
                        </td>
                        <td class="p-2">
                            {{
                                t(
                                    grant.due
                                        ? 'Due by preview date'
                                        : 'Scheduled',
                                )
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
