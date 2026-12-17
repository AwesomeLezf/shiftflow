<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { create, index, show } from '@/routes/administration/employees';
import { roleLabels } from '@/types/administration';
import type { Employee, NamedEntry } from '@/types/administration';

const props = defineProps<{
    employees: {
        data: Employee[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    teams: NamedEntry[];
    filters: { search: string; team: number | null };
}>();

const { t } = useLocale();
const filters = useForm({ ...props.filters });

function search() {
    filters.get(index().url, { replace: true, preserveState: true });
}
</script>

<template>
    <AdminSection :title="t('Employees')" section="employees">
        <template #actions>
            <Button as-child
                ><Link :href="create()">{{ t('Add employee') }}</Link></Button
            >
        </template>

        <form class="flex flex-wrap items-end gap-3" @submit.prevent="search">
            <AdminField
                id="employee-search"
                :label="t('Search by name or email')"
                class="min-w-52 flex-1"
            >
                <Input
                    id="employee-search"
                    v-model="filters.search"
                    type="search"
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
            <Button
                variant="outline"
                type="submit"
                :disabled="filters.processing"
                >{{ t('Search') }}</Button
            >
        </form>

        <div
            v-if="employees.data.length"
            class="overflow-x-auto rounded-xl border bg-card"
        >
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50 text-muted-foreground">
                    <tr>
                        <th scope="col" class="p-3">{{ t('Employee') }}</th>
                        <th scope="col" class="p-3">{{ t('Position') }}</th>
                        <th scope="col" class="p-3">{{ t('Teams') }}</th>
                        <th scope="col" class="p-3">{{ t('Role') }}</th>
                        <th scope="col" class="p-3">{{ t('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="employee in employees.data"
                        :key="employee.id"
                        class="border-t"
                    >
                        <td class="p-3">
                            <Link
                                :href="show(employee.id)"
                                class="font-medium underline underline-offset-4"
                                >{{ employee.user.name }}</Link
                            >
                            <p class="text-muted-foreground">
                                {{ employee.user.email }}
                            </p>
                        </td>
                        <td class="p-3">
                            {{ employee.position?.name ?? '—' }}
                        </td>
                        <td class="p-3">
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
                        <td class="p-3">{{ t(roleLabels[employee.role]) }}</td>
                        <td class="p-3">
                            <Badge variant="secondary">{{
                                t(employee.is_active ? 'Active' : 'Inactive')
                            }}</Badge>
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
