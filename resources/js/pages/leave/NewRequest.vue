<script setup lang="ts">
import { Head, Link, useForm, useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import RequestSummary from '@/components/leave/RequestSummary.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { dashboard } from '@/routes';
import { preview, store } from '@/routes/leave-requests';
import { unitLabels } from '@/types/leave';
import type { LeaveRequestSummary, LeaveType } from '@/types/leave';

const props = defineProps<{
    leaveTypes: Pick<LeaveType, 'id' | 'name' | 'description' | 'unit'>[];
    minutesPerWorkday: number;
    substitutes: { id: number; name: string }[];
}>();
const { t } = useLocale();
const initial = {
    leave_type_id: null as number | null,
    starts_on: '',
    ends_on: '',
    minutes_per_day: '' as string | number,
    substitute_profile_id: null as number | null,
};
const form = useForm(initial);
const check = useHttp<typeof initial, LeaveRequestSummary>(initial);
const summary = ref<LeaveRequestSummary | null>(null);
const previewFailed = ref(false);
const type = computed(() =>
    props.leaveTypes.find((item) => item.id === form.leave_type_id),
);

watch(
    () => form.leave_type_id,
    () => {
        if (type.value?.unit !== 'hours') {
            form.minutes_per_day = '';
        }
    },
);

watch(
    () => form.data(),
    () => {
        if (check.processing) {
            check.cancel();
        }
        summary.value = null;
        previewFailed.value = false;
        form.clearErrors();
    },
);

async function previewRequest() {
    const data = form.data();
    const snapshot = JSON.stringify(data);
    form.clearErrors();
    previewFailed.value = false;
    summary.value = null;
    check.transform(() => data);

    const isCurrent = () => snapshot === JSON.stringify(form.data());

    try {
        await check.post(preview().url, {
            onSuccess: (result) => {
                if (isCurrent()) {
                    summary.value = result;
                }
            },
            onError: (errors) => {
                if (isCurrent()) {
                    form.setError(errors);
                }
            },
        });
    } catch {
        if (isCurrent()) {
            previewFailed.value = true;
        }
    }
}

function submit() {
    if (summary.value) {
        form.post(store().url, {
            onError: () => {
                summary.value = null;
            },
        });
    }
}
</script>

<template>
    <Head :title="t('New request')" />
    <section class="grid max-w-3xl gap-5 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ t('New request') }}</h1>
            <Button as-child variant="outline"
                ><Link :href="dashboard()">{{
                    t('Back to overview')
                }}</Link></Button
            >
        </header>

        <p
            v-if="!leaveTypes.length"
            class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
        >
            {{ t('No leave types are available. Contact your administrator.') }}
        </p>

        <form v-else class="grid gap-4" @submit.prevent="submit">
            <div class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5">
                <AdminField
                    id="request-type"
                    :label="t('Leave type')"
                    :error="form.errors.leave_type_id"
                    v-slot="{ errorId }"
                >
                    <AdminSelect
                        id="request-type"
                        v-model="form.leave_type_id"
                        required
                        :aria-describedby="errorId"
                    >
                        <option :value="null" disabled>
                            {{ t('Choose a leave type') }}
                        </option>
                        <option
                            v-for="item in leaveTypes"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }} · {{ t(unitLabels[item.unit]) }}
                        </option>
                    </AdminSelect>
                    <p
                        v-if="type?.description"
                        class="text-sm text-muted-foreground"
                    >
                        {{ type.description }}
                    </p>
                </AdminField>
                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="request-start"
                        :label="t('Start date')"
                        :error="form.errors.starts_on"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="request-start"
                            v-model="form.starts_on"
                            type="date"
                            min="1900-01-01"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="request-end"
                        :label="t('End date')"
                        :error="form.errors.ends_on"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="request-end"
                            v-model="form.ends_on"
                            type="date"
                            :min="form.starts_on || '1900-01-01'"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                </div>
                <AdminField
                    v-if="type?.unit === 'hours'"
                    id="request-minutes"
                    :label="t('Minutes of leave per working day')"
                    :error="form.errors.minutes_per_day"
                    v-slot="{ errorId }"
                >
                    <Input
                        id="request-minutes"
                        v-model="form.minutes_per_day"
                        type="number"
                        min="1"
                        :max="minutesPerWorkday"
                        :placeholder="String(minutesPerWorkday)"
                        :aria-describedby="
                            [errorId, 'request-minutes-help']
                                .filter(Boolean)
                                .join(' ')
                        "
                    />
                    <p
                        id="request-minutes-help"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                'Leave this field empty to request the full workday.',
                            )
                        }}
                    </p>
                </AdminField>

                <AdminField
                    v-if="substitutes.length"
                    id="request-substitute"
                    :label="t('Substitute')"
                    :error="form.errors.substitute_profile_id"
                    v-slot="{ errorId }"
                >
                    <AdminSelect
                        id="request-substitute"
                        v-model="form.substitute_profile_id"
                        :aria-describedby="errorId"
                    >
                        <option :value="null">{{ t('No substitute') }}</option>
                        <option
                            v-for="candidate in substitutes"
                            :key="candidate.id"
                            :value="candidate.id"
                        >
                            {{ candidate.name }}
                        </option>
                    </AdminSelect>
                </AdminField>

                <Button
                    type="button"
                    class="w-fit"
                    variant="outline"
                    :disabled="
                        check.processing ||
                        form.processing ||
                        !form.leave_type_id ||
                        !form.starts_on ||
                        !form.ends_on
                    "
                    @click="previewRequest"
                >
                    {{
                        t(check.processing ? 'Calculating…' : 'Preview request')
                    }}
                </Button>
                <p
                    v-if="previewFailed"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ t('The preview could not be loaded. Try again.') }}
                </p>
            </div>

            <RequestSummary v-if="summary" :summary="summary" />
            <Button
                v-if="summary"
                type="submit"
                class="w-fit"
                :disabled="form.processing || check.processing"
                >{{ t('Submit request') }}</Button
            >
        </form>
    </section>
</template>
