<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import AdminDeleteButton from '@/components/administration/AdminDeleteButton.vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { show as hrProfile } from '@/routes/hr-profile';
import { index as balances } from '@/routes/administration/balances';
import {
    destroy,
    index,
    store,
    update,
} from '@/routes/administration/employees';
import { roleLabels } from '@/types/administration';
import type { Employee, Location, NamedEntry } from '@/types/administration';

const props = defineProps<{
    employee: Employee | null;
    positions: NamedEntry[];
    locations: Location[];
    contractTypes: NamedEntry[];
    holidayCalendars: NamedEntry[];
    teams: NamedEntry[];
}>();

const { t } = useLocale();
const page = usePage();
const form = useForm({
    name: props.employee?.user.name ?? '',
    email: props.employee?.user.email ?? '',
    role: props.employee?.role ?? 'employee',
    is_active: props.employee?.is_active === false ? '0' : '1',
    position_id: props.employee?.position_id ?? null,
    location_id: props.employee?.location_id ?? null,
    holiday_calendar_id: props.employee?.holiday_calendar_id ?? null,
    contract_type_id: props.employee?.contract_type_id ?? null,
    hired_on: props.employee?.hired_on ?? '',
    work_percentage: props.employee?.work_percentage ?? 100,
    work_phone: props.employee?.work_phone ?? '',
    birthday_month_day: props.employee?.birthday_month_day ?? '',
    team_ids: props.employee?.teams.map((team) => team.id) ?? [],
});

function save() {
    if (props.employee) {
        form.patch(update(props.employee.id).url, {
            preserveScroll: true,
            preserveState: 'errors',
        });
    } else {
        form.post(store().url, { preserveState: 'errors' });
    }
}
</script>

