<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Check } from '@lucide/vue';
import { computed } from 'vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { index as approvals } from '@/routes/administration/approval-workflows';
import { index as balances } from '@/routes/administration/balances';
import { index as catalog } from '@/routes/administration/catalog';
import {
    create as employeeCreate,
    index as employees,
} from '@/routes/administration/employees';
import { index as holidayCalendars } from '@/routes/administration/holiday-calendars';
import { index as hrFields } from '@/routes/administration/hr-fields';
import { index as leavePolicies } from '@/routes/administration/leave-policies';
import { index as leaveTypes } from '@/routes/administration/leave-types';
import { index as openingBalances } from '@/routes/administration/opening-balances';
import { index as requestRules } from '@/routes/administration/leave-request-rules';
import { show as settings } from '@/routes/administration/settings';
import {
    create as teamCreate,
    index as teams,
} from '@/routes/administration/teams';
import { show as workingCalendar } from '@/routes/administration/working-calendar';

type Step =
    | 'team'
    | 'people'
    | 'assignments'
    | 'holidays'
    | 'leaveType'
    | 'approvals'
    | 'balances'
    | 'trial';

const props = defineProps<{
    progress: Record<Step, boolean>;
    balanceRequired: boolean;
    year: number;
    localMail: boolean;
}>();
const { t } = useLocale();

const basics = [
    { label: 'Organization settings', href: settings() },
    { label: 'Working calendar', href: workingCalendar() },
    { label: 'Positions', href: catalog('positions') },
    { label: 'Locations', href: catalog('locations') },
    { label: 'Contract types', href: catalog('contract-types') },
];

const steps = computed(() => [
    {
        key: 'team',
        title: 'Create a team',
        instructions:
            'Enter a name such as Product, leave Members and Team managers empty, and click Create team.',
        action: 'Add team',
        href: teamCreate(),
        done: props.progress.team,
    },
    {
        key: 'people',
        title: 'Add an employee and a team manager',
        instructions:
            'Enter a name and a work email for the first person, select Employee and the team, then create the account. Return to Employees and add a second person with the Team manager role. Use a different email and keep both accounts active.',
        action: 'Add employee',
        href: employeeCreate(),
        done: props.progress.people,
    },
    {
        key: 'assignments',
        title: 'Assign the team manager',
        instructions:
            'Open the team, confirm the employee is selected under Members, and select the manager under Team managers. Save the team.',
        action: 'Open teams',
        href: teams(),
        done: props.progress.assignments,
    },
    {
        key: 'holidays',
        title: 'Set up public holidays',
        instructions:
            'Create a holiday calendar, choose a year, preview and confirm the Polish holiday import, or add dates manually. Assign the calendar to the employee or their location.',
        action: 'Holiday calendars',
        href: holidayCalendars(),
        done: props.progress.holidays,
        optional: true,
    },
    {
        key: 'leaveType',
        title: 'Create a leave type',
        instructions:
            'Enter a name such as Annual leave. Select Days and Own balance for annual leave, then save.',
        action: 'Leave types',
        href: leaveTypes(),
        done: props.progress.leaveType,
    },
    {
        key: 'approvals',
        title: 'Set the approver',
        instructions:
            'Select the leave type you created, choose the team manager as the default approver, and save. You can add a workflow with several stages later.',
        action: 'Approval workflows',
        href: approvals(),
        done: props.progress.approvals,
    },
    {
        key: 'balances',
        title: 'Give the employee an opening balance',
        instructions:
            'Choose the employee, select the leave type with its own balance, and enter 20 days and a reason such as Initial allowance. Use the same year as the first request.',
        action: 'Opening balances',
        href: openingBalances({ query: { year: props.year } }),
        done: props.progress.balances,
        optional: props.progress.leaveType && !props.balanceRequired,
    },
    {
        key: 'trial',
        title: 'Submit and review a first request',
        instructions:
            'Sign in as the employee. Under Request time off, pick a future working day, preview the deduction, and submit. Sign in as the manager, open Approvals, and make a decision. Check the result in My requests as the employee.',
        action: 'Open employees',
        href: employees(),
        done: props.progress.trial,
    },
]);

const required = computed(() => steps.value.filter((step) => !step.optional));
const next = computed(() => required.value.find((step) => !step.done)?.key);
const doneCount = computed(
    () => required.value.filter((step) => step.done).length,
);

const extensions = [
    {
        label: 'Leave policies',
        description: 'Set how leave is earned and carried forward.',
        href: leavePolicies(),
    },
    {
        label: 'Request rules',
        description: 'Add warnings or limits for requests.',
        href: requestRules(),
    },
    {
        label: 'HR fields',
        description: 'Add profile fields and set who can view or edit them.',
        href: hrFields(),
    },
    {
        label: 'Balances',
        description: 'Review balance history and make manual adjustments.',
        href: balances(),
    },
];
</script>

