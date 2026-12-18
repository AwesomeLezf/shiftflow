<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, CalendarDays, ClipboardCheck } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { useLocale } from '@/composables/useLocale';
import { index as approvals } from '@/routes/approvals';
import { show as calendar } from '@/routes/team-calendar';
import type { TeamAvailability } from '@/types/leave';

defineProps<{
    pending: number;
    canViewApprovals: boolean;
    availability: TeamAvailability;
    awayToday: string[];
    partialToday: string[];
    teams: { id: number; name: string; members_count: number }[];
}>();

const { locale, t } = useLocale();
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <section
            class="grid content-start gap-4 rounded-xl border bg-card p-4 sm:p-5"
        >
            <h2 class="flex items-center gap-2 font-semibold">
                <ClipboardCheck
                    class="size-4 text-primary"
                    aria-hidden="true"
                />
                {{ t('Needs your decision') }}
            </h2>
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted/50 p-3"
            >
                <div>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ pending.toLocaleString(locale) }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ t('Assigned to you') }}
                    </p>
                </div>
                <Badge
                    v-if="pending"
                    class="bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                    >{{ t('Pending') }}</Badge
                >
            </div>
            <p v-if="!pending" class="text-sm text-muted-foreground">
                {{ t('No requests are awaiting your decision.') }}
            </p>
            <Button
                v-if="canViewApprovals"
                class="w-fit"
                variant="outline"
                as-child
            >
                <Link :href="approvals()">
                    {{ t('Open approvals') }}
                    <ArrowRight aria-hidden="true" />
                </Link>
            </Button>
        </section>
        <section
            class="grid content-start gap-4 rounded-xl border bg-card p-4 sm:p-5"
        >
            <h2 class="flex items-center gap-2 font-semibold">
                <CalendarDays class="size-4 text-primary" aria-hidden="true" />
                {{ t('Team availability') }}
            </h2>
            <dl
                class="grid grid-cols-2 gap-3 rounded-lg bg-muted/50 p-3 sm:grid-cols-4"
            >
                <div
                    v-for="[label, count] in [
                        ['Available', availability.available],
                        ['Partially available', availability.partial],
                        ['Out today', availability.away],
                        ['Day off', availability.off],
                    ] as const"
                    :key="label"
                >
                    <dt class="text-xs text-muted-foreground">
                        {{ t(label) }}
                    </dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ count.toLocaleString(locale) }}
                    </dd>
                </div>
            </dl>
            <ul v-if="awayToday.length || partialToday.length" class="divide-y">
                <li
                    v-for="(person, i) in awayToday"
                    :key="'away-' + i"
                    class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                >
                    <span class="font-medium">{{ person }}</span>
                    <Badge variant="secondary">{{ t('Out today') }}</Badge>
                </li>
                <li
                    v-for="(person, i) in partialToday"
                    :key="'partial-' + i"
                    class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                >
                    <span class="font-medium">{{ person }}</span>
                    <Badge variant="secondary">{{
                        t('Partially available')
                    }}</Badge>
                </li>
            </ul>
            <Button class="w-fit" variant="outline" as-child>
                <Link :href="calendar()">
                    {{ t('Open team calendar') }}
                    <ArrowRight aria-hidden="true" />
                </Link>
            </Button>
        </section>
    </div>

    <section class="grid gap-2 rounded-xl border bg-card p-4 sm:p-5">
        <h2 class="font-semibold">{{ t('Managed teams') }}</h2>
        <ul v-if="teams.length" class="divide-y">
            <li
                v-for="team in teams"
                :key="team.id"
                class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
            >
                <span class="font-medium">{{ team.name }}</span>
                <span class="text-muted-foreground">
                    {{ t('Members') }} ·
                    {{ team.members_count.toLocaleString(locale) }}
                </span>
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">
            {{ t('No teams assigned yet.') }}
        </p>
    </section>
</template>
