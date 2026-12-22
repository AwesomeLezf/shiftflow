<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Button } from '@/components/ui/button';
import DatePicker from '@/components/DatePicker.vue';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { history, update } from '@/routes/hr-profile/fields';
import type { HrProfileField, HrValue } from '@/types/hr';

const props = defineProps<{ employee: number; field: HrProfileField }>();
const { t } = useLocale();
const form = useForm({
    value:
        props.field.value ??
        ((props.field.kind === 'multi_select' ? [] : '') as HrValue),
});

const scalar = computed({
    get: () => (typeof form.value === 'string' ? form.value : ''),
    set: (value: string | number | null) => {
        form.value = value === null ? '' : String(value);
    },
});
const selectedChoices = computed({
    get: () => (Array.isArray(form.value) ? form.value : []),
    set: (value: string[]) => {
        form.value = value;
    },
});

watch(
    () => props.field.value,
    (value) => {
        form.defaults(
            'value',
            value ?? (props.field.kind === 'multi_select' ? [] : ''),
        ).reset();
    },
);

function save() {
    form.patch(
        update({ employee: props.employee, field: props.field.id }).url,
        { preserveScroll: true },
    );
}
</script>

<template>
    <section class="grid gap-3 rounded-lg border p-3">
        <p class="text-sm text-muted-foreground">{{ field.category }}</p>
        <form
            v-if="field.permission === 'edit'"
            class="grid gap-2"
            @submit.prevent="save"
        >
            <AdminField
                :id="'hr-value-' + field.id"
                :label="field.name"
                :error="form.errors.value"
                v-slot="{ errorId }"
            >
                <textarea
                    v-if="field.kind === 'long_text'"
                    :id="'hr-value-' + field.id"
                    v-model="scalar"
                    rows="3"
                    maxlength="4000"
                    class="rounded-md border bg-background p-2 text-sm"
                />
                <AdminSelect
                    v-else-if="field.kind === 'single_select'"
                    :id="'hr-value-' + field.id"
                    v-model="scalar"
                >
                    <option value="">{{ t('Unassigned') }}</option>
                    <option
                        v-for="option in field.options"
                        :key="option"
                        :value="option"
                    >
                        {{ option }}
                    </option>
                </AdminSelect>
                <select
                    v-else-if="field.kind === 'multi_select'"
                    :id="'hr-value-' + field.id"
                    v-model="selectedChoices"
                    multiple
                    size="4"
                    class="rounded-md border bg-background p-2 text-sm"
                >
                    <option
                        v-for="option in field.options"
                        :key="option"
                        :value="option"
                    >
                        {{ option }}
                    </option>
                </select>
                <DatePicker
                    v-else-if="field.kind === 'date'"
                    :id="'hr-value-' + field.id"
                    v-model="scalar"
                    :error-id="errorId"
                    clearable
                />
                <Input
                    v-else
                    :id="'hr-value-' + field.id"
                    v-model="scalar"
                    maxlength="255"
                />
            </AdminField>
            <Button
                class="w-fit"
                size="sm"
                variant="outline"
                type="submit"
                :disabled="form.processing || !form.isDirty"
                >{{ t('Save field') }}</Button
            >
        </form>
        <div v-else class="grid gap-1">
            <h2 class="text-sm font-medium">{{ field.name }}</h2>
            <p class="text-sm wrap-anywhere whitespace-pre-wrap">
                {{
                    Array.isArray(field.value)
                        ? field.value.join(', ')
                        : (field.value ?? '—')
                }}
            </p>
        </div>
        <Link
            :href="history({ employee, field: field.id })"
            class="w-fit text-sm underline"
            >{{ t('History') }} · {{ field.name }}</Link
        >
    </section>
</template>
