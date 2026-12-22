<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import { Button } from '@/components/ui/button';
import DatePicker from '@/components/DatePicker.vue';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import {
    importMethod,
    showXmlImport,
    store,
} from '@/routes/administration/holiday-calendars';
import {
    destroy,
    store as storeDay,
} from '@/routes/administration/holiday-calendars/days';
import { destroy as destroyRecurring } from '@/routes/administration/holiday-calendars/recurring-days';

const props = defineProps<{
    calendarName: string | null;
    hasLegacyCalendars: boolean;
    calendarId: number | null;
    holidays: {
        id: number;
        date: string;
        name: string;
        source: 'manual' | 'xml';
    }[];
    recurringHolidays: { id: number; name: string; monthDay: string }[];
    polishHolidaysImported: boolean;
    polishHolidayRules: { name: string; monthDay: string | null }[];
    sourceUrl: string;
}>();

const { locale, t } = useLocale();
const removing = ref<string | null>(null);
const calendarForm = useForm({ name: '' });
const dayForm = useForm({
    name: '',
    frequency: 'once',
    date: '',
    day: null as number | null,
    month: null as number | null,
});
const importForm = useForm({});
const removeForm = useForm({});
const daysOff = computed(() => [
    ...props.recurringHolidays.map((day) => ({
        ...day,
        date: null,
        source: 'recurring' as const,
    })),
    ...props.holidays.map((day) => ({ ...day, monthDay: null })),
]);
const formatter = computed(
    () =>
        new Intl.DateTimeFormat(locale.value, {
            dateStyle: 'medium',
            timeZone: 'UTC',
        }),
);
const monthDayFormatter = computed(
    () =>
        new Intl.DateTimeFormat(locale.value, {
            day: 'numeric',
            month: 'long',
            timeZone: 'UTC',
        }),
);
const recurringDate = computed({
    get: () => {
        if (dayForm.month === null || dayForm.day === null) return '';
        return [dayForm.month, dayForm.day]
            .map((value) => String(value).padStart(2, '0'))
            .join('-');
    },
    set: (value: string) => {
        const [month, day] = value.split('-').map(Number);
        dayForm.month = month;
        dayForm.day = day;
        dayForm.clearErrors('month', 'day');
    },
});
const canSaveDay = computed(() =>
    Boolean(
        dayForm.frequency === 'annual' ? recurringDate.value : dayForm.date,
    ),
);

function displayDate(date: string) {
    return formatter.value.format(new Date(date + 'T00:00:00Z'));
}

function displayMonthDay(monthDay: string) {
    return monthDayFormatter.value.format(
        new Date('2000-' + monthDay + 'T00:00:00Z'),
    );
}

function createCalendar() {
    calendarForm.post(store().url, { onSuccess: () => calendarForm.reset() });
}

function importDays() {
    if (props.calendarId === null) return;
    importForm.post(importMethod(props.calendarId).url, {
        preserveScroll: true,
    });
}

function addDay() {
    if (props.calendarId === null || !canSaveDay.value) return;
    dayForm
        .transform(({ name, frequency, date, day, month }) =>
            frequency === 'annual'
                ? { name, frequency, day, month }
                : { name, frequency, date },
        )
        .post(storeDay(props.calendarId).url, {
            preserveScroll: true,
            onSuccess: () => dayForm.reset('name', 'date', 'day', 'month'),
        });
}

function removeDay(holiday: number, recurring: boolean) {
    if (props.calendarId === null) return;
    const route = recurring ? destroyRecurring : destroy;
    removeForm.delete(route({ calendar: props.calendarId, holiday }).url, {
        preserveScroll: true,
        onSuccess: () => {
            removing.value = null;
        },
    });
}
</script>

