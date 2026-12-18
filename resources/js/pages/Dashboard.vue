<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Plus } from '@lucide/vue';
import { ref, watch } from 'vue';
import LeaveOverviewCard from '@/components/leave/LeaveOverview.vue';
import TeamOverview from '@/components/leave/TeamOverview.vue';
import { Button } from '@/components/ui/button';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { show as hrProfile } from '@/routes/hr-profile';
import {
    create as newRequest,
    show as requestDetails,
} from '@/routes/leave-requests';
import { index as approvals } from '@/routes/approvals';
import { index as employees } from '@/routes/administration/employees';
import { show as settings } from '@/routes/administration/settings';
import type { EmployeeProfile, Workspace } from '@/types';
import type {
    LeaveOverview,
    LeaveRequestListItem,
    TeamAvailability,
} from '@/types/leave';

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
const { t } = useLocale();
const { formatDate, formatAmount } = useLeaveFormat();

defineProps<{
    workspace: Workspace;
    leaveOverview: LeaveOverview | null;
    recentRequests: LeaveRequestListItem[];
    teamToday: {
        people_count: number;
        away: string[];
        partial: string[];
        counts: TeamAvailability;
    } | null;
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
    personal: 'Overview',
    team: 'Team workspace',
    administration: 'Administration',
};

defineOptions({
    layout: { breadcrumbs: [] },
});
</script>

<template>
    <Head :title="t(titles[workspace])" />

    <section class="mx-auto grid w-full max-w-6xl gap-6 p-4 sm:p-6 lg:p-8">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div class="grid gap-1">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    {{
                        workspace === 'team' && managedTeams.length === 1
                            ? managedTeams[0].name
                            : t(titles[workspace])
                    }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{
                        profile && workspace === 'personal'
                            ? t('Your time off and team availability.')
                            : workspace === 'team'
                              ? t('Review requests and see who is available.')
                              : (profile?.organization.name ??
                                t('No organization assigned'))
                    }}
                </p>
            </div>
            <Button v-if="profile && workspace === 'personal'" as-child>
                <Link :href="newRequest()"
                    ><Plus aria-hidden="true" />{{
                        t('Request time off')
                    }}</Link
                >
            </Button>
            <Button
                v-else-if="
                    workspace === 'team' && page.props.auth.canViewApprovals
                "
                as-child
            >
                <Link :href="approvals()">
                    {{ t('Review requests') }} <ArrowRight aria-hidden="true" />
                </Link>
            </Button>
            <Button v-else-if="workspace === 'administration'" as-child>
                <Link :href="employees()">
                    {{ t('Manage employees') }}
                    <ArrowRight aria-hidden="true" />
                </Link>
            </Button>
        </header>

        <TeamOverview
            v-if="
                workspace === 'team' &&
                teamPendingApprovals !== null &&
                teamToday
            "
            :pending="teamPendingApprovals"
            :availability="teamToday.counts"
            :away-today="teamToday.away"
            :partial-today="teamToday.partial"
            :teams="managedTeams"
            :can-view-approvals="page.props.auth.canViewApprovals"
        />
        <p v-else-if="!profile" class="rounded-xl border bg-card p-4 text-sm">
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
        <LeaveOverviewCard
            v-if="leaveOverview && teamToday"
            :overview="leaveOverview"
            :recent-requests="recentRequests"
            :team-today="teamToday"
        />
        <Button
            v-if="profile && workspace === 'personal'"
            class="w-fit"
            variant="ghost"
            as-child
        >
            <Link :href="hrProfile(profile.id)">{{ t('HR profile') }}</Link>
        </Button>
        <template v-if="peopleOverview && profile">
            <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border bg-card p-4">
                    <dt class="text-muted-foreground">
                        {{ t('Active employees') }}
                    </dt>
                    <dd class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ peopleOverview.employees }}
                    </dd>
                </div>
                <div class="rounded-xl border bg-card p-4">
                    <dt class="text-muted-foreground">
                        {{ t('Pending requests') }}
                    </dt>
                    <dd class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ peopleOverview.pending }}
                    </dd>
                </div>
                <div
                    v-if="peopleOverview.balances.days !== undefined"
                    class="rounded-xl border bg-card p-4"
                >
                    <dt class="text-muted-foreground">
                        {{ t('Available days') }} · {{ peopleOverview.year }}
                    </dt>
                    <dd class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ formatAmount(peopleOverview.balances.days) }}
                    </dd>
                </div>
                <div
                    v-if="peopleOverview.balances.hours !== undefined"
                    class="rounded-xl border bg-card p-4"
                >
                    <dt class="text-muted-foreground">
                        {{ t('Available hours') }} · {{ peopleOverview.year }}
                    </dt>
                    <dd class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ formatAmount(peopleOverview.balances.hours) }}
                    </dd>
                </div>
            </dl>
            <div class="grid gap-4 md:grid-cols-2">
                <section
                    class="grid content-start gap-3 rounded-xl border bg-card p-4 sm:p-5"
                >
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <h2 class="font-semibold">{{ t('Organization') }}</h2>
                        <Link
                            :href="settings()"
                            class="text-sm font-medium text-primary underline-offset-4 hover:underline"
                        >
                            {{ t('Organization settings') }}
                        </Link>
                    </div>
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
                </section>
                <section
                    class="grid content-start gap-3 rounded-xl border bg-card p-4 sm:p-5"
                >
                    <h2 class="font-semibold">{{ t('Upcoming reminders') }}</h2>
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
                </section>
            </div>
        </template>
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
    </section>
</template>