<template>
    <AdminSection
        :title="t('Setup guide')"
        :description="
            t('Return here after each step to see what to set up next.')
        "
    >
        <details class="rounded-xl border bg-card p-4 sm:p-5">
            <summary
                class="cursor-pointer rounded-sm font-semibold focus-visible:outline-ring"
            >
                {{ t('Before you start') }}
            </summary>
            <p class="mt-2 text-sm text-muted-foreground">
                {{
                    t(
                        'Check the organization name, time zone and working week. If you want to assign positions, locations or contract types, create them before adding employees.',
                    )
                }}
            </p>
            <div class="mt-3 flex flex-wrap gap-2">
                <Button
                    v-for="item in basics"
                    :key="item.label"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link :href="item.href">{{ t(item.label) }}</Link>
                </Button>
            </div>
        </details>

        <section class="grid gap-3" aria-labelledby="setup-checklist">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="setup-checklist" class="text-lg font-semibold">
                    {{ t('Setup checklist') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(':done of :total required steps complete')
                            .replace(':done', String(doneCount))
                            .replace(':total', String(required.length))
                    }}
                </p>
            </div>

            <ol class="grid gap-2.5">
                <li
                    v-for="(step, index) in steps"
                    :key="step.key"
                    class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-3 rounded-xl border bg-card p-4 sm:gap-4 sm:p-5"
                    :class="
                        step.key === next
                            ? 'border-primary/40 ring-1 ring-primary/15'
                            : ''
                    "
                >
                    <span
                        class="flex size-8 items-center justify-center rounded-full bg-muted text-sm font-semibold text-muted-foreground"
                        :class="
                            step.done ? 'bg-accent text-accent-foreground' : ''
                        "
                        aria-hidden="true"
                    >
                        <Check v-if="step.done" class="size-4" />
                        <template v-else>{{ index + 1 }}</template>
                    </span>
                    <div
                        class="grid min-w-0 items-start gap-3 sm:grid-cols-[minmax(0,1fr)_auto]"
                    >
                        <div class="grid gap-1">
                            <div
                                class="flex flex-wrap items-center gap-x-2 gap-y-1"
                            >
                                <h3 class="font-semibold">
                                    {{ t(step.title) }}
                                </h3>
                                <Badge v-if="step.done" variant="secondary">{{
                                    t('Done')
                                }}</Badge>
                                <Badge
                                    v-else-if="step.optional"
                                    variant="outline"
                                    >{{ t('Optional') }}</Badge
                                >
                                <Badge v-else-if="step.key === next">{{
                                    t('Next step')
                                }}</Badge>
                            </div>
                            <p
                                class="text-sm leading-relaxed text-muted-foreground"
                            >
                                {{ t(step.instructions) }}
                            </p>
                            <details
                                v-if="step.key === 'people'"
                                class="mt-1 text-sm"
                            >
                                <summary
                                    class="w-fit cursor-pointer rounded-sm font-medium text-primary focus-visible:outline-ring"
                                >
                                    {{ t('How new employees sign in') }}
                                </summary>
                                <p class="mt-2 text-muted-foreground">
                                    {{
                                        t(
                                            'Each person uses Forgot your password? on the sign-in page to set their first password, then signs in and verifies their email address. Use another browser profile to keep your administrator session open.',
                                        )
                                    }}
                                </p>
                                <p
                                    v-if="localMail"
                                    class="mt-2 text-muted-foreground"
                                >
                                    {{
                                        t(
                                            'In this local Docker setup, password and verification links are written to the Laravel log.',
                                        )
                                    }}
                                    <code
                                        class="mt-1 block w-fit max-w-full rounded bg-muted p-2 text-xs break-all"
                                        >docker compose exec app tail -n 150
                                        storage/logs/laravel.log</code
                                    >
                                </p>
                            </details>
                            <p
                                v-if="
                                    step.key === 'balances' &&
                                    step.optional &&
                                    !step.done
                                "
                                class="text-sm text-muted-foreground"
                            >
                                {{
                                    t(
                                        'You can skip this step when all leave types have no limit.',
                                    )
                                }}
                            </p>
                        </div>
                        <Button
                            :variant="step.key === next ? 'default' : 'outline'"
                            class="w-fit max-w-full"
                            as-child
                        >
                            <Link :href="step.href">
                                {{ t(step.action) }}
                                <ArrowRight
                                    v-if="step.key === next"
                                    aria-hidden="true"
                                />
                            </Link>
                        </Button>
                    </div>
                </li>
            </ol>
        </section>

        <details class="rounded-xl border bg-card p-4 sm:p-5">
            <summary
                class="cursor-pointer rounded-sm font-semibold focus-visible:outline-ring"
            >
                {{ t('Configure additional features') }}
            </summary>
            <ul class="mt-3 grid gap-2 text-sm">
                <li
                    v-for="item in extensions"
                    :key="item.label"
                    class="flex flex-wrap items-baseline gap-x-3 gap-y-0.5"
                >
                    <Link
                        :href="item.href"
                        class="font-medium text-primary underline-offset-4 hover:underline"
                        >{{ t(item.label) }}</Link
                    >
                    <span class="text-muted-foreground">{{
                        t(item.description)
                    }}</span>
                </li>
            </ul>
        </details>
    </AdminSection>
</template>
