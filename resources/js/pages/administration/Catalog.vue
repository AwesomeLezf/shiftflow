<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { store, update } from '@/routes/administration/catalog';
import { show as settings } from '@/routes/administration/settings';
import type { NamedEntry } from '@/types/administration';

type Entry = NamedEntry & {
    timezone?: string;
    holiday_calendar_id?: number | null;
};
const props = defineProps<{
    catalog: 'positions' | 'locations' | 'contract-types';
    entries: Entry[];
    defaultTimezone: string;
    timezones: string[];
    holidayCalendars: NamedEntry[];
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
const { t } = useLocale();
const showTimezone = computed(() => props.catalog === 'locations');
const editing = ref<number | null>(null);
const form = useForm({
    name: '',
    timezone: props.defaultTimezone,
    holiday_calendar_id: null as number | null,
});

function edit(entry?: Entry) {
    editing.value = entry?.id ?? null;
    form.name = entry?.name ?? '';
    form.timezone = entry?.timezone ?? props.defaultTimezone;
    form.holiday_calendar_id = entry?.holiday_calendar_id ?? null;
    form.clearErrors();
}

watch(
    () => props.catalog,
    () => edit(),
);

function save() {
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
    <AdminSection
        :title="t(titles[catalog])"
        :section="catalog === 'positions' ? 'positions' : 'settings'"
    >
        <template v-if="catalog !== 'positions'" #actions>
            <Button variant="outline" as-child
                ><Link :href="settings()">{{
                    t('Organization settings')
                }}</Link></Button
            >
        </template>

        <div class="grid items-start gap-5 md:grid-cols-2">
            <ul
                v-if="entries.length"
                class="divide-y rounded-xl border bg-card"
            >
                <li
                    v-for="entry in entries"
                    :key="entry.id"
                    class="flex items-center justify-between gap-3 p-3"
                >
                    <div class="min-w-0 break-words">
                        <p class="font-medium">{{ entry.name }}</p>
                        <p
                            v-if="entry.timezone"
                            class="text-sm text-muted-foreground"
                        >
                            {{ entry.timezone }}
                        </p>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        :aria-label="t('Edit') + ' ' + entry.name"
                        @click="edit(entry)"
                        >{{ t('Edit') }}</Button
                    >
                </li>
            </ul>
            <p
                v-else
                class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
            >
                {{ t('No entries yet.') }}
            </p>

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
                    :label="t('Name')"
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
                <AdminField
                    v-if="showTimezone"
                    id="location-holiday-calendar"
                    :label="t('Holiday calendar')"
                    :error="form.errors.holiday_calendar_id"
                    v-slot="{ errorId }"
                >
                    <AdminSelect
                        id="location-holiday-calendar"
                        v-model="form.holiday_calendar_id"
                        :aria-describedby="errorId"
                    >
                        <option :value="null">{{ t('Unassigned') }}</option>
                        <option
                            v-for="calendar in holidayCalendars"
                            :key="calendar.id"
                            :value="calendar.id"
                        >
                            {{ calendar.name }}
                        </option>
                    </AdminSelect>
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
                </div>
            </form>
        </div>
    </AdminSection>
</template>
