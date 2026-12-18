<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import {
    importMethod,
    index,
    store,
} from '@/routes/administration/holiday-calendars';
import {
    destroy,
    store as storeDay,
} from '@/routes/administration/holiday-calendars/days';
import type { NamedEntry } from '@/types/administration';

type Holiday = NamedEntry & { date: string; source: 'manual' | 'poland' };
type PreviewDay = { date: string; name: string; existing: boolean };

const props = defineProps<{
    calendars: NamedEntry[];
    calendarId: number | null;
    year: number;
    holidays: Holiday[];
    preview: PreviewDay[] | null;
    importYears: number[];
    sourceUrl: string;
}>();

const { locale, t } = useLocale();
const chosenCalendar = ref(props.calendarId);
const chosenYear = ref(props.year);
const removing = ref<number | null>(null);
const calendarForm = useForm({ name: '' });
const dayForm = useForm({ name: '', date: '', year: props.year });
const importForm = useForm({ year: props.year });
const removeForm = useForm({});
const newCount = computed(
    () => props.preview?.filter((day) => !day.existing).length ?? 0,
);
const selected = computed(() =>
    index({ query: { calendar: props.calendarId, year: props.year } }),
);
const previewLink = computed(() =>
    index({
        query: { calendar: props.calendarId, year: props.year, preview: 1 },
    }),
);
const calendarName = computed(
    () =>
        props.calendars.find((calendar) => calendar.id === props.calendarId)
            ?.name,
);
const formatter = computed(
    () =>
        new Intl.DateTimeFormat(locale.value, {
            dateStyle: 'medium',
            timeZone: 'UTC',
        }),
);

watch(
    () => [props.calendarId, props.year],
    () => {
        chosenCalendar.value = props.calendarId;
        chosenYear.value = props.year;
        removing.value = null;
        dayForm.reset();
        dayForm.clearErrors();
        importForm.clearErrors();
    },
);

function displayDate(date: string) {
    return formatter.value.format(new Date(date + 'T00:00:00Z'));
}

function selectCalendar() {
    router.get(index().url, {
        calendar: chosenCalendar.value,
        year: chosenYear.value,
    });
}

function createCalendar() {
    calendarForm.post(store().url, { onSuccess: () => calendarForm.reset() });
}

function importDays() {
    if (props.calendarId === null) return;
    importForm.year = props.year;
    importForm.post(importMethod(props.calendarId).url, {
        preserveScroll: true,
    });
}

function addDay() {
    if (props.calendarId === null) return;
    dayForm.year = props.year;
    dayForm.post(storeDay(props.calendarId).url, {
        preserveScroll: true,
        onSuccess: () => dayForm.reset('name', 'date'),
    });
}

function removeDay(holiday: number) {
    if (props.calendarId === null) return;
    removeForm.delete(destroy({ calendar: props.calendarId, holiday }).url, {
        preserveScroll: true,
        onSuccess: () => {
            removing.value = null;
        },
    });
}
</script>

