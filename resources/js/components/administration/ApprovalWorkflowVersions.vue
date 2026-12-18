<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { store } from '@/routes/administration/approval-workflows/versions';
import type { NamedEntry } from '@/types/administration';
import type { LeaveEmployee } from '@/types/leave';

type Step = { approver_ids: number[]; substitute_id: number | null };
export type Workflow = {
    id: number;
    team_id: number | null;
    location_id: number | null;
    latest_version: {
        number: number;
        enabled: boolean;
        automatic: boolean;
        steps: Step[];
    };
};

const props = defineProps<{
    leaveTypeId: number;
    workflows: Workflow[];
    teams: NamedEntry[];
    locations: NamedEntry[];
    employees: LeaveEmployee[];
}>();
const { t } = useLocale();
const editing = ref(false);
const form = useForm({
    team_id: null as number | null,
    location_id: null as number | null,
    enabled: true,
    automatic: false,
    steps: [] as Step[],
});

function edit(workflow?: Workflow) {
    form.clearErrors();
    editing.value = true;
    form.team_id = workflow?.team_id ?? null;
    form.location_id = workflow?.location_id ?? null;
    form.enabled = workflow?.latest_version.enabled ?? true;
    form.automatic = workflow?.latest_version.automatic ?? false;
    form.steps =
        workflow?.latest_version.steps.map((step) => ({
            approver_ids: [...step.approver_ids],
            substitute_id: step.substitute_id,
        })) ?? [];
    if (!form.steps.length) addStep();
}

function addStep() {
    form.steps.push({ approver_ids: [], substitute_id: null });
}

function moveStep(position: number, offset: number) {
    const [step] = form.steps.splice(position, 1);
    form.steps.splice(position + offset, 0, step);
}

function save() {
    form.transform((data) => ({
        ...data,
        steps: data.enabled && !data.automatic ? data.steps : [],
    })).post(store(props.leaveTypeId).url, {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = false;
        },
    });
}
</script>

