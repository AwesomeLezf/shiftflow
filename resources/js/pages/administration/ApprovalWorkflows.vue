<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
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
const selectedType = ref<number>();
const activeType = computed(
    () =>
        props.leaveTypes.find(({ id }) => id === selectedType.value) ??
        props.leaveTypes[0],
);
const employeesByName = computed(() =>
    [...props.employees].sort((a, b) =>
        a.user.name.localeCompare(b.user.name, locale.value),
    ),
);
</script>

<template>
    <AdminSection
        :title="t('Approval workflows')"
        :description="t('Configure who reviews each stage of a leave request.')"
    >
        <div v-if="leaveTypes.length" class="grid gap-3">
            <p class="text-sm text-muted-foreground">
                {{
                    t(
                        'Use the default approver where no versioned workflow matches.',
                    )
                }}
            </p>
            <div
                class="grid items-start gap-4 lg:grid-cols-[minmax(12rem,1fr)_minmax(0,3fr)]"
            >
                <section class="grid gap-3 rounded-xl border bg-card p-4">
                    <h2 class="font-semibold">{{ t('Leave types') }}</h2>
                    <ul class="grid gap-2">
                        <li v-for="type in leaveTypes" :key="type.id">
                            <button
                                type="button"
                                :aria-pressed="type.id === activeType?.id"
                                class="flex w-full items-center justify-between gap-2 rounded-lg border p-3 text-left text-sm font-medium wrap-anywhere focus-visible:outline-ring"
                                :class="
                                    type.id === activeType?.id
                                        ? 'border-primary/40 bg-accent'
                                        : 'hover:bg-muted/60'
                                "
                                @click="selectedType = type.id"
                            >
                                {{ type.name }}
                                <ChevronRight
                                    class="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </button>
                        </li>
                    </ul>
                </section>
                <section
                    v-for="type in leaveTypes"
                    v-show="type.id === activeType?.id"
                    :key="type.id"
                    class="divide-y rounded-xl border bg-card"
                >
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
                </section>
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