<template>
    <AdminSection
        :title="t('Company holiday calendar')"
        :description="
            t('Manage holidays and days off for everyone in your organization.')
        "
    >
        <template #actions>
            <Button
                v-if="calendarId !== null"
                as-child
                class="ml-auto self-start"
            >
                <Link :href="showXmlImport(calendarId)">
                    {{ t('Import XML') }}
                </Link>
            </Button>
        </template>

        <form
            v-if="calendarId === null"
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

        <template v-else>
            <p
                v-if="hasLegacyCalendars"
                class="rounded-xl border bg-card p-4 text-sm"
            >
                {{
                    t(
                        'The first calendar created is used company-wide. Older calendar data is retained.',
                    )
                }}
            </p>
            <section class="grid gap-3 rounded-xl border bg-card p-4">
                <h2 class="font-semibold">
                    {{ t('Recurring Polish public holidays') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            polishHolidaysImported
                                ? 'Recurring Polish public holidays enabled.'
                                : 'Enable once to add Polish public holidays to the company calendar every year.',
                        )
                    }}
                </p>
                <details :open="!polishHolidaysImported">
                    <summary class="w-fit cursor-pointer text-sm font-medium">
                        {{ t('View public holidays') }}
                    </summary>
                    <ul class="mt-2 divide-y">
                        <li
                            v-for="day in polishHolidayRules"
                            :key="day.name"
                            class="flex flex-wrap justify-between gap-2 py-2 text-sm"
                        >
                            <span>{{ day.name }}</span>
                            <span class="text-muted-foreground">
                                {{
                                    day.monthDay
                                        ? displayMonthDay(day.monthDay)
                                        : t('Movable holiday')
                                }}
                            </span>
                        </li>
                    </ul>
                    <a
                        class="mt-2 inline-block text-sm underline"
                        :href="sourceUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        {{ t('Polish public holidays source') }}
                    </a>
                </details>
                <Button
                    v-if="!polishHolidaysImported"
                    class="w-fit"
                    :disabled="importForm.processing"
                    @click="importDays"
                >
                    {{ t('Enable recurring holidays') }}
                </Button>
            </section>

            <section class="grid gap-3 rounded-xl border bg-card p-4">
                <h2 class="font-semibold">
                    {{ t('Additional days off') }} · {{ calendarName }}
                </h2>
                <p v-if="!daysOff.length" class="text-sm text-muted-foreground">
                    {{ t('No additional days off.') }}
                </p>
                <ul v-else class="divide-y">
                    <li
                        v-for="day in daysOff"
                        :key="day.source + day.id"
                        class="flex flex-wrap items-center justify-between gap-2 py-2"
                    >
                        <div>
                            <p>{{ day.name }}</p>
                            <p class="text-sm text-muted-foreground">
                                <template v-if="day.monthDay">
                                    <time :datetime="day.monthDay">{{
                                        displayMonthDay(day.monthDay)
                                    }}</time>
                                    · {{ t('Every year') }}
                                </template>
                                <template v-else-if="day.date">
                                    <time :datetime="day.date">{{
                                        displayDate(day.date)
                                    }}</time>
                                    ·
                                    {{
                                        t(
                                            day.source === 'xml'
                                                ? 'Imported from XML'
                                                : 'Added manually',
                                        )
                                    }}
                                </template>
                            </p>
                        </div>
                        <div
                            v-if="removing === day.source + day.id"
                            class="flex flex-wrap gap-2"
                        >
                            <Button
                                size="sm"
                                variant="destructive"
                                :disabled="removeForm.processing"
                                @click="
                                    removeDay(
                                        day.id,
                                        day.source === 'recurring',
                                    )
                                "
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
                            @click="removing = day.source + day.id"
                        >
                            {{ t('Remove day off') }}
                        </Button>
                    </li>
                </ul>
            </section>

            <form
                class="grid gap-4 rounded-xl border bg-card p-4"
                @submit.prevent="addDay"
            >
                <h2 class="font-semibold">{{ t('Add a day off') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminField
                        id="holiday-name"
                        :label="t('Holiday name')"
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
                        id="holiday-frequency"
                        :label="t('Repeat')"
                        :error="dayForm.errors.frequency"
                        v-slot="{ errorId }"
                    >
                        <AdminSelect
                            id="holiday-frequency"
                            v-model="dayForm.frequency"
                            :aria-describedby="errorId"
                        >
                            <option value="once">{{ t('Once') }}</option>
                            <option value="annual">
                                {{ t('Every year') }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <AdminField
                        v-if="dayForm.frequency === 'annual'"
                        id="holiday-recurring-date"
                        :label="t('Day and month')"
                        :error="dayForm.errors.day ?? dayForm.errors.month"
                        v-slot="{ errorId }"
                    >
                        <DatePicker
                            id="holiday-recurring-date"
                            v-model="recurringDate"
                            month-day
                            :error-id="errorId"
                        />
                    </AdminField>
                    <AdminField
                        v-else
                        id="holiday-date"
                        :label="t('Date')"
                        :error="dayForm.errors.date"
                        v-slot="{ errorId }"
                    >
                        <DatePicker
                            id="holiday-date"
                            v-model="dayForm.date"
                            :error-id="errorId"
                        />
                    </AdminField>
                </div>
                <Button
                    class="w-fit"
                    type="submit"
                    :disabled="dayForm.processing || !canSaveDay"
                    >{{ t('Save day off') }}</Button
                >
            </form>
        </template>
    </AdminSection>
</template>
