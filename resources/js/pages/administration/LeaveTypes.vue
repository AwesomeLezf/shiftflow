<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AdminBulkDelete from '@/components/administration/AdminBulkDelete.vue';
import AdminDeleteButton from '@/components/administration/AdminDeleteButton.vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Checkbox } from '@/components/ui/checkbox';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { index as balances } from '@/routes/administration/balances';
import {
    destroy,
    destroySelected,
    store,
    update,
} from '@/routes/administration/leave-types';
import type { NamedEntry } from '@/types/administration';
import { balanceLabels, unitLabels } from '@/types/leave';
import type { BalanceMode, LeaveType, LeaveUnit } from '@/types/leave';

const props = defineProps<{
    leaveTypes: LeaveType[];
    contractTypes: NamedEntry[];
}>();
const { t } = useLocale();
const { formatAmount } = useLeaveFormat();
const selected = ref<number[]>([]);
const selectable = computed(() => props.leaveTypes.map((item) => item.id));
const editing = ref<number | null>(null);
const selectedEntry = computed(() =>
    props.leaveTypes.find((entry) => entry.id === editing.value),
);
const form = useForm<{
    name: string;
    description: string;
    unit: LeaveUnit;
    balance_mode: BalanceMode;
    balance_source_id: number | null;
    annual_amount: string;
    prorate_first_year: boolean;
    availability: LeaveType['availability'];
    contract_type_ids: number[];
    show_name_in_team_calendar: boolean;
}>({
    name: '',
    description: '',
    unit: 'days',
    balance_mode: 'own',
    balance_source_id: null,
    annual_amount: '',
    prorate_first_year: true,
    availability: 'everyone',
    contract_type_ids: [],
    show_name_in_team_calendar: false,
});
const sources = computed(() =>
    props.leaveTypes.filter(
        (type) =>
            type.id !== editing.value &&
            type.balance_mode === 'own' &&
            type.unit === form.unit,
    ),
);
const contractError = computed(
    () =>
        form.errors.contract_type_ids ??
        Object.entries(form.errors).find(([key]) =>
            key.startsWith('contract_type_ids.'),
        )?.[1],
);

watch(sources, (options) => {
    if (!options.some((type) => type.id === form.balance_source_id)) {
        form.balance_source_id = null;
    }
});

function edit(type?: LeaveType) {
    editing.value = type?.id ?? null;
    form.name = type?.name ?? '';
    form.description = type?.description ?? '';
    form.unit = type?.unit ?? 'days';
    form.balance_mode = type?.balance_mode ?? 'own';
    form.balance_source_id = type?.balance_source_id ?? null;
    form.annual_amount =
        type?.annual_allowance_hundredths == null
            ? ''
            : String(type.annual_allowance_hundredths / 100);
    form.prorate_first_year = type?.prorate_first_year ?? true;
    form.availability = type?.availability ?? 'everyone';
    form.contract_type_ids =
        type?.eligible_contract_types.map(({ id }) => id) ?? [];
    form.show_name_in_team_calendar = type?.show_name_in_team_calendar ?? false;
    form.clearErrors();
}

watch(
    () => selectedEntry.value?.id,
    (id) => {
        if (id === undefined && editing.value !== null) edit();
    },
);

function save() {
    const options = { preserveScroll: true, onSuccess: () => edit() };
    if (editing.value === null) {
        form.post(store().url, options);
    } else {
        form.patch(update(editing.value).url, options);
    }
}
</script>