<template>
    <div class="grid gap-3 border-t p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-medium">{{ t('Versioned workflows') }}</h3>
            <Button
                v-if="!editing"
                size="sm"
                variant="outline"
                @click="edit()"
                >{{ t('Add workflow') }}</Button
            >
        </div>
        <ul v-if="workflows.length" class="divide-y rounded-lg border">
            <li
                v-for="workflow in workflows"
                :key="workflow.id"
                class="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
            >
                <div>
                    <p class="font-medium">
                        {{
                            teams.find((team) => team.id === workflow.team_id)
                                ?.name ?? t('All teams')
                        }}
                        ·
                        {{
                            locations.find(
                                (location) =>
                                    location.id === workflow.location_id,
                            )?.name ?? t('All locations')
                        }}
                    </p>
                    <p class="text-muted-foreground">
                        {{ t('Version') }}
                        {{ workflow.latest_version.number }} ·
                        {{
                            t(
                                !workflow.latest_version.enabled
                                    ? 'Inactive'
                                    : workflow.latest_version.automatic
                                      ? 'Automatic approval'
                                      : 'Manual approval',
                            )
                        }}
                    </p>
                </div>
                <Button size="sm" variant="outline" @click="edit(workflow)">{{
                    t('Edit workflow')
                }}</Button>
            </li>
        </ul>
        <form
            v-if="editing"
            class="grid gap-4 rounded-lg border p-4"
            @submit.prevent="save"
        >
            <div class="grid gap-3 sm:grid-cols-2">
                <AdminField
                    :id="'workflow-team-' + leaveTypeId"
                    :label="t('Team')"
                    :error="form.errors.team_id"
                >
                    <AdminSelect
                        :id="'workflow-team-' + leaveTypeId"
                        v-model="form.team_id"
                    >
                        <option :value="null">{{ t('All teams') }}</option>
                        <option
                            v-for="team in teams"
                            :key="team.id"
                            :value="team.id"
                        >
                            {{ team.name }}
                        </option>
                    </AdminSelect>
                </AdminField>
                <AdminField
                    :id="'workflow-location-' + leaveTypeId"
                    :label="t('Location')"
                    :error="form.errors.location_id"
                >
                    <AdminSelect
                        :id="'workflow-location-' + leaveTypeId"
                        v-model="form.location_id"
                    >
                        <option :value="null">{{ t('All locations') }}</option>
                        <option
                            v-for="location in locations"
                            :key="location.id"
                            :value="location.id"
                        >
                            {{ location.name }}
                        </option>
                    </AdminSelect>
                </AdminField>
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="form.enabled" type="checkbox" />{{
                        t('Enable workflow')
                    }}</label
                >
                <label
                    v-if="form.enabled"
                    class="flex items-center gap-2 text-sm"
                    ><input v-model="form.automatic" type="checkbox" />{{
                        t('Automatic approval')
                    }}</label
                >
            </div>
            <InputError
                :message="
                    form.errors.enabled ??
                    form.errors.automatic ??
                    form.errors.steps
                "
            />

            <template v-if="form.enabled && !form.automatic">
                <ol class="grid gap-3">
                    <li
                        v-for="(step, index) in form.steps"
                        :key="index"
                        class="grid gap-3 rounded-lg bg-muted/40 p-3"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <h4 class="text-sm font-medium">
                                {{ t('Approval step') }} {{ index + 1 }}
                            </h4>
                            <div class="flex flex-wrap gap-2">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    type="button"
                                    :disabled="index === 0"
                                    @click="moveStep(index, -1)"
                                    >{{ t('Move up') }}</Button
                                >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    type="button"
                                    :disabled="index === form.steps.length - 1"
                                    @click="moveStep(index, 1)"
                                    >{{ t('Move down') }}</Button
                                >
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    type="button"
                                    @click="form.steps.splice(index, 1)"
                                    >{{ t('Remove step') }}</Button
                                >
                            </div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <AdminField
                                :id="`workflow-approvers-${leaveTypeId}-${index}`"
                                :label="t('Approvers')"
                            >
                                <select
                                    :id="`workflow-approvers-${leaveTypeId}-${index}`"
                                    v-model="step.approver_ids"
                                    multiple
                                    required
                                    size="4"
                                    class="w-full rounded-md border bg-background p-2 text-sm"
                                >
                                    <option
                                        v-for="person in employees"
                                        :key="person.id"
                                        :value="person.id"
                                    >
                                        {{ person.user.name }}
                                    </option>
                                </select>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        t(
                                            'Any one selected approver can decide this step.',
                                        )
                                    }}
                                </p>
                                <InputError
                                    v-for="(message, field) in form.errors"
                                    v-show="
                                        String(field).startsWith(
                                            `steps.${index}.approver_ids`,
                                        )
                                    "
                                    :key="field"
                                    :message="message"
                                />
                            </AdminField>
                            <AdminField
                                :id="`workflow-substitute-${leaveTypeId}-${index}`"
                                :label="t('Substitute approver')"
                                :error="
                                    form.errors[`steps.${index}.substitute_id`]
                                "
                            >
                                <AdminSelect
                                    :id="`workflow-substitute-${leaveTypeId}-${index}`"
                                    v-model="step.substitute_id"
                                >
                                    <option :value="null">
                                        {{ t('Unassigned') }}
                                    </option>
                                    <option
                                        v-for="person in employees"
                                        :key="person.id"
                                        :value="person.id"
                                    >
                                        {{ person.user.name }}
                                    </option>
                                </AdminSelect>
                            </AdminField>
                        </div>
                    </li>
                </ol>
                <Button
                    class="w-fit"
                    size="sm"
                    variant="outline"
                    type="button"
                    :disabled="form.steps.length >= 8"
                    @click="addStep"
                    >{{ t('Add step') }}</Button
                >
            </template>

            <div class="flex flex-wrap gap-2">
                <Button type="submit" :disabled="form.processing">{{
                    t('Save workflow version')
                }}</Button>
                <Button
                    variant="outline"
                    type="button"
                    @click="editing = false"
                    >{{ t('Cancel') }}</Button
                >
            </div>
        </form>
    </div>
</template>
