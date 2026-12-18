<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import LeaveOverviewCard from '@/components/leave/LeaveOverview.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { show as hrProfile } from '@/routes/hr-profile';
import { show as requestDetails } from '@/routes/leave-requests';
import { index as approvals } from '@/routes/approvals';
import { index as catalog } from '@/routes/administration/catalog';
import { index as leaveTypes } from '@/routes/administration/leave-types';
import { index as employees } from '@/routes/administration/employees';
import { show as settings } from '@/routes/administration/settings';
import { index as teams } from '@/routes/administration/teams';
import { show as teamCalendar } from '@/routes/team-calendar';
import type { EmployeeProfile, EmployeeRole, Workspace } from '@/types';
import type { LeaveOverview } from '@/types/leave';

const page = usePage();
const submittedRequestId = ref<number | null>(null);
watch(
    () => page.flash?.submittedLeaveRequest?.id,
    (id) => {
        if (id !== undefined) {
            submittedRequestId.value = id;
        }
    },
    { immediate: true },
);
const { locale, t } = useLocale();
const { formatDate, formatAmount } = useLeaveFormat();

defineProps<{
    workspace: Workspace;
    leaveOverview: LeaveOverview | null;
    peopleOverview: {
        employees: number;
        pending: number;
        year: number;
        balances: Partial<Record<'days' | 'hours', number>>;
        reminders: {
            id: number;
            name: string;
            kind: 'birthday' | 'anniversary';
            date: string;
        }[];
    } | null;
    coverage: {
        id: number;
        name: string;
        starts_on: string;
        ends_on: string;
    }[];
    teamPendingApprovals: number | null;
    profile: EmployeeProfile | null;
    managedTeams: { id: number; name: string; members_count: number }[];
}>();

const titles: Record<Workspace, string> = {
    personal: 'My workspace',
    team: 'Team workspace',
    administration: 'Administration',
};

const roleLabels: Record<EmployeeRole, string> = {
    employee: 'Employee',
    team_manager: 'Team manager',
    administrator: 'Administrator',
};

defineOptions({
    layout: { breadcrumbs: [] },
});
</script>

