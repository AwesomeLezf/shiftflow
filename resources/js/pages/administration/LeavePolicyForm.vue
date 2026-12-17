<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AdminField from '@/components/administration/AdminField.vue';
import AdminPagination from '@/components/administration/AdminPagination.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { index as leaveTypes } from '@/routes/administration/leave-types';
import { index, store } from '@/routes/administration/leave-policies';
import { store as storeVersion } from '@/routes/administration/leave-policies/versions';
import type { NamedEntry } from '@/types/administration';
import { unitLabels } from '@/types/leave';
import type { Paginated } from '@/types/leave';
import { frequencyLabels } from '@/types/policies';
import type { LeavePolicy, PolicyPool, PolicyVersion } from '@/types/policies';

const props = defineProps<{
    policy: LeavePolicy | null;
    versions: Paginated<PolicyVersion> | null;
    pools: PolicyPool[];
    teams: NamedEntry[];
    locations: NamedEntry[];
    contractTypes: NamedEntry[];
    today: string;
}>();
const { t } = useLocale();
const { formatDate, formatAmount } = useLeaveFormat();
const source = props.policy?.latest_version;
const form = useForm({
    name: props.policy?.name ?? '',
    leave_type_id: props.policy?.leave_type.id ?? (null as number | null),
    effective_from: props.policy ? '' : props.today,
    priority: source?.priority ?? 0,
    contract_type_id: source?.contract_type_id ?? (null as number | null),
    team_id: source?.team_id ?? (null as number | null),
    location_id: source?.location_id ?? (null as number | null),
    work_percentage: source?.work_percentage ?? '',
    minimum_tenure_months: source?.minimum_tenure_months ?? 0,
    annual_amount: source ? String(source.annual_hundredths / 100) : '',
    frequency: source?.frequency ?? 'monthly',
    prorate_first_year: source?.prorate_first_year ?? true,
    prorate_work_percentage: source?.prorate_work_percentage ?? true,
    carryover_limit: source
        ? String(source.carryover_limit_hundredths / 100)
        : '0',
});

function save() {
    const target = props.policy ? storeVersion(props.policy.id) : store();
    form.post(target.url, { preserveState: 'errors' });
}

function nameFor(options: NamedEntry[], id: number | null) {
    return options.find((option) => option.id === id)?.name ?? t('Any');
}
</script>