<template>
    <AdminSection
        :title="t('Leave types')"
        :description="t('Configure absence types and the balances they use.')"
    >
        <div
            class="grid items-start gap-5 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]"
        >
            <div class="grid min-w-0 gap-3">
                <AdminBulkDelete
                    v-model="selected"
                    :ids="selectable"
                    :url="destroySelected().url"
                />
                <ul
                    v-if="leaveTypes.length"
                    class="divide-y rounded-xl border bg-card"
                >
                    <li
                        v-for="type in leaveTypes"
                        :key="type.id"
                        class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-2 p-4"
                    >
                        <input
                            v-model="selected"
                            type="checkbox"
                            class="mt-1 size-4 accent-primary"
                            :id="`type-select-${type.id}`"
                            :value="type.id"
                            :aria-label="
                                t('Select :name').replace(':name', type.name)
                            "
                        />
                        <div class="min-w-0 wrap-anywhere">
                            <label
                                :for="`type-select-${type.id}`"
                                class="font-medium"
                                >{{ type.name }}</label
                            >
                            <p
                                v-if="type.description"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                {{ type.description }}
                            </p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <Badge variant="outline">{{
                                    t(unitLabels[type.unit])
                                }}</Badge>
                                <Badge variant="secondary">{{
                                    t(balanceLabels[type.balance_mode])
                                }}</Badge>
                                <span
                                    v-if="type.balance_source"
                                    class="text-sm text-muted-foreground"
                                    >{{ type.balance_source.name }}</span
                                >
                                <span
                                    v-if="
                                        type.annual_allowance_hundredths !==
                                        null
                                    "
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ t('Annual allowance') }} ·
                                    {{
                                        formatAmount(
                                            type.annual_allowance_hundredths,
                                        )
                                    }}
                                </span>
                                <span
                                    v-if="
                                        type.availability === 'contract_types'
                                    "
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ t('Available to') }} ·
                                    {{
                                        type.eligible_contract_types
                                            .map(({ name }) => name)
                                            .join(', ')
                                    }}
                                </span>
                            </div>
                        </div>
                        <div class="flex shrink-0 flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                :aria-label="t('Edit') + ' ' + type.name"
                                @click="edit(type)"
                                >{{ t('Edit') }}</Button
                            >
                        </div>
                    </li>
                </ul>
                <p
                    v-else
                    class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
                >
                    {{ t('No leave types yet.') }}
                </p>
            </div>

            <form
                class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5"
                @submit.prevent="save"
            >
                <h2 class="font-semibold">
                    {{
                        t(
                            editing === null
                                ? 'Add leave type'
                                : 'Edit leave type',
                        )
                    }}
                </h2>
                <AdminField
                    id="leave-name"
                    :label="t('Leave type name')"
                    :error="form.errors.name"
                    v-slot="{ errorId }"
                >
                    <Input
                        id="leave-name"
                        v-model="form.name"
                        required
                        maxlength="255"
                        :aria-describedby="errorId"
                    />
                </AdminField>
                <AdminField
                    id="leave-description"
                    :label="t('Description')"
                    :error="form.errors.description"
                    v-slot="{ errorId }"
                >
                    <textarea
                        id="leave-description"
                        v-model="form.description"
                        rows="3"
                        maxlength="1000"
                        :aria-describedby="errorId"
                        class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-ring"
                    />
                </AdminField>
                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="leave-unit"
                        :label="t('Unit')"
                        :error="form.errors.unit"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="leave-unit"
                            v-model="form.unit"
                            :aria-describedby="errorId"
                        >
                            <option
                                v-for="(label, unit) in unitLabels"
                                :key="unit"
                                :value="unit"
                            >
                                {{ t(label) }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="leave-mode"
                        :label="t('Balance mode')"
                        :error="form.errors.balance_mode"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="leave-mode"
                            v-model="form.balance_mode"
                            :aria-describedby="errorId"
                        >
                            <option
                                v-for="(label, mode) in balanceLabels"
                                :key="mode"
                                :value="mode"
                            >
                                {{ t(label) }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                </div>
                <AdminField
                    id="leave-availability"
                    :label="t('Available to')"
                    :error="form.errors.availability"
                    v-slot="{ errorId }"
                >
                    <AdminSelect
                        id="leave-availability"
                        v-model="form.availability"
                        :aria-describedby="errorId"
                    >
                        <option value="everyone">
                            {{ t('All employees') }}
                        </option>
                        <option
                            value="contract_types"
                            :disabled="!contractTypes.length"
                        >
                            {{ t('Selected contract types') }}
                        </option>
                    </AdminSelect>
                    <p
                        v-if="!contractTypes.length"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                'Add a contract type to limit access to this leave type.',
                            )
                        }}
                    </p>
                </AdminField>
                <fieldset
                    v-if="form.availability === 'contract_types'"
                    class="grid gap-2"
                >
                    <legend class="mb-2 text-sm font-medium">
                        {{ t('Contract types') }}
                    </legend>
                    <label
                        v-for="contract in contractTypes"
                        :key="contract.id"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.contract_type_ids"
                            type="checkbox"
                            :value="contract.id"
                            :aria-describedby="
                                contractError
                                    ? 'leave-contract-error'
                                    : undefined
                            "
                        />
                        {{ contract.name }}
                    </label>
                    <InputError
                        id="leave-contract-error"
                        :message="contractError"
                    />
                </fieldset>
                <AdminField
                    v-if="form.balance_mode === 'own'"
                    id="leave-annual-amount"
                    :label="t('Default annual allowance')"
                    :error="form.errors.annual_amount"
                    v-slot="{ errorId }"
                >
                    <Input
                        id="leave-annual-amount"
                        v-model="form.annual_amount"
                        inputmode="decimal"
                        maxlength="9"
                        :required="
                            editing === null ||
                            selectedEntry?.annual_allowance_hundredths != null
                        "
                        :aria-describedby="errorId ?? 'leave-allowance-help'"
                    />
                    <p
                        id="leave-allowance-help"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                'Each eligible employee receives their own allowance.',
                            )
                        }}
                        <Link
                            :href="balances()"
                            class="text-primary underline underline-offset-4"
                        >
                            {{ t('Adjust an individual balance') }}
                        </Link>
                    </p>
                </AdminField>
                <AdminField
                    v-else-if="form.balance_mode === 'shared'"
                    id="leave-source"
                    :label="t('Balance pool')"
                    :error="form.errors.balance_source_id"
                    v-slot="{ errorId }"
                >
                    <AdminSelect
                        id="leave-source"
                        v-model="form.balance_source_id"
                        required
                        :aria-describedby="errorId"
                    >
                        <option :value="null" disabled>
                            {{ t('Choose a balance pool') }}
                        </option>
                        <option
                            v-for="type in sources"
                            :key="type.id"
                            :value="type.id"
                        >
                            {{ type.name }}
                        </option>
                    </AdminSelect>
                    <p
                        v-if="!sources.length"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                'Create a type with its own balance in this unit first.',
                            )
                        }}
                    </p>
                </AdminField>
                <div v-if="form.balance_mode === 'own'" class="grid gap-1">
                    <label class="flex items-center gap-2 text-sm font-medium">
                        <input
                            v-model="form.prorate_first_year"
                            type="checkbox"
                            aria-describedby="leave-proration-help"
                        />
                        {{ t('Prorate the allowance from the hire date') }}
                    </label>
                    <p
                        id="leave-proration-help"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                form.prorate_first_year
                                    ? 'In the first year, the allowance covers the portion of the year after hiring.'
                                    : 'The full annual allowance is available from the hire date.',
                            )
                        }}
                    </p>
                    <InputError :message="form.errors.prorate_first_year" />
                </div>
                <AdminField
                    id="calendar-show-type"
                    :label="t('Show approved leave type in team calendar')"
                    :error="form.errors.show_name_in_team_calendar"
                    v-slot="{ errorId }"
                >
                    <Checkbox
                        id="calendar-show-type"
                        :model-value="form.show_name_in_team_calendar"
                        :aria-describedby="errorId"
                        @update:model-value="
                            form.show_name_in_team_calendar = $event === true
                        "
                    />
                </AdminField>
                <div class="flex flex-wrap gap-2">
                    <Button
                        type="submit"
                        :disabled="
                            form.processing ||
                            (form.availability === 'contract_types' &&
                                form.contract_type_ids.length === 0) ||
                            (form.balance_mode === 'shared' &&
                                form.balance_source_id === null)
                        "
                        >{{ t('Save changes') }}</Button
                    >
                    <Button
                        v-if="editing !== null"
                        type="button"
                        variant="outline"
                        @click="edit()"
                        >{{ t('Cancel') }}</Button
                    >
                    <AdminDeleteButton
                        class-name="ms-auto"
                        v-if="selectedEntry"
                        :key="selectedEntry.id"
                        :name="selectedEntry.name"
                        :url="destroy(selectedEntry.id).url"
                    />
                </div>
            </form>
        </div>
    </AdminSection>
</template>