<template>
    <Head :title="t(titles[workspace])" />

    <section class="grid max-w-3xl gap-6 p-4 sm:p-6">
        <header class="grid gap-1">
            <h1 class="text-2xl font-semibold">{{ t(titles[workspace]) }}</h1>
            <p class="text-muted-foreground">
                {{
                    profile?.organization.name ?? t('No organization assigned')
                }}
            </p>
            <Button
                v-if="profile"
                variant="outline"
                class="mt-2 w-fit"
                as-child
            >
                <Link :href="teamCalendar()">{{ t('Team calendar') }}</Link>
            </Button>
        </header>

        <div v-if="profile" class="rounded-xl border bg-card p-4 sm:p-5">
            <template v-if="workspace === 'personal'">
                <h2 class="mb-3 font-semibold">{{ t('Employee profile') }}</h2>
                <p class="font-medium break-words">
                    {{ page.props.auth.user.name }}
                </p>
                <p class="mb-3 text-sm break-all text-muted-foreground">
                    {{ page.props.auth.user.email }}
                </p>
                <Badge variant="secondary">{{
                    t(roleLabels[profile.role])
                }}</Badge>
                <Button class="ml-2" size="sm" variant="outline" as-child>
                    <Link :href="hrProfile(profile.id)">{{
                        t('HR profile')
                    }}</Link>
                </Button>
            </template>

            <template v-else-if="workspace === 'team'">
                <h2 class="font-semibold">{{ t('Managed teams') }}</h2>
                <ul v-if="managedTeams.length" class="mt-3 divide-y">
                    <li
                        v-for="team in managedTeams"
                        :key="team.id"
                        class="flex flex-wrap justify-between gap-2 py-2 text-sm"
                    >
                        <span class="font-medium">{{ team.name }}</span>
                        <span class="text-muted-foreground"
                            >{{ t('Members') }} ·
                            {{
                                team.members_count.toLocaleString(locale)
                            }}</span
                        >
                    </li>
                </ul>
                <p v-else class="mt-1 text-sm text-muted-foreground">
                    {{ t('No teams assigned yet.') }}
                </p>
                <div
                    v-if="
                        page.props.auth.canViewApprovals &&
                        teamPendingApprovals !== null
                    "
                    class="mt-4 flex flex-wrap items-center gap-3"
                >
                    <Button as-child variant="outline"
                        ><Link :href="approvals()">{{
                            t('Approvals')
                        }}</Link></Button
                    >
                    <p class="text-sm text-muted-foreground">
                        {{ t('Awaiting your decision') }} ·
                        {{ teamPendingApprovals.toLocaleString(locale) }}
                    </p>
                </div>
            </template>

            <template v-else>
                <h2 class="mb-3 font-semibold">{{ t('Organization') }}</h2>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Organization name') }}
                        </dt>
                        <dd class="font-medium">
                            {{ profile.organization.name }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Time zone') }}
                        </dt>
                        <dd class="font-medium">
                            {{ profile.organization.timezone }}
                        </dd>
                    </div>
                </dl>
                <nav
                    :aria-label="t('Administration')"
                    class="mt-5 flex flex-wrap gap-2"
                >
                    <Button variant="outline" as-child
                        ><Link :href="employees()">{{
                            t('Employees')
                        }}</Link></Button
                    >
                    <Button variant="outline" as-child
                        ><Link :href="teams()">{{ t('Teams') }}</Link></Button
                    >
                    <Button variant="outline" as-child
                        ><Link :href="catalog('positions')">{{
                            t('Positions')
                        }}</Link></Button
                    >
                    <Button variant="outline" as-child
                        ><Link :href="settings()">{{
                            t('Organization settings')
                        }}</Link></Button
                    >
                    <Button variant="outline" as-child
                        ><Link :href="leaveTypes()">{{
                            t('Leave setup')
                        }}</Link></Button
                    >
                </nav>
            </template>
        </div>

        <p v-else class="rounded-xl border bg-card p-4 text-sm">
            {{
                t(
                    'Your account needs an employee profile. Contact your organization administrator.',
                )
            }}
        </p>
        <div
            v-if="workspace === 'personal' && submittedRequestId !== null"
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4 text-sm"
        >
            <p role="status">
                {{ t('Leave request submitted for approval.') }}
            </p>
            <Button as-child variant="outline" size="sm"
                ><Link :href="requestDetails(submittedRequestId)">{{
                    t('View request')
                }}</Link></Button
            >
        </div>
        <section
            v-if="peopleOverview"
            class="grid gap-4 rounded-xl border bg-card p-4"
        >
            <h2 class="font-semibold">{{ t('People overview') }}</h2>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('Active employees') }}
                    </dt>
                    <dd class="text-lg font-semibold">
                        {{ peopleOverview.employees }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('Pending requests') }}
                    </dt>
                    <dd class="text-lg font-semibold">
                        {{ peopleOverview.pending }}
                    </dd>
                </div>
                <div v-if="peopleOverview.balances.days !== undefined">
                    <dt class="text-muted-foreground">
                        {{ t('Available days') }} · {{ peopleOverview.year }}
                    </dt>
                    <dd class="text-lg font-semibold">
                        {{ formatAmount(peopleOverview.balances.days) }}
                    </dd>
                </div>
                <div v-if="peopleOverview.balances.hours !== undefined">
                    <dt class="text-muted-foreground">
                        {{ t('Available hours') }} · {{ peopleOverview.year }}
                    </dt>
                    <dd class="text-lg font-semibold">
                        {{ formatAmount(peopleOverview.balances.hours) }}
                    </dd>
                </div>
            </dl>
            <div class="grid gap-2">
                <h3 class="font-medium">{{ t('Upcoming reminders') }}</h3>
                <p
                    v-if="!peopleOverview.reminders.length"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        t(
                            'No birthdays or work anniversaries in the next 14 days.',
                        )
                    }}
                </p>
                <ul v-else class="grid gap-2 text-sm">
                    <li
                        v-for="item in peopleOverview.reminders"
                        :key="item.id + item.kind"
                    >
                        <time :datetime="item.date">{{
                            formatDate(item.date)
                        }}</time>
                        · {{ item.name }} ·
                        {{
                            t(
                                item.kind === 'birthday'
                                    ? 'Birthday'
                                    : 'Work anniversary',
                            )
                        }}
                    </li>
                </ul>
            </div>
        </section>
        <section
            v-if="coverage.length"
            class="grid gap-3 rounded-xl border bg-card p-4"
        >
            <h2 class="font-semibold">
                {{ t('Current coverage assignments') }}
            </h2>
            <ul class="grid gap-2 text-sm">
                <li v-for="item in coverage" :key="item.id">
                    {{ item.name }} · {{ formatDate(item.starts_on)
                    }}<template v-if="item.starts_on !== item.ends_on">
                        – {{ formatDate(item.ends_on) }}</template
                    >
                </li>
            </ul>
        </section>
        <LeaveOverviewCard v-if="leaveOverview" :overview="leaveOverview" />
    </section>
</template>
