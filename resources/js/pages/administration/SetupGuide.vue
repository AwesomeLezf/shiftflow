<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ArrowRight, Check } from '@lucide/vue';
import { computed } from 'vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { finishSetupGuide } from '@/routes/administration';
import { index as approvals } from '@/routes/administration/approval-workflows';
import { index as catalog } from '@/routes/administration/catalog';
import { create as employeeCreate } from '@/routes/administration/employees';
import { index as holidayCalendars } from '@/routes/administration/holiday-calendars';
import { index as leaveTypes } from '@/routes/administration/leave-types';
import { show as settings } from '@/routes/administration/settings';
import {
    create as teamCreate,
    index as teams,
} from '@/routes/administration/teams';

type Step =
    | 'team'
    | 'positions'
    | 'organizationSettings'
    | 'contractTypes'
    | 'people'
    | 'assignments'
    | 'holidays'
    | 'leaveType'
    | 'approvals';

const props = defineProps<{
    progress: Record<Step, boolean>;
    canFinish: boolean;
    localMail: boolean;
}>();
const { t } = useLocale();
const finishForm = useForm({});

function finish() {
    finishForm.post(finishSetupGuide().url);
}

const steps = computed(() => [
    {
        key: 'organizationSettings',
        title: 'Organization settings',
        instructions:
            'Confirm your organization name and default time zone, then save. Set up contract types below the form. Add a location if someone works outside the organization’s time zone.',
        action: 'Organization settings',
        href: settings(),
        done: props.progress.organizationSettings && props.progress.contractTypes,
    },
    {
        key: 'holidays',
        title: 'Set up public holidays',
        instructions:
            'Create the company holiday calendar. Enable recurring Polish public holidays, import an XML file, or add days off manually.',
        action: 'Company holiday calendar',
        href: holidayCalendars(),
        done: props.progress.holidays,
    },
    {
        key: 'leaveType',
        title: 'Create a leave type',
        instructions:
            'Create a leave type in days with its own balance. Enter the default annual allowance, such as 26 days, and save.',
        action: 'Leave types',
        href: leaveTypes(),
        done: props.progress.leaveType,
    },
    {
        key: 'positions',
        title: 'Create positions',
        instructions:
            'Add the positions you will choose in employee profiles, for example Specialist and Team Lead.',
        action: 'Positions',
        href: catalog('positions'),
        done: props.progress.positions,
        optional: true,
    },
    {
        key: 'team',
        title: 'Create a team',
        instructions:
            'Enter a name such as Product, leave Members and Team managers empty, and click Create team.',
        action: 'Add team',
        href: teamCreate(),
        done: props.progress.team,
        optional: true,
    },
    {
        key: 'people',
        title: 'Add an employee and a team manager',
        instructions:
            'Create one Employee and one Team manager with different email addresses. Set their contract type and hire date. Assign a position, location, or team if available.',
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
        optional: true,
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
]);

const required = computed(() => steps.value.filter((step) => !step.optional));
const nextIndex = computed(() =>
    steps.value.findIndex((step) => !step.optional && !step.done),
);
const next = computed(() => steps.value[nextIndex.value]?.key);
const checklist = computed(() =>
    steps.value.map((step, index) => ({
        ...step,
        locked: nextIndex.value >= 0 && index > nextIndex.value,
    })),
);
const doneCount = computed(
    () =>
        checklist.value.filter(
            (step) => !step.optional && !step.locked && step.done,
        ).length,
);
</script>

<template>
    <AdminSection
        :title="t('Setup guide')"
        :description="
            t('Return here after each step to see what to set up next.')
        "
    >
        <template #actions>
            <Button
                v-if="canFinish"
                type="button"
                :disabled="finishForm.processing"
                @click="finish"
            >
                {{ t('Finish setup') }}
            </Button>
        </template>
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
                    v-for="(step, index) in checklist"
                    :key="step.key"
                    :aria-current="step.key === next ? 'step' : undefined"
                    class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-3 rounded-xl border p-4 sm:gap-4 sm:p-5"
                    :class="{
                        'border-primary/40 ring-1 ring-primary/15': step.key === next,
                        'bg-muted/40 text-muted-foreground': step.locked,
                        'bg-card': !step.locked,
                    }"
                >
                    <span
                        class="flex size-8 items-center justify-center rounded-full bg-muted text-sm font-semibold text-muted-foreground"
                        :class="
                            step.done && !step.locked
                                ? 'bg-accent text-accent-foreground'
                                : ''
                        "
                        aria-hidden="true"
                    >
                        <Check v-if="step.done && !step.locked" class="size-4" />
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
                                <Badge v-if="step.locked" variant="outline">{{
                                    t('Locked')
                                }}</Badge>
                                <Badge v-else-if="step.done" variant="secondary">
                                    {{ t('Done') }}
                                </Badge>
                                <Badge v-else-if="step.key === next">{{
                                    t('Next step')
                                }}</Badge>
                                <Badge
                                    v-if="
                                        step.optional &&
                                        (step.locked || !step.done)
                                    "
                                    variant="outline"
                                    >{{ t('Optional') }}</Badge
                                >
                            </div>
                            <p
                                class="text-sm leading-relaxed text-muted-foreground"
                            >
                                {{ t(step.instructions) }}
                            </p>
                            <details
                                v-if="step.key === 'people' && !step.locked"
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
                        </div>
                        <Button
                            v-if="step.locked"
                            type="button"
                            variant="outline"
                            class="w-fit max-w-full"
                            disabled
                        >
                            {{ t(step.action) }}
                        </Button>
                        <Button
                            v-else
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
    </AdminSection>
</template>
