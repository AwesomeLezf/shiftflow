<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { SwitchRoot, SwitchThumb } from 'reka-ui';
import { computed, ref, watch } from 'vue';
import AdminBulkDelete from '@/components/administration/AdminBulkDelete.vue';
import AdminDeleteButton from '@/components/administration/AdminDeleteButton.vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import {
    destroy,
    destroySelected,
    store,
    update,
} from '@/routes/administration/catalog';
import { show as settings } from '@/routes/administration/settings';
import type { NamedEntry } from '@/types/administration';

type Entry = NamedEntry & {
    timezone?: string;
    minimum_staffing?: number;
};
const props = defineProps<{
    catalog: 'positions' | 'locations' | 'contract-types';
    entries: Entry[];
    defaultTimezone: string;
    timezones: string[];
}>();

const titles = {
    positions: 'Positions',
    locations: 'Locations',
    'contract-types': 'Contract types',
};
const addLabels = {
    positions: 'Add position',
    locations: 'Add location',
    'contract-types': 'Add contract type',
};
const nameLabels = {
    positions: 'Position name',
    locations: 'Location name',
    'contract-types': 'Contract type name',
};
const { t } = useLocale();
const showTimezone = computed(() => props.catalog === 'locations');
const selected = ref<number[]>([]);
const selectable = computed(() => props.entries.map((item) => item.id));
const editing = ref<number | null>(null);
const staffingEnabled = ref(false);
const selectedEntry = computed(() =>
    props.entries.find((entry) => entry.id === editing.value),
);
const form = useForm({
    name: '',
    timezone: props.defaultTimezone,
    minimum_staffing: 1 as number | string,
});

function edit(entry?: Entry) {
    editing.value = entry?.id ?? null;
    form.name = entry?.name ?? '';
    form.timezone = entry?.timezone ?? props.defaultTimezone;
    staffingEnabled.value = Boolean(entry?.minimum_staffing);
    form.minimum_staffing = entry?.minimum_staffing || 1;
    form.clearErrors();
}

watch(
    () => props.catalog,
    () => {
        selected.value = [];
        edit();
    },
);

watch(
    () => selectedEntry.value?.id,
    (id) => {
        if (id === undefined && editing.value !== null) edit();
    },
);

function save() {
    form.transform((data) => ({
        ...data,
        minimum_staffing: staffingEnabled.value ? data.minimum_staffing : 0,
    }));

    if (editing.value === null) {
        form.post(store(props.catalog).url, {
            preserveScroll: true,
            onSuccess: () => edit(),
        });
    } else {
        form.patch(
            update({ catalog: props.catalog, entry: editing.value }).url,
            {
                preserveScroll: true,
                onSuccess: () => edit(),
            },
        );
    }
}
</script>

