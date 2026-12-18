<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { index as balances } from '@/routes/balances';
import { index, show } from '@/routes/leave-requests';
import { show as calendar } from '@/routes/team-calendar';
import { requestStatusLabels, unitLabels } from '@/types/leave';
import type { LeaveOverview, LeaveRequestListItem } from '@/types/leave';

defineProps<{
    overview: LeaveOverview;
    recentRequests: LeaveRequestListItem[];
    teamToday: { people_count: number; away: string[]; partial: string[] };
}>();

const { locale, t } = useLocale();
const { formatDate, formatAmount } = useLeaveFormat();
const statusClass = {
    pending:
        'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
    approved:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
    rejected: 'bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-200',
    withdrawn: 'bg-muted text-muted-foreground',
    cancelled: 'bg-muted text-muted-foreground',
};
</script>

<template>
    <div class="grid gap-4">
        <div class="grid gap-3 sm:grid-cols-3">
            <section
                class="grid content-start gap-2 rounded-xl border bg-card p-4 sm:p-5"
            >
                <div
                    class="flex flex-wrap items-baseline justify-between gap-1"
                >
                    <h2 class="text-sm font-medium">
                        {{ t('Available balance') }}
                    </h2>
                    <Link
                        :href="balances()"
                        class="text-xs font-medium text-primary underline-offset-4 hover:underline"
                        >{{ t('Balances') }}</Link
                    >
                </div>
                <dl v-if="overview.balances.length" class="grid gap-2">
                    <div v-for="balance in overview.balances" :key="balance.id">
                        <dt class="text-sm text-muted-foreground">
                            {{ balance.name }}
                        </dt>
                        <dd
                            class="text-2xl font-semibold tracking-tight tabular-nums"
                        >
                            {{ formatAmount(balance.available_hundredths) }}
                            <span
                                class="text-sm font-medium text-muted-foreground"
                                >{{ t(unitLabels[balance.unit]) }}</span
                            >
                        </dd>
                    </div>
                </dl>
                <p v-else class="text-sm text-muted-foreground">
                    {{ t('No opening balances for this year.') }}
                </p>
            </section>
            <section
                class="grid content-start gap-2 rounded-xl border bg-card p-4 sm:p-5"
            >
                <h2 class="text-sm font-medium">{{ t('Pending approval') }}</h2>
                <p class="text-2xl font-semibold tracking-tight tabular-nums">
                    {{ overview.pending_count.toLocaleString(locale) }}
                </p>
                <Link
                    :href="index()"
                    class="w-fit text-sm text-muted-foreground underline-offset-4 hover:underline"
                    >{{ t('My requests') }}</Link
                >
            </section>
            <section
                class="grid content-start gap-2 rounded-xl border bg-card p-4 sm:p-5"
            >
                <h2 class="text-sm font-medium">{{ t('Out today') }}</h2>
                <p class="text-2xl font-semibold tracking-tight tabular-nums">
                    {{
                        teamToday.people_count
                            ? teamToday.away.length.toLocaleString(locale)
                            : '—'
                    }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            teamToday.people_count
                                ? 'Team availability'
                                : 'No teammates in view.',
                        )
                    }}
                </p>
            </section>
        </div>

        <div
            class="grid items-start gap-3 md:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]"
        >
            <section class="rounded-xl border bg-card p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold">{{ t('My requests') }}</h2>
                    <Link
                        :href="index()"
                        class="inline-flex items-center gap-1 text-sm font-medium text-primary underline-offset-4 hover:underline"
                        >{{ t('View all requests') }}
                        <ArrowRight class="size-3.5" aria-hidden="true"
                    /></Link>
                </div>
                <ul v-if="recentRequests.length" class="mt-2 divide-y">
                    <li
                        v-for="request in recentRequests"
                        :key="request.id"
                        class="flex flex-wrap items-center justify-between gap-2 py-3 last:pb-0"
                    >
                        <div>
                            <Link
                                :href="show(request.id)"
                                class="text-sm font-semibold underline-offset-4 hover:underline"
                                >{{ request.leave_type.name }}</Link
                            >
                            <p class="text-xs text-muted-foreground">
                                <time :datetime="request.starts_on">{{
                                    formatDate(request.starts_on)
                                }}</time
                                ><template
                                    v-if="request.starts_on !== request.ends_on"
                                >
                                    –
                                    <time :datetime="request.ends_on">{{
                                        formatDate(request.ends_on)
                                    }}</time></template
                                >
                                · {{ formatAmount(request.amount_hundredths) }}
                                {{ t(unitLabels[request.unit]) }}
                            </p>
                        </div>
                        <Badge
                            :class="statusClass[request.status]"
                            class="rounded-full border-transparent"
                            >{{ t(requestStatusLabels[request.status]) }}</Badge
                        >
                    </li>
                </ul>
                <p v-else class="mt-4 text-sm text-muted-foreground">
                    {{ t('You have no leave requests yet.') }}
                </p>
            </section>

            <section class="grid gap-3 rounded-xl border bg-card p-4 sm:p-5">
                <h2 class="font-semibold">{{ t('Team availability') }}</h2>
                <ul
                    v-if="teamToday.away.length || teamToday.partial.length"
                    class="divide-y"
                >
                    <li
                        v-for="(name, position) in teamToday.away"
                        :key="'away-' + position"
                        class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                    >
                        <span class="font-medium">{{ name }}</span
                        ><Badge variant="secondary" class="rounded-full">{{
                            t('Out today')
                        }}</Badge>
                    </li>
                    <li
                        v-for="(name, position) in teamToday.partial"
                        :key="'partial-' + position"
                        class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                    >
                        <span class="font-medium">{{ name }}</span
                        ><Badge variant="secondary" class="rounded-full">{{
                            t('Partly available')
                        }}</Badge>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    {{
                        t(
                            teamToday.people_count
                                ? 'No team absences recorded today.'
                                : 'No teammates in view.',
                        )
                    }}
                </p>
                <Button variant="outline" size="sm" class="w-fit" as-child
                    ><Link :href="calendar()">{{
                        t('Open calendar')
                    }}</Link></Button
                >
            </section>
        </div>
    </div>
</template>
