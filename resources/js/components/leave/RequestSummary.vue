<script setup lang="ts">
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';
import { unitLabels } from '@/types/leave';
import type { LeaveRequestSummary } from '@/types/leave';

defineProps<{ summary: LeaveRequestSummary }>();
const { locale, t } = useLocale();
const number = computed(
    () => new Intl.NumberFormat(locale.value, { maximumFractionDigits: 2 }),
);
</script>

<template>
    <section
        class="grid gap-3 rounded-xl border bg-card p-4 sm:p-5"
        aria-live="polite"
    >
        <h2 class="font-semibold">{{ t('Request summary') }}</h2>
        <div
            v-if="summary.warnings.length"
            class="grid gap-2 rounded-lg border border-amber-500/60 bg-amber-500/10 p-3"
        >
            <h3 class="text-sm font-semibold">{{ t('Request warnings') }}</h3>
            <ul class="list-disc space-y-1 pl-5 text-sm">
                <li v-for="warning in summary.warnings" :key="warning">
                    {{ warning }}
                </li>
            </ul>
        </div>
        <dl class="grid grid-cols-2 gap-3 text-sm">
            <div>
                <dt class="text-muted-foreground">{{ t('Working days') }}</dt>
                <dd class="font-medium tabular-nums">
                    {{ number.format(summary.working_days) }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">
                    {{ t('Requested amount') }}
                </dt>
                <dd class="font-medium tabular-nums">
                    {{ number.format(summary.amount_hundredths / 100) }} ·
                    {{ t(unitLabels[summary.unit]) }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">{{ t('Balance pool') }}</dt>
                <dd class="font-medium">
                    {{ summary.pool_name ?? t('No limit') }}
                </dd>
            </div>
            <div>
                <dt class="text-muted-foreground">{{ t('Approver') }}</dt>
                <dd class="font-medium">{{ summary.approver_name }}</dd>
                <dd
                    v-if="summary.approval_steps > 1"
                    class="text-muted-foreground"
                >
                    {{ t('Approval steps') }} · {{ summary.approval_steps }}
                </dd>
            </div>
        </dl>

        <div v-if="summary.pool_name !== null" class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th scope="col" class="p-2">{{ t('Balance year') }}</th>
                        <th scope="col" class="p-2">{{ t('Available') }}</th>
                        <th scope="col" class="p-2">{{ t('To reserve') }}</th>
                        <th scope="col" class="p-2">{{ t('Remaining') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="period in summary.periods"
                        :key="period.year"
                        class="border-t tabular-nums"
                    >
                        <th scope="row" class="p-2 font-medium">
                            {{ period.year }}
                        </th>
                        <td class="p-2">
                            {{
                                number.format(
                                    (period.available_hundredths ?? 0) / 100,
                                )
                            }}
                        </td>
                        <td class="p-2">
                            {{ number.format(period.amount_hundredths / 100) }}
                        </td>
                        <td class="p-2">
                            {{
                                number.format(
                                    (period.remaining_hundredths ?? 0) / 100,
                                )
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
