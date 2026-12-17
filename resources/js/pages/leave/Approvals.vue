<script setup lang="ts">
import { Head, usePoll } from '@inertiajs/vue3';
import RequestList from '@/components/leave/RequestList.vue';
import { useLocale } from '@/composables/useLocale';
import type { LeaveRequestListItem, Paginated } from '@/types/leave';

defineProps<{ requests: Paginated<LeaveRequestListItem> }>();
const { t } = useLocale();
usePoll(15000, { only: ['requests', 'unreadNotifications'] });
</script>

<template>
    <Head :title="t('Approvals')" />
    <section class="grid max-w-5xl gap-5 p-4 sm:p-6">
        <h1 class="text-2xl font-semibold">{{ t('Approvals') }}</h1>
        <RequestList
            :requests="requests"
            :empty-message="t('No requests are awaiting your decision.')"
            show-employee
        />
    </section>
</template>
