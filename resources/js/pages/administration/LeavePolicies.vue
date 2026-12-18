<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AdminPagination from '@/components/administration/AdminPagination.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import { Button } from '@/components/ui/button';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { create, show } from '@/routes/administration/leave-policies';
import { show as preview } from '@/routes/administration/leave-policies/preview';
import { unitLabels } from '@/types/leave';
import type { Paginated } from '@/types/leave';
import { frequencyLabels } from '@/types/policies';
import type { LeavePolicy } from '@/types/policies';

defineProps<{ policies: Paginated<LeavePolicy> }>();
const { t } = useLocale();
const { formatDate, formatAmount } = useLeaveFormat();
</script>

<template>
    <AdminSection
        :title="t('Leave policies')"
        :description="t('Set how time off is earned and carried forward.')"
    >
        <template #actions>
            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline"
                    ><Link :href="preview()">{{
                        t('Accrual preview')
                    }}</Link></Button
                >
                <Button as-child
                    ><Link :href="create()">{{ t('Add policy') }}</Link></Button
                >
            </div>
        </template>

        <div
            v-if="policies.data.length"
            class="overflow-x-auto rounded-xl border bg-card"
        >
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th scope="col" class="p-3">{{ t('Policy') }}</th>
                        <th scope="col" class="p-3">{{ t('Balance pool') }}</th>
                        <th scope="col" class="p-3">
                            {{ t('Latest version') }}
                        </th>
                        <th scope="col" class="p-3">
                            {{ t('Annual allowance') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="policy in policies.data"
                        :key="policy.id"
                        class="border-t"
                    >
                        <td class="p-3">
                            <Link
                                :href="show(policy.id)"
                                class="font-medium underline underline-offset-4"
                                >{{ policy.name }}</Link
                            >
                        </td>
                        <td class="p-3">{{ policy.leave_type.name }}</td>
                        <td class="p-3">
                            <template v-if="policy.latest_version">
                                {{
                                    formatDate(
                                        policy.latest_version.effective_from,
                                    )
                                }}
                                ·
                                {{
                                    t(
                                        frequencyLabels[
                                            policy.latest_version.frequency
                                        ],
                                    )
                                }}
                            </template>
                        </td>
                        <td class="p-3">
                            <template v-if="policy.latest_version">
                                {{
                                    formatAmount(
                                        policy.latest_version.annual_hundredths,
                                    )
                                }}
                                · {{ t(unitLabels[policy.leave_type.unit]) }}
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-else
            class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
        >
            {{ t('No leave policies yet.') }}
        </p>
        <AdminPagination :pages="policies" :label="t('Leave policy pages')" />
    </AdminSection>
</template>
