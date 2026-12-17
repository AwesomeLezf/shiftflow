<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { index as balances } from '@/routes/balances';
import { create, index } from '@/routes/leave-requests';
import { unitLabels } from '@/types/leave';
import type { LeaveOverview } from '@/types/leave';

defineProps<{ overview: LeaveOverview }>();
const { locale, t } = useLocale();
const number = computed(
    () => new Intl.NumberFormat(locale.value, { maximumFractionDigits: 2 }),
);
</script>

<template>
    <section class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold">{{ t('Leave overview') }}</h2>
            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline"
                    ><Link :href="balances()">{{ t('Balances') }}</Link></Button
                >
                <Button as-child variant="outline"
                    ><Link :href="index()">{{ t('My requests') }}</Link></Button
                >
                <Button as-child
                    ><Link :href="create()">{{
                        t('New request')
                    }}</Link></Button
                >
            </div>
        </header>

        <p class="text-sm text-muted-foreground">
            {{ t('Pending requests') }} ·
            {{ number.format(overview.pending_count) }}
        </p>
        <div v-if="overview.balances.length" class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <caption class="mb-2 text-left text-muted-foreground">
                    {{ t('Available balances') }}
                    ·
                    {{ overview.year }}
                </caption>
                <thead class="bg-muted/50">
                    <tr>
                        <th scope="col" class="p-2">{{ t('Balance pool') }}</th>
                        <th scope="col" class="p-2">{{ t('Available') }}</th>
                        <th scope="col" class="p-2">{{ t('Reserved') }}</th>
                        <th scope="col" class="p-2">{{ t('Used') }}</th>
                        <th scope="col" class="p-2">{{ t('Unit') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="balance in overview.balances"
                        :key="balance.id"
                        class="border-t"
                    >
                        <th scope="row" class="p-2 font-medium">
                            {{ balance.name }}
                        </th>
                        <td class="p-2 tabular-nums">
                            {{
                                number.format(
                                    balance.available_hundredths / 100,
                                )
                            }}
                        </td>
                        <td class="p-2 tabular-nums">
                            {{
                                number.format(balance.reserved_hundredths / 100)
                            }}
                        </td>
                        <td class="p-2 tabular-nums">
                            {{ number.format(balance.used_hundredths / 100) }}
                        </td>
                        <td class="p-2">{{ t(unitLabels[balance.unit]) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-else class="text-sm text-muted-foreground">
            {{ t('No opening balances for this year.') }}
        </p>
    </section>
</template>