<template>
    <AdminSection
        :title="policy?.name ?? t('Add policy')"
        section="leave"
        leave-section="policies"
    >
        <template #actions>
            <Button as-child variant="outline"
                ><Link :href="index()">{{ t('Leave policies') }}</Link></Button
            >
        </template>

        <div
            v-if="pools.length === 0"
            class="grid gap-2 rounded-xl border bg-card p-4"
        >
            <p class="text-sm">
                {{
                    t(
                        'Create a leave type with its own balance before adding a policy.',
                    )
                }}
            </p>
            <Link
                :href="leaveTypes()"
                class="w-fit text-sm underline underline-offset-4"
                >{{ t('Leave types') }}</Link
            >
        </div>
        <form v-else class="grid max-w-3xl gap-5" @submit.prevent="save">
            <section class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5">
                <h2 class="font-semibold">
                    {{ t(policy ? 'Add policy version' : 'Policy setup') }}
                </h2>
                <p v-if="policy" class="text-sm text-muted-foreground">
                    {{ policy.leave_type.name }} ·
                    {{ t(unitLabels[policy.leave_type.unit]) }}
                </p>
                <div v-else class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="policy-name"
                        :label="t('Name')"
                        :error="form.errors.name"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="policy-name"
                            v-model="form.name"
                            required
                            maxlength="255"
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="policy-pool"
                        :label="t('Balance pool')"
                        :error="form.errors.leave_type_id"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="policy-pool"
                            v-model="form.leave_type_id"
                            required
                            :aria-describedby="errorId"
                        >
                            <option :value="null" disabled>
                                {{ t('Choose a balance pool') }}
                            </option>
                            <option
                                v-for="pool in pools"
                                :key="pool.id"
                                :value="pool.id"
                            >
                                {{ pool.name }} · {{ t(unitLabels[pool.unit]) }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="policy-effective"
                        :label="t('Effective from')"
                        :error="form.errors.effective_from"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="policy-effective"
                            v-model="form.effective_from"
                            type="date"
                            min="1900-01-01"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="policy-priority"
                        :label="t('Priority')"
                        :error="form.errors.priority"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="policy-priority"
                            v-model="form.priority"
                            type="number"
                            min="0"
                            max="1000"
                            required
                            :aria-describedby="
                                [errorId, 'policy-priority-help']
                                    .filter(Boolean)
                                    .join(' ')
                            "
                        />
                        <p
                            id="policy-priority-help"
                            class="text-sm text-muted-foreground"
                        >
                            {{
                                t(
                                    'Higher priority wins. When priorities match, the policy created earlier wins.',
                                )
                            }}
                        </p>
                    </AdminField>
                </div>
            </section>

            <section class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5">
                <h2 class="font-semibold">{{ t('Eligibility') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="policy-contract"
                        :label="t('Contract type')"
                        :error="form.errors.contract_type_id"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="policy-contract"
                            v-model="form.contract_type_id"
                            :aria-describedby="errorId"
                        >
                            <option :value="null">{{ t('Any') }}</option>
                            <option
                                v-for="entry in contractTypes"
                                :key="entry.id"
                                :value="entry.id"
                            >
                                {{ entry.name }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="policy-team"
                        :label="t('Team')"
                        :error="form.errors.team_id"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="policy-team"
                            v-model="form.team_id"
                            :aria-describedby="errorId"
                        >
                            <option :value="null">{{ t('Any') }}</option>
                            <option
                                v-for="entry in teams"
                                :key="entry.id"
                                :value="entry.id"
                            >
                                {{ entry.name }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="policy-location"
                        :label="t('Location')"
                        :error="form.errors.location_id"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="policy-location"
                            v-model="form.location_id"
                            :aria-describedby="errorId"
                        >
                            <option :value="null">{{ t('Any') }}</option>
                            <option
                                v-for="entry in locations"
                                :key="entry.id"
                                :value="entry.id"
                            >
                                {{ entry.name }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="policy-work-percentage"
                        :label="t('Matching work percentage')"
                        :error="form.errors.work_percentage"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="policy-work-percentage"
                            v-model="form.work_percentage"
                            type="number"
                            min="1"
                            max="100"
                            :placeholder="t('Any')"
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="policy-tenure"
                        :label="t('Minimum tenure in months')"
                        :error="form.errors.minimum_tenure_months"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="policy-tenure"
                            v-model="form.minimum_tenure_months"
                            type="number"
                            min="0"
                            max="1200"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                </div>
            </section>

            <section class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5">
                <h2 class="font-semibold">{{ t('Accrual rules') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="policy-allowance"
                        :label="t('Annual allowance')"
                        :error="form.errors.annual_amount"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="policy-allowance"
                            v-model="form.annual_amount"
                            inputmode="decimal"
                            maxlength="9"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="policy-frequency"
                        :label="t('Grant frequency')"
                        :error="form.errors.frequency"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="policy-frequency"
                            v-model="form.frequency"
                            :aria-describedby="errorId"
                        >
                            <option
                                v-for="(label, value) in frequencyLabels"
                                :key="value"
                                :value="value"
                            >
                                {{ t(label) }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="policy-carryover"
                        :label="t('Carryover limit')"
                        :error="form.errors.carryover_limit"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="policy-carryover"
                            v-model="form.carryover_limit"
                            inputmode="decimal"
                            maxlength="9"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                </div>
                <AdminField
                    id="policy-first-year"
                    :label="t('Prorate the first year')"
                    :error="form.errors.prorate_first_year"
                    v-slot="{ errorId }"
                >
                    <input
                        id="policy-first-year"
                        v-model="form.prorate_first_year"
                        type="checkbox"
                        class="size-4 accent-primary"
                        :aria-describedby="errorId"
                    />
                </AdminField>
                <AdminField
                    id="policy-prorate-work"
                    :label="t('Prorate by work percentage')"
                    :error="form.errors.prorate_work_percentage"
                    v-slot="{ errorId }"
                >
                    <input
                        id="policy-prorate-work"
                        v-model="form.prorate_work_percentage"
                        type="checkbox"
                        class="size-4 accent-primary"
                        :aria-describedby="errorId"
                    />
                </AdminField>
                <Button
                    type="submit"
                    class="w-fit"
                    :disabled="form.processing"
                    >{{ t('Save version') }}</Button
                >
            </section>
        </form>

        <section v-if="versions" class="grid max-w-3xl gap-3">
            <h2 class="font-semibold">{{ t('Policy versions') }}</h2>
            <details
                v-for="version in versions.data"
                :key="version.id"
                class="rounded-xl border bg-card p-4 text-sm"
            >
                <summary class="cursor-pointer font-medium">
                    {{ formatDate(version.effective_from) }} ·
                    {{ t(frequencyLabels[version.frequency]) }} ·
                    {{ formatAmount(version.annual_hundredths) }}
                </summary>
                <dl class="mt-3 grid gap-2 sm:grid-cols-2">
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Priority') }}
                        </dt>
                        <dd>{{ version.priority }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Contract type') }}
                        </dt>
                        <dd>
                            {{
                                nameFor(contractTypes, version.contract_type_id)
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">{{ t('Team') }}</dt>
                        <dd>{{ nameFor(teams, version.team_id) }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Location') }}
                        </dt>
                        <dd>{{ nameFor(locations, version.location_id) }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Matching work percentage') }}
                        </dt>
                        <dd>{{ version.work_percentage ?? t('Any') }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Minimum tenure in months') }}
                        </dt>
                        <dd>{{ version.minimum_tenure_months }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Carryover limit') }}
                        </dt>
                        <dd>
                            {{
                                formatAmount(version.carryover_limit_hundredths)
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Prorate the first year') }}
                        </dt>
                        <dd>
                            {{ t(version.prorate_first_year ? 'Yes' : 'No') }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Prorate by work percentage') }}
                        </dt>
                        <dd>
                            {{
                                t(
                                    version.prorate_work_percentage
                                        ? 'Yes'
                                        : 'No',
                                )
                            }}
                        </dd>
                    </div>
                </dl>
            </details>
            <AdminPagination
                :pages="versions"
                :label="t('Policy version pages')"
            />
        </section>
    </AdminSection>
</template>