<template>
    <AdminSection :title="employee?.user.name ?? t('Add employee')">
        <template #actions>
            <Button v-if="employee" variant="outline" as-child
                ><Link :href="hrProfile(employee.id)">{{
                    t('HR profile')
                }}</Link></Button
            >
            <Button v-if="employee" variant="outline" as-child>
                <Link :href="balances({ query: { employee: employee.id } })">{{
                    t('Balances')
                }}</Link>
            </Button>
            <Button variant="outline" as-child
                ><Link :href="index()">{{
                    t('Back to employees')
                }}</Link></Button
            >
        </template>

        <form class="grid max-w-3xl gap-5" @submit.prevent="save">
            <section class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5">
                <h2 class="font-semibold">{{ t('Account') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="name"
                        :label="t('Name')"
                        :error="form.errors.name"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="name"
                            v-model="form.name"
                            required
                            maxlength="255"
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="email"
                        :label="t('Email')"
                        :error="form.errors.email"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="email"
                            v-model="form.email"
                            type="email"
                            required
                            maxlength="255"
                            :aria-describedby="
                                errorId
                                    ? errorId + ' employee-email-hint'
                                    : 'employee-email-hint'
                            "
                        />
                        <p
                            id="employee-email-hint"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                t(
                                    'Used for sign-in and shown in the employee directory.',
                                )
                            }}
                        </p>
                    </AdminField>
                    <AdminField
                        id="work-phone"
                        :label="t('Phone')"
                        :error="form.errors.work_phone"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="work-phone"
                            v-model="form.work_phone"
                            type="tel"
                            maxlength="40"
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="role"
                        :label="t('Role')"
                        :error="form.errors.role"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="role"
                            v-model="form.role"
                            :aria-describedby="errorId"
                        >
                            <option
                                v-for="(label, role) in roleLabels"
                                :key="role"
                                :value="role"
                            >
                                {{ t(label) }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="status"
                        :label="t('Status')"
                        :error="form.errors.is_active"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="status"
                            v-model="form.is_active"
                            :aria-describedby="errorId"
                        >
                            <option value="1">{{ t('Active') }}</option>
                            <option value="0">{{ t('Inactive') }}</option>
                        </AdminSelect>
                    </AdminField>
                </div>
                <p v-if="!employee" class="text-sm text-muted-foreground">
                    {{
                        t(
                            'The employee sets their first password using the password reset link on the sign-in page.',
                        )
                    }}
                </p>
            </section>

            <section class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5">
                <h2 class="font-semibold">{{ t('Employment') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="position"
                        :label="t('Position')"
                        :error="form.errors.position_id"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="position"
                            v-model="form.position_id"
                            :aria-describedby="errorId"
                        >
                            <option :value="null">{{ t('Unassigned') }}</option>
                            <option
                                v-for="position in positions"
                                :key="position.id"
                                :value="position.id"
                            >
                                {{ position.name }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="location"
                        :label="t('Location')"
                        :error="form.errors.location_id"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="location"
                            v-model="form.location_id"
                            :aria-describedby="errorId"
                        >
                            <option :value="null">{{ t('Unassigned') }}</option>
                            <option
                                v-for="location in locations"
                                :key="location.id"
                                :value="location.id"
                            >
                                {{ location.name }} ({{ location.timezone }})
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="employee-holiday-calendar"
                        :label="t('Holiday calendar')"
                        :error="form.errors.holiday_calendar_id"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="employee-holiday-calendar"
                            v-model="form.holiday_calendar_id"
                            :aria-describedby="errorId"
                        >
                            <option :value="null">
                                {{ t('Use location calendar') }}
                            </option>
                            <option
                                v-for="calendar in holidayCalendars"
                                :key="calendar.id"
                                :value="calendar.id"
                            >
                                {{ calendar.name }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="contract"
                        :label="t('Contract type')"
                        :error="form.errors.contract_type_id"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="contract"
                            v-model="form.contract_type_id"
                            :aria-describedby="errorId"
                        >
                            <option :value="null">{{ t('Unassigned') }}</option>
                            <option
                                v-for="contract in contractTypes"
                                :key="contract.id"
                                :value="contract.id"
                            >
                                {{ contract.name }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="employee-birthday"
                        :label="t('Birthday (MM-DD)')"
                        :error="form.errors.birthday_month_day"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="employee-birthday"
                            v-model="form.birthday_month_day"
                            placeholder="04-17"
                            maxlength="5"
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="hired-on"
                        :label="t('Hire date')"
                        :error="form.errors.hired_on"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="hired-on"
                            v-model="form.hired_on"
                            type="date"
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="work-percentage"
                        :label="t('Work percentage')"
                        :error="form.errors.work_percentage"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="work-percentage"
                            v-model="form.work_percentage"
                            type="number"
                            min="1"
                            max="100"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                </div>
                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">
                        {{ t('Teams') }}
                    </legend>
                    <label
                        v-for="team in teams"
                        :key="team.id"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.team_ids"
                            type="checkbox"
                            class="size-4 accent-primary"
                            :value="team.id"
                        />
                        {{ team.name }}
                        <Badge
                            v-if="
                                employee?.teams.some(
                                    (item) =>
                                        item.id === team.id &&
                                        item.pivot.is_manager,
                                )
                            "
                            variant="secondary"
                            >{{ t('Team manager') }}</Badge
                        >
                    </label>
                    <p
                        v-if="!teams.length"
                        class="text-sm text-muted-foreground"
                    >
                        {{ t('No teams yet.') }}
                    </p>
                    <InputError :message="form.errors.team_ids" />
                    <InputError
                        v-for="(error, key) in form.errors"
                        v-show="String(key).startsWith('team_ids.')"
                        :key="key"
                        :message="error"
                    />
                </fieldset>
            </section>

            <div class="flex flex-wrap gap-2">
                <Button type="submit" :disabled="form.processing">{{
                    t(employee ? 'Save changes' : 'Create account')
                }}</Button>
                <Button v-if="employee" variant="outline" as-child>
                    <Link :href="index()">{{ t('Cancel') }}</Link>
                </Button>
                <AdminDeleteButton
                    class-name="ms-auto"
                    v-if="
                        employee &&
                        employee.user.id !== page.props.auth.user?.id
                    "
                    :name="employee.user.name"
                    :url="destroy(employee.id).url"
                    description="This will permanently delete this employee and their account."
                />
            </div>
        </form>
    </AdminSection>
</template>
