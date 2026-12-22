<script setup lang="ts">
import { Head, Link, useForm, useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import InputError from '@/components/InputError.vue';
import RequestSummary from '@/components/leave/RequestSummary.vue';
import { Button } from '@/components/ui/button';
import DatePicker from '@/components/DatePicker.vue';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { dashboard } from '@/routes';
import { preview, store } from '@/routes/leave-requests';
import { unitLabels } from '@/types/leave';
import type {
    LeaveRequestSummary,
    LeaveType,
    RequestReasonMode,
} from '@/types/leave';

const props = defineProps<{
    leaveTypes: (Pick<LeaveType, 'id' | 'name' | 'description' | 'unit'> & {
        request_reason_mode: RequestReasonMode;
        allow_request_attachments: boolean;
    })[];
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
    reason: '',
    attachments: [] as File[],
    request_rules: '',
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
        if (type.value?.request_reason_mode === 'hidden') {
            form.reason = '';
        }
        if (!type.value?.allow_request_attachments) {
            form.attachments = [];
        }
        if (type.value?.unit !== 'hours') {
            form.minutes_per_day = '';
        }
    },
);

watch(
    () => form.starts_on,
    (start) => {
        if (form.ends_on && form.ends_on < start) form.ends_on = '';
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
    check.transform(() => ({ ...data, attachments: [] }));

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

function selectFiles(event: Event) {
    if (event.target instanceof HTMLInputElement) {
        form.attachments = Array.from(event.target.files ?? []);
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
    <Head :title="t('Request time off')" />
    <section class="mx-auto grid w-full max-w-6xl gap-6 p-4 sm:p-6 lg:p-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div class="grid gap-1">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    {{ t('Request time off') }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Check what will come out of your balance before you submit.',
                        )
                    }}
                </p>
            </div>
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

        <form
            v-else
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]"
            @submit.prevent="submit"
        >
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
                        <DatePicker
                            id="request-start"
                            v-model="form.starts_on"
                            min="1900-01-01"
                            :error-id="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="request-end"
                        :label="t('End date')"
                        :error="form.errors.ends_on"
                        v-slot="{ errorId }"
                    >
                        <DatePicker
                            id="request-end"
                            v-model="form.ends_on"
                            :min="form.starts_on || '1900-01-01'"
                            :error-id="errorId"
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

                <AdminField
                    v-if="type && type.request_reason_mode !== 'hidden'"
                    id="request-reason"
                    :label="
                        t(
                            type.request_reason_mode === 'required'
                                ? 'Reason (required)'
                                : 'Reason (optional)',
                        )
                    "
                    :error="form.errors.reason"
                    v-slot="{ errorId }"
                >
                    <textarea
                        id="request-reason"
                        v-model="form.reason"
                        class="rounded-md border bg-background p-2 text-sm"
                        maxlength="1000"
                        rows="3"
                        :required="type.request_reason_mode === 'required'"
                        :aria-describedby="errorId"
                    />
                </AdminField>
                <AdminField
                    v-if="type?.allow_request_attachments"
                    id="request-attachments"
                    :label="t('Attachments (optional)')"
                    :error="form.errors.attachments"
                    v-slot="{ errorId }"
                >
                    <Input
                        id="request-attachments"
                        type="file"
                        multiple
                        accept=".pdf,.jpg,.jpeg,.png"
                        :aria-describedby="
                            [errorId, 'request-attachments-hint']
                                .filter(Boolean)
                                .join(' ')
                        "
                        @change="selectFiles"
                    />
                    <p
                        id="request-attachments-hint"
                        class="text-sm text-muted-foreground"
                    >
                        {{ t('Up to 3 PDF, JPEG, or PNG files, 2 MB each.') }}
                    </p>
                    <InputError
                        v-for="(file, index) in form.attachments"
                        :key="file.name + index"
                        :message="form.errors[`attachments.${index}`]"
                    />
                </AdminField>
                <div
                    v-if="form.errors.request_rules"
                    role="alert"
                    class="grid gap-1 rounded-lg border border-destructive/50 p-3"
                >
                    <p class="text-sm font-semibold text-destructive">
                        {{ t('Request blocked by leave rules') }}
                    </p>
                    <InputError :message="form.errors.request_rules" />
                </div>

                <div class="flex flex-wrap gap-2">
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
                            t(
                                check.processing
                                    ? 'Calculating…'
                                    : 'Preview request',
                            )
                        }}
                    </Button>
                    <Button
                        v-if="summary"
                        type="submit"
                        :disabled="form.processing || check.processing"
                        >{{ t('Submit request') }}</Button
                    >
                </div>
                <p
                    v-if="previewFailed"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ t('The preview could not be loaded. Try again.') }}
                </p>
            </div>

            <div class="min-w-0">
                <RequestSummary v-if="summary" :summary="summary" />
                <section
                    v-else
                    aria-live="polite"
                    class="grid gap-2 rounded-xl border bg-card p-4 sm:p-5"
                >
                    <h2 class="font-semibold">{{ t('Request summary') }}</h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            t(
                                'Preview the request to see working days and the effect on your balance.',
                            )
                        }}
                    </p>
                </section>
            </div>
        </form>
    </section>
</template>
