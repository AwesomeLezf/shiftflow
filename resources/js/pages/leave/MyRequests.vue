<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import RequestList from '@/components/leave/RequestList.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { create } from '@/routes/leave-requests';
import type { LeaveRequestListItem, Paginated } from '@/types/leave';

defineProps<{ requests: Paginated<LeaveRequestListItem> }>();
const { t } = useLocale();
</script>

<template>
    <Head :title="t('My requests')" />
    <section class="grid max-w-5xl gap-5 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ t('My requests') }}</h1>
            <Button as-child
                ><Link :href="create()">{{ t('New request') }}</Link></Button
            >
        </header>
        <RequestList
            :requests="requests"
            :empty-message="t('You have no leave requests yet.')"
        />
    </section>
</template>
