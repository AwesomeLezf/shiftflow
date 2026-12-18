<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import ApprovalWorkflowForm from '@/components/administration/ApprovalWorkflowForm.vue';
import ApprovalWorkflowVersions from '@/components/administration/ApprovalWorkflowVersions.vue';
import type { Workflow } from '@/components/administration/ApprovalWorkflowVersions.vue';
import type { NamedEntry } from '@/types/administration';
import { useLocale } from '@/composables/useLocale';
import { index as leaveTypesIndex } from '@/routes/administration/leave-types';
import type { LeaveEmployee } from '@/types/leave';

const props = defineProps<{
    leaveTypes: {
        id: number;
        name: string;
        approval_workflows: Workflow[];
        approver_profile_id: number | null;
        approver: { is_active: boolean; user: { name: string } } | null;
    }[];
    employees: LeaveEmployee[];
    teams: NamedEntry[];
    locations: NamedEntry[];
}>();
const { locale, t } = useLocale();
const employeesByName = computed(() =>
    [...props.employees].sort((a, b) =>
        a.user.name.localeCompare(b.user.name, locale.value),
    ),
);
</script>

<template>
    <AdminSection
        :title="t('Approval workflows')"
        section="leave"
        leave-section="workflows"
    >
        <div v-if="leaveTypes.length" class="grid gap-3">
            <p class="text-sm text-muted-foreground">
                {{
                    t(
                        'Use the default approver where no versioned workflow matches.',
                    )
                }}
            </p>
            <div class="divide-y rounded-xl border bg-card">
                <div v-for="type in leaveTypes" :key="type.id">
                    <ApprovalWorkflowForm
                        :leave-type="type"
                        :employees="employeesByName"
                    />
                    <ApprovalWorkflowVersions
                        :leave-type-id="type.id"
                        :workflows="type.approval_workflows"
                        :teams="teams"
                        :locations="locations"
                        :employees="employeesByName"
                    />
                </div>
            </div>
        </div>
        <div v-else class="grid gap-2 rounded-xl border bg-card p-4 text-sm">
            <p>
                {{
                    t('Create a leave type to configure its approval workflow.')
                }}
            </p>
            <Link
                :href="leaveTypesIndex()"
                class="w-fit font-medium underline underline-offset-4"
                >{{ t('Leave types') }}</Link
            >
        </div>
    </AdminSection>
</template>
