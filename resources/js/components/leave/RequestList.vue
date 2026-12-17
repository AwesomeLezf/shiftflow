<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AdminPagination from '@/components/administration/AdminPagination.vue';
import { Badge } from '@/components/ui/badge';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { show } from '@/routes/leave-requests';
import { requestStatusLabels, unitLabels } from '@/types/leave';
import type { LeaveRequestListItem, Paginated } from '@/types/leave';

defineProps<{
    requests: Paginated<LeaveRequestListItem>;
    emptyMessage: string;
    showEmployee?: boolean;
}>();
const { t } = useLocale();
const { formatDate, formatAmount } = useLeaveFormat();
</script>

<template>
    <div
        v-if="requests.data.length"
        class="overflow-x-auto rounded-xl border bg-card"
    >
        <table class="w-full text-left text-sm">
            <thead class="bg-muted/50">
                <tr>
                    <th v-if="showEmployee" scope="col" class="p-3">
                        {{ t('Employee') }}
                    </th>
                    <th scope="col" class="p-3">{{ t('Leave type') }}</th>
                    <th scope="col" class="p-3">{{ t('Dates') }}</th>
                    <th scope="col" class="p-3">{{ t('Amount') }}</th>
                    <th scope="col" class="p-3">{{ t('Status') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="request in requests.data"
                    :key="request.id"
                    class="border-t"
                >
                    <td v-if="showEmployee" class="p-3">
                        {{ request.employee?.user.name }}
                    </td>
                    <td class="p-3">
                        <Link
                            :href="show(request.id)"
                            class="font-medium underline underline-offset-4"
                            >{{ request.leave_type.name }}</Link
                        >
                    </td>
                    <td class="p-3 whitespace-nowrap">
                        <time :datetime="request.starts_on">{{
                            formatDate(request.starts_on)
                        }}</time>
                        <template v-if="request.starts_on !== request.ends_on">
                            –
                            <time :datetime="request.ends_on">{{
                                formatDate(request.ends_on)
                            }}</time>
                        </template>
                    </td>
                    <td class="p-3 tabular-nums">
                        {{ formatAmount(request.amount_hundredths) }} ·
                        {{ t(unitLabels[request.unit]) }}
                    </td>
                    <td class="p-3">
                        <Badge variant="secondary">{{
                            t(requestStatusLabels[request.status])
                        }}</Badge>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <p
        v-else
        class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
    >
        {{ emptyMessage }}
    </p>
    <AdminPagination :pages="requests" :label="t('Request list pages')" />
</template>
