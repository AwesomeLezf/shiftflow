<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { useLocale } from '@/composables/useLocale';
import type { EmployeeProfile, EmployeeRole, Workspace } from '@/types';

const page = usePage();
const { t } = useLocale();

defineProps<{
    workspace: Workspace;
    profile: EmployeeProfile | null;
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
                {{ profile?.organization.name ?? t('No organization assigned') }}
            </p>
        </header>

        <div v-if="profile" class="rounded-xl border bg-card p-4 sm:p-5">
            <template v-if="workspace === 'personal'">
                <h2 class="mb-3 font-semibold">{{ t('Employee profile') }}</h2>
                <p class="break-words font-medium">{{ page.props.auth.user.name }}</p>
                <p class="mb-3 break-all text-sm text-muted-foreground">
                    {{ page.props.auth.user.email }}
                </p>
                <Badge variant="secondary">{{ t(roleLabels[profile.role]) }}</Badge>
            </template>

            <template v-else-if="workspace === 'team'">
                <h2 class="font-semibold">{{ t('Managed teams') }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">{{ t('No teams assigned yet.') }}</p>
            </template>

            <template v-else>
                <h2 class="mb-3 font-semibold">{{ t('Organization') }}</h2>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-muted-foreground">{{ t('Organization name') }}</dt>
                        <dd class="font-medium">{{ profile.organization.name }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">{{ t('Time zone') }}</dt>
                        <dd class="font-medium">{{ profile.organization.timezone }}</dd>
                    </div>
                </dl>
            </template>
        </div>

        <p v-else class="rounded-xl border bg-card p-4 text-sm">
            {{ t('Your account needs an employee profile. Contact your organization administrator.') }}
        </p>
    </section>
</template>
