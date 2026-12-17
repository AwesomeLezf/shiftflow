<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminPagination from '@/components/administration/AdminPagination.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { index } from '@/routes/administration/opening-balances';
import { unitLabels } from '@/types/leave';
import type { LeaveBalance, Paginated } from '@/types/leave';

const props = defineProps<{
    balance: LeaveBalance;
    timezone: string;
    history: Paginated<{
        id: number;
        actor: { name: string } | null;
        previous_hundredths: number | null;
        amount_hundredths: number;
        reason: string;
        created_at: string;
    }>;
}>();
const { locale, t } = useLocale();
const number = computed(
    () => new Intl.NumberFormat(locale.value, { maximumFractionDigits: 2 }),
);
const date = computed(
    () =>
        new Intl.DateTimeFormat(locale.value, {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: props.timezone,
        }),
);
</script>

<template>
    <AdminSection
        :title="t('Opening balance history')"
        section="leave"
        leave-section="balances"
    >
        <template #actions>
            <Button as-child variant="outline"
                ><Link :href="index({ query: { year: balance.year } })">{{
                    t('Back to opening balances')
                }}</Link></Button
            >
        </template>

        <div class="rounded-xl border bg-card p-4">
            <h2 class="font-semibold">{{ balance.employee.user.name }}</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{ balance.leave_type.name }} · {{ balance.year }}
            </p>
            <p class="mt-3 text-lg font-semibold tabular-nums">
                {{ number.format(balance.amount_hundredths / 100) }} ·
                {{ t(unitLabels[balance.leave_type.unit]) }}
            </p>
        </div>

        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th scope="col" class="p-3">{{ t('Date') }}</th>
                        <th scope="col" class="p-3">{{ t('Changed by') }}</th>
                        <th scope="col" class="p-3">
                            {{ t('Previous amount') }}
                        </th>
                        <th scope="col" class="p-3">{{ t('New amount') }}</th>
                        <th scope="col" class="p-3">{{ t('Reason') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="change in history.data"
                        :key="change.id"
                        class="border-t"
                    >
                        <td class="p-3 whitespace-nowrap">
                            <time :datetime="change.created_at">{{
                                date.format(new Date(change.created_at))
                            }}</time>
                        </td>
                        <td class="p-3">{{ change.actor?.name ?? '—' }}</td>
                        <td class="p-3 tabular-nums">
                            {{
                                change.previous_hundredths === null
                                    ? '—'
                                    : number.format(
                                          change.previous_hundredths / 100,
                                      )
                            }}
                        </td>
                        <td class="p-3 tabular-nums">
                            {{ number.format(change.amount_hundredths / 100) }}
                        </td>
                        <td class="p-3 wrap-anywhere">{{ change.reason }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <AdminPagination :pages="history" :label="t('Balance history pages')" />
    </AdminSection>
</template>
