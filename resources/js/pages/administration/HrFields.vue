<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AdminBulkDelete from '@/components/administration/AdminBulkDelete.vue';
import AdminDeleteButton from '@/components/administration/AdminDeleteButton.vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import {
    store as storeCategory,
    update as updateCategory,
} from '@/routes/administration/hr-fields/categories';
import {
    destroy as destroyField,
    destroySelected,
    store as storeField,
    update as updateField,
} from '@/routes/administration/hr-fields/fields';
import { roleLabels } from '@/types/administration';
import type { NamedEntry } from '@/types/administration';
import { hrKinds } from '@/types/hr';
import type { HrDefinition, HrKind, HrPermission } from '@/types/hr';

type Category = NamedEntry & { fields: HrDefinition[] };
const props = defineProps<{ categories: Category[]; kinds: HrKind[] }>();

const { t } = useLocale();
const categoryId = ref<number | null>(null);
const categoryForm = useForm({ name: '' });
const fieldCategoryId = ref<number | null>(null);
const fieldId = ref<number | null>(null);
const selected = ref<Record<number, number[]>>({});
const editedField = computed(() =>
    props.categories
        .find(({ id }) => id === fieldCategoryId.value)
        ?.fields.find(({ id }) => id === fieldId.value),
);
const choices = ref('');
const fieldForm = useForm({
    name: '',
    kind: 'text' as HrKind,
    options: [] as string[],
    permissions: {
        employee: 'hidden',
        team_manager: 'hidden',
        administrator: 'edit',
    } as HrDefinition['permissions'],
});
const levels: Record<HrPermission, string> = {
    hidden: 'Hidden',
    read: 'Read',
    edit: 'Edit',
};

function editCategory(category?: Category) {
    categoryForm.clearErrors();
    categoryId.value = category?.id ?? null;
    categoryForm.name = category?.name ?? '';
}

function saveCategory() {
    const options = { preserveScroll: true, onSuccess: () => editCategory() };
    if (categoryId.value === null) {
        categoryForm.post(storeCategory().url, options);
    } else {
        categoryForm.patch(updateCategory(categoryId.value).url, options);
    }
}

function editField(category: Category, field?: HrDefinition) {
    fieldCategoryId.value = category.id;
    fieldId.value = field?.id ?? null;
    fieldForm.clearErrors();
    fieldForm.reset();
    if (field) {
        fieldForm.name = field.name;
        fieldForm.kind = field.kind;
        fieldForm.permissions = { ...field.permissions };
    }
    choices.value = field?.options?.join('\n') ?? '';
}

function closeField() {
    fieldCategoryId.value = null;
    fieldId.value = null;
}

watch(
    () => editedField.value?.id,
    (id) => {
        if (id === undefined && fieldId.value !== null) closeField();
    },
);

function selectField(category: number, field: number, checked: boolean) {
    const ids = selected.value[category] ?? [];
    selected.value[category] = checked
        ? [...ids, field]
        : ids.filter((id) => id !== field);
}

function saveField() {
    if (fieldCategoryId.value === null) return;
    fieldForm.options = choices.value
        .split('\n')
        .map((choice) => choice.trim())
        .filter(Boolean);
    const options = {
        preserveScroll: true,
        onSuccess: closeField,
    };
    if (fieldId.value === null) {
        fieldForm.post(storeField(fieldCategoryId.value).url, options);
    } else {
        fieldForm.patch(
            updateField({
                category: fieldCategoryId.value,
                field: fieldId.value,
            }).url,
            options,
        );
    }
}
</script>

