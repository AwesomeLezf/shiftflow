<script setup lang="ts">
import { Link, useForm, useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AccrualSummary from '@/components/administration/AccrualSummary.vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { index } from '@/routes/administration/leave-policies';
import {
    calculate,
    record,
    show,
} from '@/routes/administration/leave-policies/preview';
import type { LeaveEmployee } from '@/types/leave';
import { unitLabels } from '@/types/leave';
import type { AccrualCalculation, PolicyPool } from '@/types/policies';

const props = defineProps<{
    employees: Pick<LeaveEmployee, 'id' | 'user'>[];
    pools: PolicyPool[];
    today: string;
    recorded: (AccrualCalculation & { employee: LeaveEmployee }) | null;
    recent: {
        id: number;
        as_of: string;
        employee: LeaveEmployee;
        version: { policy: { name: string } };
    }[];
}>();

const { locale, t } = useLocale();
const { formatDate } = useLeaveFormat();
const employeesByName = computed(() =>
    [...props.employees].sort((a, b) =>
        a.user.name.localeCompare(b.user.name, locale.value),
    ),
);
const initial = {
    employee_profile_id:
        props.recorded?.inputs.employee_id ?? (null as number | null),
    leave_type_id: props.recorded?.inputs.pool_id ?? (null as number | null),
    as_of: props.recorded?.inputs.as_of ?? props.today,
    fingerprint: '',
};
const form = useForm(initial);
const request = useHttp<
    typeof initial,
    AccrualCalculation & { fingerprint: string }
>(initial);
const draft = ref<(AccrualCalculation & { fingerprint: string }) | null>(null);
const previewFailed = ref(false);
const result = computed(() => draft.value ?? props.recorded);
const inputKey = () =>
    JSON.stringify([form.employee_profile_id, form.leave_type_id, form.as_of]);

watch(inputKey, () => {
    if (request.processing) {
        request.cancel();
    }
    draft.value = null;
    previewFailed.value = false;
    form.clearErrors();
});

async function preview() {
    const key = inputKey();
    const data = form.data();
    draft.value = null;
    previewFailed.value = false;
    form.clearErrors();
    request.transform(() => data);
    try {
        await request.post(calculate().url, {
            onSuccess: (calculation) => {
                if (key === inputKey()) {
                    draft.value = calculation;
                }
            },
            onError: (errors) => {
                if (key === inputKey()) {
                    form.setError(errors);
                }
            },
        });
    } catch {
        if (key === inputKey()) {
            previewFailed.value = true;
        }
    }
}

function save() {
    if (!draft.value) {
        return;
    }
    form.fingerprint = draft.value.fingerprint;
    form.post(record().url, {
        preserveState: 'errors',
        preserveScroll: true,
        onError: () => {
            draft.value = null;
        },
    });
}
</script>

<template>
    <AdminSection
        :title="t('Accrual preview')"
        section="leave"
        leave-section="policies"
    >
        <template #actions>
            <Button as-child variant="outline"
                ><Link :href="index()">{{ t('Leave policies') }}</Link></Button
            >
        </template>

        <div class="grid max-w-3xl gap-5">
            <form
                v-if="employees.length && pools.length"
                class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5"
                @submit.prevent="preview"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="preview-employee"
                        :label="t('Employee')"
                        :error="form.errors.employee_profile_id"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="preview-employee"
                            v-model="form.employee_profile_id"
                            required
                            :aria-describedby="errorId"
                        >
                            <option :value="null" disabled>
                                {{ t('Choose an employee') }}
                            </option>
                            <option
                                v-for="employee in employeesByName"
                                :key="employee.id"
                                :value="employee.id"
                            >
                                {{ employee.user.name }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        id="preview-pool"
                        :label="t('Balance pool')"
                        :error="form.errors.leave_type_id"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="preview-pool"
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
                    <AdminField
                        id="preview-date"
                        :label="t('Calculate as of')"
                        :error="form.errors.as_of"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="preview-date"
                            v-model="form.as_of"
                            type="date"
                            min="1900-01-01"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                </div>
                <Button
                    type="submit"
                    class="w-fit"
                    :disabled="request.processing || form.processing"
                    >{{
                        t(request.processing ? 'Calculating…' : 'Calculate')
                    }}</Button
                >
                <p
                    v-if="previewFailed"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ t('The preview could not be loaded. Try again.') }}
                </p>
                <InputError :message="form.errors.fingerprint" />
            </form>
            <p
                v-else
                class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
            >
                {{
                    t(
                        'Add a leave policy and an active employee to calculate a preview.',
                    )
                }}
            </p>

            <AccrualSummary
                v-if="result"
                :calculation="result"
                :recorded="draft === null"
            />
            <Button
                v-if="draft"
                type="button"
                class="w-fit"
                :disabled="form.processing || request.processing"
                @click="save"
                >{{ t('Record calculation') }}</Button
            >

            <section
                v-if="recent.length"
                class="grid gap-3 rounded-xl border bg-card p-4 sm:p-5"
            >
                <h2 class="font-semibold">{{ t('Recent calculations') }}</h2>
                <ul class="grid gap-2 text-sm">
                    <li v-for="item in recent" :key="item.id">
                        <Link
                            :href="show({ query: { calculation: item.id } })"
                            class="underline underline-offset-4"
                        >
                            {{ item.employee.user.name }} ·
                            {{ item.version.policy.name }} ·
                            {{ formatDate(item.as_of) }}
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </AdminSection>
</template>
