<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { update } from '@/routes/administration/approval-workflows';
import type { LeaveEmployee } from '@/types/leave';

const props = defineProps<{
    leaveType: {
        id: number;
        name: string;
        approver_profile_id: number | null;
        approver: { is_active: boolean; user: { name: string } } | null;
    };
    employees: LeaveEmployee[];
}>();

const { t } = useLocale();
const form = useForm({
    approver_profile_id: props.leaveType.approver_profile_id,
});
const unavailable = computed(
    () =>
        props.leaveType.approver !== null &&
        !props.leaveType.approver.is_active,
);

watch(
    () => props.leaveType.approver_profile_id,
    (id) => form.defaults('approver_profile_id', id),
);

function save() {
    form.patch(update(props.leaveType.id).url, { preserveScroll: true });
}
</script>

<template>
    <form
        class="grid gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_auto] sm:items-end"
        @submit.prevent="save"
    >
        <h2 class="font-medium wrap-anywhere sm:self-center">
            {{ leaveType.name }}
        </h2>
        <AdminField
            :id="'approver-' + leaveType.id"
            :label="t('Approver')"
            :error="form.errors.approver_profile_id"
            v-slot="{ errorId }"
        >
            <AdminSelect
                :id="'approver-' + leaveType.id"
                v-model="form.approver_profile_id"
                :aria-describedby="errorId"
            >
                <option :value="null">{{ t('Unassigned') }}</option>
                <option
                    v-if="unavailable"
                    :value="leaveType.approver_profile_id"
                    disabled
                >
                    {{ leaveType.approver?.user.name }} · {{ t('Inactive') }}
                </option>
                <option
                    v-for="employee in employees"
                    :key="employee.id"
                    :value="employee.id"
                >
                    {{ employee.user.name }} ({{ employee.user.email }})
                </option>
            </AdminSelect>
        </AdminField>
        <Button
            type="submit"
            class="w-fit sm:self-end"
            :disabled="form.processing || !form.isDirty"
            >{{ t('Save changes') }}</Button
        >
    </form>
</template>
