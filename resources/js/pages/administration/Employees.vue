<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, Search, Settings2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AdminBulkDelete from '@/components/administration/AdminBulkDelete.vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { setupGuide } from '@/routes/administration';
import { store as saveView } from '@/routes/administration/employee-views';
import {
    create,
    destroySelected,
    index,
    show,
} from '@/routes/administration/employees';
import { roleLabels } from '@/types/administration';
import type { Employee, NamedEntry } from '@/types/administration';

type Filters = {
    search: string;
    team: number | null;
    position: number | null;
    status: string | null;
};
type Column = 'position' | 'teams' | 'role' | 'status' | 'location';
const columnLabels: Record<Column, string> = {
    position: 'Position',
    teams: 'Teams',
    role: 'Role',
    status: 'Status',
    location: 'Location',
};
const props = defineProps<{
    employees: {
        data: Employee[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    teams: NamedEntry[];
    positions: NamedEntry[];
    views: NamedEntry[];
    selectedViewId: number | null;
    availableColumns: Column[];
    columns: Column[];
    filters: Filters;
}>();

const { t } = useLocale();
const filters = useForm({ ...props.filters });
const page = usePage();
const selected = ref<number[]>([]);
const selectable = computed(() =>
    props.employees.data
        .filter((employee) => employee.user.id !== page.props.auth.user?.id)
        .map((employee) => employee.id),
);

const columns = ref([...props.columns]);
const viewForm = useForm({
    name: '',
    filters: { ...props.filters },
    columns: [] as Column[],
});

watch(
    () => props.filters,
    (value) => filters.defaults(value).reset(),
);
watch(
    () => props.columns,
    (value) => {
        columns.value = [...value];
    },
);

function search() {
    router.get(
        index().url,
        {
            ...filters.data(),
            team: filters.team ?? 0,
            position: filters.position ?? 0,
            status: filters.status ?? '',
            view: props.selectedViewId ?? undefined,
        },
        { replace: true, preserveState: true, preserveScroll: true },
    );
}

function openView(view: number | string | null) {
    router.get(index({ query: { view } }).url);
}

function storeView() {
    viewForm.filters = filters.data();
    viewForm.columns = [...columns.value];
    viewForm.post(saveView().url, {
        preserveScroll: true,
        onSuccess: () => viewForm.reset('name'),
    });
}
</script>

<template>
    <AdminSection
        :title="t('Employees')"
        :description="t('Manage accounts, team assignments and HR profiles.')"
    >
        <template #actions>
            <Button as-child
                ><Link :href="create()"
                    ><Plus aria-hidden="true" />{{ t('Add employee') }}</Link
                ></Button
            >
        </template>

        <section
            v-if="page.props.auth.showSetupGuide"
            class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-primary/25 bg-accent p-4 sm:p-5"
        >
            <div class="grid gap-1">
                <h2 class="font-semibold">
                    {{ t('Set up your organization') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Start with organization settings, then configure leave and add employees.',
                        )
                    }}
                </p>
            </div>
            <Button as-child>
                <Link :href="setupGuide()">{{ t('Open setup guide') }}</Link>
            </Button>
        </section>

        <form
            class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4"
            @submit.prevent="search"
        >
            <AdminField
                id="employee-search"
                :label="t('Search by name or email')"
                class="min-w-0 flex-1 basis-52"
            >
                <Input
                    id="employee-search"
                    v-model="filters.search"
                    type="search"
                    :placeholder="t('Name or work email')"
                    maxlength="100"
                />
            </AdminField>
            <AdminField id="employee-team" :label="t('Team')" class="min-w-40">
                <AdminSelect id="employee-team" v-model="filters.team">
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
            <AdminField id="employee-position-filter" :label="t('Position')">
                <AdminSelect
                    id="employee-position-filter"
                    v-model="filters.position"
                >
                    <option :value="null">{{ t('All positions') }}</option>
                    <option
                        v-for="position in positions"
                        :key="position.id"
                        :value="position.id"
                    >
                        {{ position.name }}
                    </option>
                </AdminSelect>
            </AdminField>
            <AdminField id="employee-status-filter" :label="t('Status')">
                <AdminSelect
                    id="employee-status-filter"
                    v-model="filters.status"
                >
                    <option :value="null">{{ t('All statuses') }}</option>
                    <option value="active">{{ t('Active') }}</option>
                    <option value="inactive">{{ t('Inactive') }}</option>
                </AdminSelect>
            </AdminField>
            <Button
                variant="outline"
                type="submit"
                :disabled="filters.processing"
                ><Search aria-hidden="true" />{{ t('Search') }}</Button
            >
        </form>

        <details
            class="rounded-xl border bg-card"
            :open="
                selectedViewId !== null ||
                Object.keys(viewForm.errors).length > 0
                    ? true
                    : undefined
            "
        >
            <summary
                class="flex cursor-pointer items-center gap-2 rounded-xl p-4 text-sm font-medium hover:bg-muted/50"
            >
                <Settings2
                    class="size-4 text-muted-foreground"
                    aria-hidden="true"
                />
                {{ t('Saved employee views') }}
            </summary>
            <div class="grid gap-3 border-t p-4">
                <AdminField
                    id="open-employee-view"
                    class="max-w-sm"
                    :label="t('Open view')"
                >
                    <AdminSelect
                        id="open-employee-view"
                        :model-value="selectedViewId"
                        @update:model-value="openView"
                    >
                        <option :value="null">{{ t('Default view') }}</option>
                        <option
                            v-for="view in views"
                            :key="view.id"
                            :value="view.id"
                        >
                            {{ view.name }}
                        </option>
                    </AdminSelect>
                </AdminField>
                <fieldset>
                    <legend class="mb-2 text-sm font-medium">
                        {{ t('Visible columns') }}
                    </legend>
                    <div class="flex flex-wrap gap-3">
                        <label
                            v-for="column in availableColumns"
                            :key="column"
                            class="flex items-center gap-1 text-sm"
                        >
                            <input
                                v-model="columns"
                                :value="column"
                                type="checkbox"
                            />{{ t(columnLabels[column]) }}
                        </label>
                    </div>
                </fieldset>
                <form
                    class="flex flex-wrap items-end gap-3"
                    @submit.prevent="storeView"
                >
                    <AdminField
                        id="employee-view-name"
                        :label="t('View name')"
                        :error="viewForm.errors.name"
                    >
                        <Input
                            id="employee-view-name"
                            v-model="viewForm.name"
                            maxlength="80"
                            required
                        />
                    </AdminField>
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="viewForm.processing"
                        >{{ t('Save view') }}</Button
                    >
                </form>
            </div>
        </details>

        <AdminBulkDelete
            v-model="selected"
            :ids="selectable"
            :url="destroySelected().url"
            field="employee_ids"
            description="This will permanently delete the selected employees and their accounts."
        />
        <div
            v-if="employees.data.length"
            class="overflow-x-auto rounded-xl border bg-card"
        >
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50 text-muted-foreground">
                    <tr>
                        <th scope="col" class="w-10 p-3">
                            <span class="sr-only">{{ t('Selection') }}</span>
                        </th>
                        <th scope="col" class="p-3">{{ t('Employee') }}</th>
                        <th
                            v-if="columns.includes('position')"
                            scope="col"
                            class="p-3"
                        >
                            {{ t('Position') }}
                        </th>
                        <th
                            v-if="columns.includes('teams')"
                            scope="col"
                            class="p-3"
                        >
                            {{ t('Teams') }}
                        </th>
                        <th
                            v-if="columns.includes('role')"
                            scope="col"
                            class="p-3"
                        >
                            {{ t('Role') }}
                        </th>
                        <th
                            v-if="columns.includes('status')"
                            scope="col"
                            class="p-3"
                        >
                            {{ t('Status') }}
                        </th>
                        <th
                            v-if="columns.includes('location')"
                            scope="col"
                            class="p-3"
                        >
                            {{ t('Location') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="employee in employees.data"
                        :key="employee.id"
                        class="border-t transition-colors focus-within:bg-muted/40 hover:bg-muted/40"
                    >
                        <td class="p-3">
                            <input
                                v-if="
                                    employee.user.id !==
                                    page.props.auth.user?.id
                                "
                                v-model="selected"
                                type="checkbox"
                                class="size-4 accent-primary"
                                :value="employee.id"
                                :aria-label="
                                    t('Select :name').replace(
                                        ':name',
                                        employee.user.name,
                                    )
                                "
                            />
                        </td>
                        <td class="p-3">
                            <Link
                                :href="show(employee.id)"
                                class="font-semibold text-primary underline-offset-4 hover:underline"
                                >{{ employee.user.name }}</Link
                            >
                            <p class="text-muted-foreground">
                                {{ employee.user.email }}
                            </p>
                        </td>
                        <td v-if="columns.includes('position')" class="p-3">
                            {{ employee.position?.name ?? '—' }}
                        </td>
                        <td v-if="columns.includes('teams')" class="p-3">
                            <div
                                v-if="employee.teams.length"
                                class="flex flex-wrap gap-1"
                            >
                                <Badge
                                    v-for="team in employee.teams"
                                    :key="team.id"
                                    variant="outline"
                                    >{{ team.name }}</Badge
                                >
                            </div>
                            <span v-else>—</span>
                        </td>
                        <td v-if="columns.includes('role')" class="p-3">
                            {{ t(roleLabels[employee.role]) }}
                        </td>
                        <td v-if="columns.includes('status')" class="p-3">
                            <Badge
                                variant="secondary"
                                :class="
                                    employee.is_active
                                        ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
                                        : 'text-muted-foreground'
                                "
                                >{{
                                    t(
                                        employee.is_active
                                            ? 'Active'
                                            : 'Inactive',
                                    )
                                }}</Badge
                            >
                        </td>
                        <td v-if="columns.includes('location')" class="p-3">
                            {{ employee.location?.name ?? '—' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-else
            class="rounded-xl border bg-card p-5 text-sm text-muted-foreground"
        >
            {{ t('No employees found.') }}
        </p>

        <nav
            v-if="employees.prev_page_url || employees.next_page_url"
            :aria-label="t('Employee list pages')"
            class="flex gap-2"
        >
            <Button v-if="employees.prev_page_url" as-child variant="outline"
                ><Link :href="employees.prev_page_url">{{
                    t('Previous')
                }}</Link></Button
            >
            <Button v-if="employees.next_page_url" as-child variant="outline"
                ><Link :href="employees.next_page_url">{{
                    t('Next')
                }}</Link></Button
            >
        </nav>
    </AdminSection>
</template>