<template>
    <AdminSection :title="t(titles[catalog])">
        <template v-if="catalog !== 'positions'" #actions>
            <Button variant="outline" as-child
                ><Link :href="settings()">{{
                    t('Organization settings')
                }}</Link></Button
            >
        </template>

        <div class="grid items-start gap-5 md:grid-cols-2">
            <div class="grid min-w-0 gap-3">
                <AdminBulkDelete
                    v-model="selected"
                    :ids="selectable"
                    :url="destroySelected(catalog).url"
                />
                <ul
                    v-if="entries.length"
                    class="divide-y rounded-xl border bg-card"
                >
                    <li
                        v-for="entry in entries"
                        :key="entry.id"
                        class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-2 p-3"
                    >
                        <input
                            v-model="selected"
                            type="checkbox"
                            class="mt-1 size-4 accent-primary"
                            :id="`entry-select-${entry.id}`"
                            :value="entry.id"
                            :aria-label="
                                t('Select :name').replace(':name', entry.name)
                            "
                        />
                        <div class="min-w-0 break-words">
                            <label
                                :for="`entry-select-${entry.id}`"
                                class="font-medium"
                                >{{ entry.name }}</label
                            >
                            <p
                                v-if="entry.timezone"
                                class="text-sm text-muted-foreground"
                            >
                                {{ entry.timezone }}
                            </p>
                            <p
                                v-if="entry.minimum_staffing"
                                class="text-sm text-muted-foreground"
                            >
                                {{ t('Minimum staffing') }} ·
                                {{ entry.minimum_staffing }}
                            </p>
                        </div>
                        <div class="flex shrink-0 flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                :aria-label="t('Edit') + ' ' + entry.name"
                                @click="edit(entry)"
                                >{{ t('Edit') }}</Button
                            >
                        </div>
                    </li>
                </ul>
                <p
                    v-else
                    class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
                >
                    {{ t('No entries yet.') }}
                </p>
            </div>

            <form
                class="grid gap-4 rounded-xl border bg-card p-4"
                @submit.prevent="save"
            >
                <h2 class="font-semibold">
                    {{
                        t(editing === null ? addLabels[catalog] : 'Edit entry')
                    }}
                </h2>
                <AdminField
                    id="entry-name"
                    :label="t(nameLabels[catalog])"
                    :error="form.errors.name"
                    v-slot="{ errorId }"
                >
                    <Input
                        id="entry-name"
                        v-model="form.name"
                        required
                        maxlength="255"
                        :aria-describedby="errorId"
                    />
                </AdminField>
                <AdminField
                    v-if="showTimezone"
                    id="entry-timezone"
                    :label="t('Time zone')"
                    :error="form.errors.timezone"
                    v-slot="{ errorId }"
                >
                    <AdminSelect
                        id="entry-timezone"
                        v-model="form.timezone"
                        :aria-describedby="errorId"
                    >
                        <option
                            v-for="timezone in timezones"
                            :key="timezone"
                            :value="timezone"
                        >
                            {{ timezone }}
                        </option>
                    </AdminSelect>
                </AdminField>
                <div
                    v-if="catalog === 'positions'"
                    class="flex items-center justify-between gap-4 rounded-lg border bg-muted/40 p-3"
                >
                    <label
                        for="entry-staffing-enabled"
                        class="cursor-pointer text-sm font-medium"
                    >
                        {{ t('Require minimum staffing') }}
                    </label>
                    <SwitchRoot
                        id="entry-staffing-enabled"
                        v-model="staffingEnabled"
                        class="inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full border border-input bg-background transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none data-[state=checked]:border-primary data-[state=checked]:bg-primary motion-reduce:transition-none"
                    >
                        <SwitchThumb
                            class="size-4 translate-x-0.5 rounded-full bg-muted-foreground shadow-sm transition-transform data-[state=checked]:translate-x-6 data-[state=checked]:bg-primary-foreground motion-reduce:transition-none"
                        />
                    </SwitchRoot>
                </div>
                <AdminField
                    v-if="catalog === 'positions' && staffingEnabled"
                    id="entry-minimum-staffing"
                    :label="t('Minimum staffing')"
                    :error="form.errors.minimum_staffing"
                    v-slot="{ errorId }"
                >
                    <Input
                        id="entry-minimum-staffing"
                        v-model="form.minimum_staffing"
                        type="number"
                        min="1"
                        max="2147483647"
                        required
                        :aria-describedby="
                            errorId
                                ? errorId + ' entry-minimum-staffing-help'
                                : 'entry-minimum-staffing-help'
                        "
                    />
                    <p
                        id="entry-minimum-staffing-help"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                'Set how many people in this position must remain available on a working day.',
                            )
                        }}
                    </p>
                </AdminField>
                <div class="flex flex-wrap gap-2">
                    <Button type="submit" :disabled="form.processing">{{
                        t('Save changes')
                    }}</Button>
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
                        :url="destroy({ catalog, entry: selectedEntry.id }).url"
                    />
                </div>
            </form>
        </div>
    </AdminSection>
</template>
