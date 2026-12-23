<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    BriefcaseBusiness,
    CalendarDays,
    CalendarPlus,
    CalendarRange,
    Gauge,
    ListTodo,
    ListChecks,
    Network,
    Settings2,
    SlidersHorizontal,
    Users,
    Wallet,
    Workflow,
} from '@lucide/vue';
import NavMain from '@/components/NavMain.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useLocale } from '@/composables/useLocale';
import { setupGuide, workspace } from '@/routes/administration';
import { index as workflows } from '@/routes/administration/approval-workflows';
import { index as balances } from '@/routes/administration/balances';
import { index as catalog } from '@/routes/administration/catalog';
import { index as employees } from '@/routes/administration/employees';
import { index as holidays } from '@/routes/administration/holiday-calendars';
import { index as hrFields } from '@/routes/administration/hr-fields';
import { index as policies } from '@/routes/administration/leave-policies';
import { index as rules } from '@/routes/administration/leave-request-rules';
import { index as leaveTypes } from '@/routes/administration/leave-types';
import { show as settings } from '@/routes/administration/settings';
import { index as teams } from '@/routes/administration/teams';
import { show as calendar } from '@/routes/administration/working-calendar';

const { t } = useLocale();
const page = usePage();
const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <NavMain
        label="Overview and operations"
        :match-children="true"
        :items="[
            ...(page.props.auth.showSetupGuide
                ? [
                      {
                          title: t('Setup guide'),
                          href: setupGuide(),
                          icon: ListTodo,
                      },
                  ]
                : []),
            {
                title: t('People overview'),
                href: workspace(),
                icon: Gauge,
                isActive: isCurrentUrl(workspace()),
            },
            { title: t('Employees'), href: employees(), icon: Users },
            { title: t('Balances'), href: balances(), icon: Wallet },
        ]"
    />
    <NavMain
        :label="t('Organization')"
        :match-children="true"
        :items="[
            { title: t('Teams'), href: teams(), icon: Network },
            {
                title: t('Positions'),
                href: catalog('positions'),
                icon: BriefcaseBusiness,
            },
            { title: t('HR fields'), href: hrFields(), icon: ListChecks },
            {
                title: t('Organization settings'),
                href: settings(),
                icon: Settings2,
            },
        ]"
    />
    <NavMain
        :label="t('Leave setup')"
        :match-children="true"
        :items="[
            { title: t('Leave types'), href: leaveTypes(), icon: CalendarDays },
            {
                title: t('Leave policies'),
                href: policies(),
                icon: SlidersHorizontal,
            },
            { title: t('Request rules'), href: rules(), icon: ListChecks },
            {
                title: t('Approval workflows'),
                href: workflows(),
                icon: Workflow,
            },
            {
                title: t('Working calendar'),
                href: calendar(),
                icon: CalendarRange,
            },
            {
                title: t('Company holiday calendar'),
                href: holidays(),
                icon: CalendarPlus,
            },
        ]"
    />
</template>