<template>
    <AdminSection
        :title="t('HR fields')"
        :description="
            t('Configure profile fields and who can view or edit them.')
        "
    >
        <form
            class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4"
            @submit.prevent="saveCategory"
        >
            <AdminField
                id="hr-category"
                :label="t('Category name')"
                :error="categoryForm.errors.name"
            >
                <Input
                    id="hr-category"
                    v-model="categoryForm.name"
                    required
                    maxlength="120"
                />
            </AdminField>
            <Button type="submit" :disabled="categoryForm.processing">{{
                t(categoryId === null ? 'Add category' : 'Save category')
            }}</Button>
            <Button
                v-if="categoryId !== null"
                variant="outline"
                type="button"
                @click="editCategory()"
                >{{ t('Cancel') }}</Button
            >
        </form>

        <section
            v-for="category in categories"
            :key="category.id"
            class="grid gap-3 rounded-xl border bg-card p-4"
        >
            <header class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">{{ category.name }}</h2>
                <div class="flex gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        @click="editCategory(category)"
                        >{{ t('Rename category') }}</Button
                    >
                    <Button
                        size="sm"
                        variant="outline"
                        @click="editField(category)"
                        >{{ t('Add field') }}</Button
                    >
                </div>
            </header>
            <AdminBulkDelete
                :model-value="selected[category.id] ?? []"
                :ids="category.fields.map(({ id }) => id)"
                :url="destroySelected(category.id).url"
                @update:model-value="selected[category.id] = $event"
            />
            <ul v-if="category.fields.length" class="divide-y">
                <li
                    v-for="field in category.fields"
                    :key="field.id"
                    class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-2 py-2 text-sm"
                >
                    <input
                        type="checkbox"
                        class="size-4 accent-primary"
                        :checked="
                            selected[category.id]?.includes(field.id) ?? false
                        "
                        :aria-label="
                            t('Select :name').replace(':name', field.name)
                        "
                        @change="
                            selectField(
                                category.id,
                                field.id,
                                ($event.target as HTMLInputElement).checked,
                            )
                        "
                    />
                    <span class="wrap-anywhere"
                        >{{ field.name }} · {{ t(hrKinds[field.kind]) }}</span
                    >
                    <Button
                        size="sm"
                        variant="ghost"
                        :aria-label="t('Edit') + ' ' + field.name"
                        @click="editField(category, field)"
                        >{{ t('Edit') }}</Button
                    >
                </li>
            </ul>
            <form
                v-if="fieldCategoryId === category.id"
                class="grid gap-4 rounded-lg border p-4"
                @submit.prevent="saveField"
            >
                <div class="grid gap-3 sm:grid-cols-2">
                    <AdminField
                        id="hr-field-name"
                        :label="t('Field name')"
                        :error="fieldForm.errors.name"
                    >
                        <Input
                            id="hr-field-name"
                            v-model="fieldForm.name"
                            required
                            maxlength="120"
                        />
                    </AdminField>
                    <AdminField
                        id="hr-field-kind"
                        :label="t('Field type')"
                        :error="fieldForm.errors.kind"
                    >
                        <AdminSelect
                            id="hr-field-kind"
                            v-model="fieldForm.kind"
                        >
                            <option
                                v-for="kind in kinds"
                                :key="kind"
                                :value="kind"
                            >
                                {{ t(hrKinds[kind]) }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                </div>
                <AdminField
                    v-if="fieldForm.kind.endsWith('_select')"
                    id="hr-field-options"
                    :label="t('Choices, one per line')"
                    :error="fieldForm.errors.options"
                >
                    <textarea
                        id="hr-field-options"
                        v-model="choices"
                        rows="4"
                        class="rounded-md border bg-background p-2 text-sm"
                        required
                    />
                    <InputError
                        v-for="(message, key) in fieldForm.errors"
                        v-show="String(key).startsWith('options.')"
                        :key="key"
                        :message="message"
                    />
                </AdminField>
                <fieldset class="grid gap-3 sm:grid-cols-3">
                    <legend class="mb-2 text-sm font-medium">
                        {{ t('Field permissions') }}
                    </legend>
                    <AdminField
                        v-for="(_, role) in fieldForm.permissions"
                        :id="'permission-' + role"
                        :key="role"
                        :label="t(roleLabels[role])"
                    >
                        <AdminSelect
                            :id="'permission-' + role"
                            v-model="fieldForm.permissions[role]"
                        >
                            <option
                                v-for="(label, permission) in levels"
                                :key="permission"
                                :value="permission"
                            >
                                {{ t(label) }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                </fieldset>
                <div class="flex flex-wrap gap-2">
                    <Button type="submit" :disabled="fieldForm.processing">{{
                        t('Save field')
                    }}</Button>
                    <Button
                        type="button"
                        variant="outline"
                        @click="closeField"
                        >{{ t('Cancel') }}</Button
                    >
                    <AdminDeleteButton
                        v-if="editedField"
                        :key="editedField.id"
                        class-name="ms-auto"
                        :name="editedField.name"
                        :url="
                            destroyField({
                                category: category.id,
                                field: editedField.id,
                            }).url
                        "
                        @deleted="closeField"
                    />
                </div>
            </form>
        </section>
    </AdminSection>
</template>
