<script setup lang="ts">
import { CalendarDays, ClipboardCheck, SlidersHorizontal } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Badge } from '@/components/ui/badge';
import { useLocale } from '@/composables/useLocale';

const { t } = useLocale();

type PreviewWorkspace = {
    key: string;
    label: string;
    title: string;
    section: string;
    icon: LucideIcon;
    stats: { value: number; label: string }[];
    rows: {
        title: string;
        detail: string;
        status?: 'Approved' | 'Pending';
        properName?: boolean;
    }[];
};

const workspaces: PreviewWorkspace[] = [
    {
        key: 'employee',
        label: 'Employee',
        title: 'Overview',
        section: 'My requests',
        icon: CalendarDays,
        stats: [
            { value: 14, label: 'Days available' },
            { value: 1, label: 'Pending approval' },
            { value: 2, label: 'Out today' },
        ],
        rows: [
            { title: 'Annual leave', detail: 'June 15–19', status: 'Approved' },
            { title: 'Remote work', detail: 'June 24', status: 'Pending' },
        ],
    },
    {
        key: 'manager',
        label: 'Manager',
        title: 'Team workspace',
        section: 'Needs your decision',
        icon: ClipboardCheck,
        stats: [
            { value: 2, label: 'To review' },
            { value: 9, label: 'Available today' },
            { value: 1, label: 'Out today' },
        ],
        rows: [
            {
                title: 'Maya Chen',
                detail: 'Annual leave',
                status: 'Pending',
                properName: true,
            },
            {
                title: 'Jon Bell',
                detail: 'Remote work',
                status: 'Pending',
                properName: true,
            },
        ],
    },
    {
        key: 'admin',
        label: 'Administrator',
        title: 'Administration',
        section: 'Leave setup',
        icon: SlidersHorizontal,
        stats: [
            { value: 24, label: 'Active employees' },
            { value: 4, label: 'Teams' },
            { value: 3, label: 'Leave types' },
        ],
        rows: [
            {
                title: 'Leave policies',
                detail: 'Annual accrual and carryover',
            },
            {
                title: 'Approval workflows',
                detail: 'Review stages and approvers',
            },
        ],
    },
];
</script>

<template>
    <div
        class="workspace-preview relative rounded-[1.375rem] border border-primary/12 bg-secondary/60 p-2.5 sm:p-5 lg:-mr-3 lg:p-6"
    >
        <div
            class="relative overflow-hidden rounded-xl border bg-card shadow-[0_20px_40px_-25px_#26204e66] dark:shadow-black/40"
        >
            <div
                class="flex items-center justify-between gap-2 border-b px-3 py-3 sm:px-5"
            >
                <div
                    class="flex min-w-0 items-center gap-2 text-sm font-semibold"
                >
                    <AppLogoIcon class="size-6 shrink-0" />
                    {{ t('Workspace preview') }}
                </div>
                <span
                    class="shrink-0 rounded-full bg-muted px-2.5 py-1 text-[0.6875rem] font-semibold text-muted-foreground"
                >
                    {{ t('Sample data') }}
                </span>
            </div>

            <TabsRoot default-value="employee" class="p-3 sm:p-5">
                <TabsList
                    :aria-label="t('Preview workspace')"
                    class="grid grid-cols-3 gap-1 rounded-lg bg-muted p-1"
                >
                    <TabsTrigger
                        v-for="workspace in workspaces"
                        :key="workspace.key"
                        :value="workspace.key"
                        class="min-w-0 cursor-pointer rounded-md px-1 py-2 text-xs font-medium wrap-anywhere text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring data-[state=active]:bg-card data-[state=active]:font-semibold data-[state=active]:text-primary data-[state=active]:shadow-xs sm:px-2 sm:text-sm"
                    >
                        {{ t(workspace.label) }}
                    </TabsTrigger>
                </TabsList>

                <TabsContent
                    v-for="workspace in workspaces"
                    :key="workspace.key"
                    :value="workspace.key"
                    class="mt-4 rounded-lg outline-none focus-visible:ring-2 focus-visible:ring-ring sm:mt-5"
                >
                    <h2
                        class="text-xl font-semibold tracking-tight sm:text-2xl"
                    >
                        {{ t(workspace.title) }}
                    </h2>
                    <dl class="mt-3 grid grid-cols-3 gap-1.5 sm:gap-2.5">
                        <div
                            v-for="stat in workspace.stats"
                            :key="stat.label"
                            class="flex min-w-0 flex-col-reverse justify-end gap-1 rounded-lg border bg-background p-2 sm:p-3"
                        >
                            <dt
                                class="text-xs leading-tight wrap-anywhere text-muted-foreground"
                            >
                                {{ t(stat.label) }}
                            </dt>
                            <dd
                                class="text-xl leading-none font-semibold tracking-tight tabular-nums sm:text-2xl"
                            >
                                {{ stat.value }}
                            </dd>
                        </div>
                    </dl>

                    <div class="mt-3 rounded-lg border">
                        <h3
                            class="border-b px-2.5 py-2.5 text-sm font-semibold sm:px-3"
                        >
                            {{ t(workspace.section) }}
                        </h3>
                        <ul class="divide-y">
                            <li
                                v-for="row in workspace.rows"
                                :key="row.title"
                                class="flex min-h-14 flex-wrap items-center justify-between gap-x-2 gap-y-1 px-2.5 py-2 sm:px-3"
                            >
                                <div class="flex min-w-0 items-center gap-2.5">
                                    <span
                                        class="grid size-7 shrink-0 place-items-center rounded-lg bg-accent text-accent-foreground"
                                    >
                                        <component
                                            :is="workspace.icon"
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <div class="min-w-0">
                                        <p
                                            class="text-sm leading-tight font-medium wrap-anywhere"
                                        >
                                            {{
                                                row.properName
                                                    ? row.title
                                                    : t(row.title)
                                            }}
                                        </p>
                                        <p
                                            class="mt-0.5 text-xs leading-tight text-muted-foreground"
                                        >
                                            {{ t(row.detail) }}
                                        </p>
                                    </div>
                                </div>
                                <Badge
                                    v-if="row.status"
                                    variant="secondary"
                                    class="text-[0.6875rem]"
                                    :class="
                                        row.status === 'Approved'
                                            ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
                                            : 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'
                                    "
                                >
                                    {{ t(row.status) }}
                                </Badge>
                            </li>
                        </ul>
                    </div>
                </TabsContent>
            </TabsRoot>
        </div>
    </div>
</template>

<style scoped>
.workspace-preview {
    background-image:
        radial-gradient(
            circle at 75% 20%,
            color-mix(in srgb, var(--primary) 16%, transparent),
            transparent 68%
        ),
        radial-gradient(
            circle,
            color-mix(in srgb, var(--primary) 22%, transparent) 1px,
            transparent 1px
        );
    background-size:
        100% 100%,
        14px 14px;
}
</style>
