<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminDeleteButton from '@/components/administration/AdminDeleteButton.vue';
import AdminField from '@/components/administration/AdminField.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { destroy, index, store, update } from '@/routes/administration/teams';
import type { TeamFormEmployee, TeamWithMembers } from '@/types/administration';

const props = defineProps<{
    team: TeamWithMembers | null;
    employees: TeamFormEmployee[];
}>();

const { t } = useLocale();
const form = useForm({
    name: props.team?.name ?? '',
    member_ids: props.team?.members.map((member) => member.id) ?? [],
    manager_ids:
        props.team?.members
            .filter((member) => member.pivot.is_manager)
            .map((member) => member.id) ?? [],
});

const availableManagers = computed(() =>
    props.employees.filter(
        (employee) => employee.role === 'team_manager' && employee.is_active,
    ),
);
const sortedEmployees = computed(() =>
    [...props.employees].sort((a, b) => a.user.name.localeCompare(b.user.name)),
);

function save() {
    if (props.team) {
        form.patch(update(props.team.id).url, {
            preserveScroll: true,
            preserveState: 'errors',
        });
    } else {
        form.post(store().url, { preserveState: 'errors' });
    }
}
</script>

<template>
    <form
        class="@container grid min-w-0 gap-4 rounded-xl border bg-card p-4"
        aria-labelledby="team-editor"
        @submit.prevent="save"
    >
        <h2 id="team-editor" class="font-semibold">
            {{ t(team ? 'Edit team' : 'Add team') }}
        </h2>
        <AdminField
            id="team-name"
            :label="t('Team name')"
            :error="form.errors.name"
            v-slot="{ errorId }"
        >
            <Input
                id="team-name"
                v-model="form.name"
                required
                maxlength="255"
                :aria-describedby="errorId"
            />
        </AdminField>

        <div class="grid gap-4 border-t pt-4 @lg:grid-cols-2">
            <fieldset class="min-w-0 space-y-2">
                <legend class="mb-2 text-sm font-semibold">
                    {{ t('Members') }}
                </legend>
                <label
                    v-for="employee in sortedEmployees"
                    :key="employee.id"
                    class="flex items-start gap-2 text-sm"
                >
                    <input
                        v-model="form.member_ids"
                        type="checkbox"
                        class="mt-0.5 size-4 shrink-0 accent-primary"
                        :value="employee.id"
                        :disabled="form.manager_ids.includes(employee.id)"
                    />
                    <span class="min-w-0 break-words"
                        >{{ employee.user.name }}
                        <span class="block text-muted-foreground">{{
                            employee.user.email
                        }}</span></span
                    >
                </label>
                <p
                    v-if="!employees.length"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('No employees found.') }}
                </p>
                <InputError :message="form.errors.member_ids" />
                <InputError
                    v-for="(error, key) in form.errors"
                    v-show="String(key).startsWith('member_ids.')"
                    :key="key"
                    :message="error"
                />
            </fieldset>
            <fieldset class="min-w-0 space-y-2">
                <legend class="mb-2 text-sm font-semibold">
                    {{ t('Team managers') }}
                </legend>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Assigning a manager also adds them as a team member.',
                        )
                    }}
                </p>
                <label
                    v-for="employee in availableManagers"
                    :key="employee.id"
                    class="flex items-start gap-2 text-sm"
                >
                    <input
                        v-model="form.manager_ids"
                        type="checkbox"
                        class="mt-0.5 size-4 shrink-0 accent-primary"
                        :value="employee.id"
                        @change="
                            form.member_ids = [
                                ...new Set([
                                    ...form.member_ids,
                                    ...form.manager_ids,
                                ]),
                            ]
                        "
                    />
                    <span class="min-w-0 break-words"
                        >{{ employee.user.name }}
                        <span class="block text-muted-foreground">{{
                            employee.user.email
                        }}</span></span
                    >
                </label>
                <p
                    v-if="!availableManagers.length"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        t('No active employees have the Team manager role.')
                    }}
                </p>
                <InputError :message="form.errors.manager_ids" />
                <InputError
                    v-for="(error, key) in form.errors"
                    v-show="String(key).startsWith('manager_ids.')"
                    :key="key"
                    :message="error"
                />
            </fieldset>
        </div>

        <div class="flex flex-wrap gap-2">
            <Button type="submit" :disabled="form.processing">{{
                t(team ? 'Save changes' : 'Create team')
            }}</Button>
            <Button v-if="team" variant="outline" as-child>
                <Link :href="index()">{{ t('Cancel') }}</Link>
            </Button>
            <AdminDeleteButton
                class-name="ms-auto"
                v-if="team"
                :name="team.name"
                :url="destroy(team.id).url"
                description="Deleting this team will also remove its member and manager assignments."
            />
        </div>
    </form>
</template>