<template>
    <AdminSection
        :title="t('Holiday calendars')"
        :description="
            t('Manage holiday calendars and review imports before saving.')
        "
    >
        <form
            class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4"
            @submit.prevent="createCalendar"
        >
            <AdminField
                id="calendar-name"
                :label="t('Calendar name')"
                :error="calendarForm.errors.name"
                v-slot="{ errorId }"
            >
                <Input
                    id="calendar-name"
                    v-model="calendarForm.name"
                    required
                    maxlength="255"
                    :aria-describedby="errorId"
                />
            </AdminField>
            <Button
                class="self-start sm:mt-6"
                type="submit"
                :disabled="calendarForm.processing"
                >{{ t('Create calendar') }}</Button
            >
        </form>

        <p v-if="calendarId === null" class="text-sm text-muted-foreground">
            {{ t('No holiday calendars yet.') }}
        </p>

        <template v-else>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="selectCalendar"
            >
                <AdminField id="calendar-filter" :label="t('Holiday calendar')">
                    <AdminSelect id="calendar-filter" v-model="chosenCalendar">
                        <option
                            v-for="calendar in calendars"
                            :key="calendar.id"
                            :value="calendar.id"
                        >
                            {{ calendar.name }}
                        </option>
                    </AdminSelect>
                </AdminField>
                <AdminField id="holiday-year" :label="t('Year')">
                    <Input
                        id="holiday-year"
                        v-model.number="chosenYear"
                        type="number"
                        min="1900"
                        max="9999"
                        required
                    />
                </AdminField>
                <Button type="submit" variant="outline">{{
                    t('Show calendar')
                }}</Button>
            </form>

            <section class="grid gap-3 rounded-xl border bg-card p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-semibold">
                        {{ calendarName }} · {{ year }}
                    </h2>
                    <Button
                        v-if="importYears.includes(year) && !preview"
                        variant="outline"
                        as-child
                    >
                        <Link :href="previewLink" preserve-scroll>{{
                            t('Preview import')
                        }}</Link>
                    </Button>
                </div>
                <p
                    v-if="!importYears.includes(year)"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('Import for Poland is available for 2025–2035.') }}
                </p>
                <p
                    v-if="!holidays.length"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('No days off in this year.') }}
                </p>
                <ul v-else class="divide-y">
                    <li
                        v-for="day in holidays"
                        :key="day.id"
                        class="flex flex-wrap items-center justify-between gap-2 py-2"
                    >
                        <div>
                            <p>{{ day.name }}</p>
                            <p class="text-sm text-muted-foreground">
                                <time :datetime="day.date">{{
                                    displayDate(day.date)
                                }}</time>
                                ·
                                {{
                                    t(
                                        day.source === 'poland'
                                            ? 'Imported from Poland'
                                            : 'Added manually',
                                    )
                                }}
                            </p>
                        </div>
                        <div
                            v-if="removing === day.id"
                            class="flex flex-wrap gap-2"
                        >
                            <Button
                                size="sm"
                                variant="destructive"
                                :disabled="removeForm.processing"
                                @click="removeDay(day.id)"
                            >
                                {{ t('Confirm removal') }}
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                @click="removing = null"
                                >{{ t('Cancel') }}</Button
                            >
                        </div>
                        <Button
                            v-else
                            size="sm"
                            variant="ghost"
                            :aria-label="t('Remove day off') + ' ' + day.name"
                            @click="removing = day.id"
                        >
                            {{ t('Remove day off') }}
                        </Button>
                    </li>
                </ul>
            </section>

            <section
                v-if="preview"
                class="grid gap-3 rounded-xl border bg-card p-4"
            >
                <h2 class="font-semibold">
                    {{ t('Review holiday import') }} · {{ t('Poland') }} ·
                    {{ year }}
                </h2>
                <p class="text-sm">
                    {{ t('New dates') }}: {{ newCount }} ·
                    {{ t('Already in calendar') }}:
                    {{ preview.length - newCount }}
                </p>
                <a class="w-fit text-sm underline" :href="sourceUrl">{{
                    t('Polish public holidays source')
                }}</a>
                <ul class="divide-y">
                    <li
                        v-for="day in preview"
                        :key="day.date"
                        class="flex flex-wrap justify-between gap-2 py-2 text-sm"
                    >
                        <span
                            ><time :datetime="day.date">{{
                                displayDate(day.date)
                            }}</time>
                            · {{ day.name }}</span
                        >
                        <span class="text-muted-foreground">{{
                            t(day.existing ? 'Already in calendar' : 'New date')
                        }}</span>
                    </li>
                </ul>
                <InputError :message="importForm.errors.year" />
                <div class="flex flex-wrap gap-2">
                    <Button
                        :disabled="newCount === 0 || importForm.processing"
                        @click="importDays"
                        >{{ t('Import holidays') }}</Button
                    >
                    <Button variant="outline" as-child
                        ><Link :href="selected" preserve-scroll>{{
                            t('Close preview')
                        }}</Link></Button
                    >
                </div>
            </section>

            <form
                class="grid gap-4 rounded-xl border bg-card p-4"
                @submit.prevent="addDay"
            >
                <h2 class="font-semibold">{{ t('Add a day off') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="holiday-name"
                        :label="t('Name')"
                        :error="dayForm.errors.name"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="holiday-name"
                            v-model="dayForm.name"
                            required
                            maxlength="255"
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                    <AdminField
                        id="holiday-date"
                        :label="t('Date')"
                        :error="dayForm.errors.date"
                        v-slot="{ errorId }"
                    >
                        <Input
                            id="holiday-date"
                            v-model="dayForm.date"
                            type="date"
                            :min="year + '-01-01'"
                            :max="year + '-12-31'"
                            required
                            :aria-describedby="errorId"
                        />
                    </AdminField>
                </div>
                <Button
                    class="w-fit"
                    type="submit"
                    :disabled="dayForm.processing"
                    >{{ t('Save day off') }}</Button
                >
            </form>
        </template>
    </AdminSection>
</template>
