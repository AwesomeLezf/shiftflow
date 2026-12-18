<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useLocale } from '@/composables/useLocale';
import { index as pooledBalances } from '@/routes/administration/balances';
import { index as workflows } from '@/routes/administration/approval-workflows';
import { index as hrFields } from '@/routes/administration/hr-fields';
import { index as holidays } from '@/routes/administration/holiday-calendars';
import { index as requestRules } from '@/routes/administration/leave-request-rules';
import { index as policies } from '@/routes/administration/leave-policies';
import { index as leaveTypes } from '@/routes/administration/leave-types';
import { index as balances } from '@/routes/administration/opening-balances';
import { show as calendar } from '@/routes/administration/working-calendar';
import { index as catalog } from '@/routes/administration/catalog';
import { index as employees } from '@/routes/administration/employees';
import { show as settings } from '@/routes/administration/settings';
import { index as teams } from '@/routes/administration/teams';

const props = defineProps<{
    title: string;
    section: 'employees' | 'teams' | 'positions' | 'settings' | 'leave' | 'hr';
    leaveSection?:
        | 'types'
        | 'balances'
        | 'opening'
        | 'workflows'
        | 'calendar'
        | 'policies'
        | 'holidays'
        | 'rules';
}>();
const { t } = useLocale();
const tabs = [
    { key: 'employees', label: 'Employees', href: employees() },
    { key: 'teams', label: 'Teams', href: teams() },
    { key: 'positions', label: 'Positions', href: catalog('positions') },
    { key: 'hr', label: 'HR fields', href: hrFields() },
    { key: 'settings', label: 'Organization settings', href: settings() },
    { key: 'leave', label: 'Leave setup', href: leaveTypes() },
];

const leaveTabs = [
    { key: 'types', label: 'Leave types', href: leaveTypes() },
    { key: 'balances', label: 'Balances', href: pooledBalances() },
    { key: 'opening', label: 'Opening balances', href: balances() },
    { key: 'workflows', label: 'Approval workflows', href: workflows() },
    { key: 'calendar', label: 'Working calendar', href: calendar() },
    { key: 'holidays', label: 'Holiday calendars', href: holidays() },
    { key: 'rules', label: 'Request rules', href: requestRules() },
    { key: 'policies', label: 'Leave policies', href: policies() },
];
</script>

<template>
    <Head :title="props.title" />
    <section class="mx-auto grid w-full max-w-6xl gap-6 p-4 sm:p-6">
        <nav
            :aria-label="t('Administration')"
            class="flex flex-wrap gap-1 border-b pb-2"
        >
            <Link
                v-for="tab in tabs"
                :key="tab.key"
                :href="tab.href"
                :aria-current="tab.key === section ? 'true' : undefined"
                class="rounded-md px-3 py-2 text-sm font-medium hover:bg-accent"
                :class="
                    tab.key === section
                        ? 'bg-accent text-accent-foreground'
                        : 'text-muted-foreground'
                "
            >
                {{ t(tab.label) }}
            </Link>
        </nav>

        <nav
            v-if="section === 'leave'"
            :aria-label="t('Leave setup')"
            class="flex flex-wrap gap-2"
        >
            <Link
                v-for="tab in leaveTabs"
                :key="tab.key"
                :href="tab.href"
                :aria-current="tab.key === leaveSection ? 'true' : undefined"
                class="rounded-md border px-3 py-2 text-sm font-medium hover:bg-accent"
                :class="
                    tab.key === leaveSection
                        ? 'bg-accent text-accent-foreground'
                        : 'text-muted-foreground'
                "
            >
                {{ t(tab.label) }}
            </Link>
        </nav>

        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ title }}</h1>
            <slot name="actions" />
        </header>

        <slot />
    </section>
</template>
