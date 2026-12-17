<script setup lang="ts">
import dayGridPlugin from '@fullcalendar/daygrid';
import type {
    CalendarOptions,
    DatesSetArg,
    EventInput,
} from '@fullcalendar/core';
import plLocale from '@fullcalendar/core/locales/pl';
import listPlugin from '@fullcalendar/list';
import FullCalendar from '@fullcalendar/vue3';
import { Head } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { events as calendarEvents } from '@/routes/team-calendar';
import type { NamedEntry } from '@/types/administration';

type DateRange = { start: string; end: string };
type HolidayEvent = DateRange & {
    kind: 'holiday';
    name: string;
    count: number;
};
type LeaveEvent = DateRange & {
    kind: 'approved' | 'pending';
    employee: string;
    leave_type_id: number | null;
    leave_type: string | null;
    substitute: string | null;
    partial: boolean;
};
type CalendarData = {
    people: NamedEntry[];
    people_count: number;
    events: (HolidayEvent | LeaveEvent)[];
    availability: Record<
        string,
        {
            available: number;
            partial: number;
            away: number;
            off: number;
            working_day: boolean;
        }
    >;
};

const props = defineProps<{ teams: NamedEntry[]; today: string }>();
const { t, locale } = useLocale();
const range = ref<DateRange>();
const selectedDay = ref(props.today);
const team = ref<number | null>(null);
const employee = ref<number | null>(null);
const kind = ref<'all' | 'approved' | 'pending' | 'holiday'>('all');
const leaveType = ref<number | null>(null);
const data = ref<CalendarData>();
const people = ref<NamedEntry[]>([]);
const loading = ref(false);
const failed = ref(false);
const retry = ref(0);
const onSmallScreen =
    typeof window !== 'undefined' &&
    window.matchMedia('(max-width: 639px)').matches;

const labels = {
    approved: 'Approved',
    pending: 'Pending',
    holiday: 'Holiday',
};
const eventColors = {
    approved: { backgroundColor: '#1e40af', textColor: '#fff' },
    pending: { backgroundColor: '#fbbf24', textColor: '#281600' },
    holiday: { backgroundColor: '#166534', textColor: '#fff' },
};

const leaveTypes = computed(() => {
    const names = new Map<number, string>();
    for (const event of data.value?.events ?? []) {
        if (
            event.kind !== 'holiday' &&
            event.leave_type_id !== null &&
            event.leave_type !== null
        ) {
            names.set(event.leave_type_id, event.leave_type);
        }
    }

    return [...names].sort((a, b) => a[1].localeCompare(b[1], locale.value));
});
const daily = computed(() => data.value?.availability[selectedDay.value]);
const lastDay = computed(() =>
    Object.keys(data.value?.availability ?? {}).at(-1),
);

const displayedEvents = computed<EventInput[]>(() =>
    (data.value?.events ?? [])
        .filter((event) => {
            if (kind.value !== 'all' && event.kind !== kind.value) return false;
            return (
                event.kind === 'holiday' ||
                leaveType.value === null ||
                event.leave_type_id === leaveType.value
            );
        })
        .map((event) => {
            const title =
                event.kind === 'holiday'
                    ? [
                          t('Holiday'),
                          event.name,
                          `${event.count} / ${data.value?.people_count}`,
                      ]
                    : [
                          event.employee,
                          t(labels[event.kind]),
                          event.leave_type ?? t('Unavailable'),
                          event.partial ? t('Partial day') : null,
                          event.substitute
                              ? `${t('Substitute')}: ${event.substitute}`
                              : null,
                      ];
            return {
                title: title.filter(Boolean).join(' · '),
                start: event.start,
                end: event.end,
                allDay: true,
                ...eventColors[event.kind],
                borderColor: eventColors[event.kind].backgroundColor,
            };
        }),
);

function displayRange(info: DatesSetArg) {
    const start = info.startStr.slice(0, 10);
    const end = info.endStr.slice(0, 10);
    if (range.value?.start !== start || range.value.end !== end) {
        range.value = { start, end };
    }

    const viewStart = info.view.currentStart.toISOString().slice(0, 10);
    const viewEnd = info.view.currentEnd.toISOString().slice(0, 10);
    if (selectedDay.value < viewStart || selectedDay.value >= viewEnd) {
        selectedDay.value =
            props.today >= viewStart && props.today < viewEnd
                ? props.today
                : viewStart;
    }
}

const options = computed<CalendarOptions>(() => ({
    plugins: [dayGridPlugin, listPlugin],
    locales: [plLocale],
    locale: locale.value,
    timeZone: 'UTC',
    now: props.today,
    initialDate: props.today,
    firstDay: 1,
    initialView: onSmallScreen ? 'listWeek' : 'dayGridMonth',
    headerToolbar: {
        start: 'prev,next today',
        center: 'title',
        end: 'dayGridMonth,dayGridWeek,listWeek',
    },
    buttonText: {
        today: t('Today'),
        month: t('Month'),
        week: t('Week'),
        list: t('Agenda'),
    },
    height: 'auto',
    dayMaxEvents: 3,
    datesSet: displayRange,
    events: displayedEvents.value,
}));

function selectTeam(value: string | number | null) {
    team.value = typeof value === 'number' ? value : null;
    employee.value = null;
    leaveType.value = null;
    people.value = [];
}

watch([range, team, employee, locale, retry], async ([dates], _, onCleanup) => {
    if (!dates) return;

    const controller = new AbortController();
    onCleanup(() => controller.abort());
    data.value = undefined;
    loading.value = true;
    failed.value = false;

    try {
        const response = await fetch(
            calendarEvents({
                query: { ...dates, team: team.value, employee: employee.value },
            }).url,
            {
                signal: controller.signal,
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            },
        );
        if (!response.ok) throw new Error('Calendar request failed');
        const result: CalendarData = await response.json();
        if (controller.signal.aborted) return;
        data.value = result;
        people.value = result.people;
        if (!leaveTypes.value.some(([id]) => id === leaveType.value)) {
            leaveType.value = null;
        }
    } catch {
        if (!controller.signal.aborted) failed.value = true;
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
});
</script>

<template>
    <Head :title="t('Team calendar')" />
    <section class="grid w-full max-w-7xl min-w-0 gap-5 p-4 sm:p-6">
        <h1 class="text-2xl font-semibold">{{ t('Team calendar') }}</h1>

        <div
            class="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-4"
        >
            <AdminField id="calendar-team" :label="t('Team')">
                <AdminSelect
                    id="calendar-team"
                    :model-value="team"
                    @update:model-value="selectTeam"
                >
                    <option :value="null">{{ t('All visible teams') }}</option>
                    <option
                        v-for="item in teams"
                        :key="item.id"
                        :value="item.id"
                    >
                        {{ item.name }}
                    </option>
                </AdminSelect>
            </AdminField>
            <AdminField id="calendar-employee" :label="t('Employee')">
                <AdminSelect
                    id="calendar-employee"
                    v-model="employee"
                    :disabled="!people.length"
                >
                    <option :value="null">
                        {{ t('All visible employees') }}
                    </option>
                    <option
                        v-for="item in people"
                        :key="item.id"
                        :value="item.id"
                    >
                        {{ item.name }}
                    </option>
                </AdminSelect>
            </AdminField>
            <AdminField id="calendar-status" :label="t('Event status')">
                <AdminSelect id="calendar-status" v-model="kind">
                    <option value="all">{{ t('All events') }}</option>
                    <option value="approved">{{ t('Approved') }}</option>
                    <option value="pending">{{ t('Pending') }}</option>
                    <option value="holiday">{{ t('Holiday') }}</option>
                </AdminSelect>
            </AdminField>
            <AdminField id="calendar-leave-type" :label="t('Leave type')">
                <AdminSelect
                    id="calendar-leave-type"
                    v-model="leaveType"
                    :disabled="!leaveTypes.length || kind === 'holiday'"
                >
                    <option :value="null">{{ t('All leave types') }}</option>
                    <option
                        v-for="[id, name] in leaveTypes"
                        :key="id"
                        :value="id"
                    >
                        {{ name }}
                    </option>
                </AdminSelect>
            </AdminField>
        </div>

        <section class="grid gap-3 rounded-xl border bg-card p-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 class="font-semibold">{{ t('Daily availability') }}</h2>
                <AdminField id="availability-date" :label="t('Date')">
                    <Input
                        id="availability-date"
                        v-model="selectedDay"
                        type="date"
                        :min="range?.start"
                        :max="lastDay"
                        :disabled="!data"
                    />
                </AdminField>
            </div>
            <dl
                v-if="daily"
                class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4"
                aria-live="polite"
            >
                <div
                    v-for="[key, label] in [
                        ['available', 'Available'],
                        ['partial', 'Partly available'],
                        ['away', 'Away'],
                        ['off', 'Scheduled off'],
                    ] as const"
                    :key="key"
                >
                    <dt class="text-muted-foreground">{{ t(label) }}</dt>
                    <dd class="text-lg font-semibold">{{ daily[key] }}</dd>
                </div>
            </dl>
            <p
                v-if="daily && !daily.working_day"
                class="text-sm text-muted-foreground"
            >
                {{ t('Non-working day') }}
            </p>
            <p
                v-if="data?.people_count === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('No employees in this selection.') }}
            </p>
        </section>

        <ul
            class="flex flex-wrap gap-x-4 gap-y-2 text-sm"
            :aria-label="t('Calendar legend')"
        >
            <li
                v-for="(label, value) in labels"
                :key="value"
                class="flex items-center gap-2"
            >
                <span
                    aria-hidden="true"
                    class="size-3 rounded-sm"
                    :style="{
                        backgroundColor: eventColors[value].backgroundColor,
                    }"
                />
                {{ t(label) }}
            </li>
        </ul>
        <p v-if="loading" role="status" class="text-sm text-muted-foreground">
            {{ t('Loading calendar…') }}
        </p>
        <div
            v-if="failed"
            role="alert"
            class="flex flex-wrap items-center gap-3 text-sm"
        >
            <span>{{ t('The calendar could not be loaded.') }}</span>
            <Button size="sm" variant="outline" @click="retry++">{{
                t('Try again')
            }}</Button>
        </div>

        <div class="min-w-0 rounded-xl border bg-card p-2 sm:p-4">
            <FullCalendar :options="options" />
        </div>
    </section>
</template>

<style scoped>
:deep(.fc) {
    --fc-border-color: var(--border);
    --fc-page-bg-color: var(--card);
    --fc-neutral-bg-color: var(--muted);
    --fc-list-event-hover-bg-color: var(--muted);
    --fc-today-bg-color: color-mix(in oklab, var(--primary) 10%, transparent);
}
:deep(.fc .fc-toolbar) {
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 0.75rem;
}
:deep(.fc .fc-toolbar-title) {
    font-size: 1.15rem;
    font-weight: 600;
}
:deep(.fc .fc-daygrid-event) {
    font-size: 0.75rem;
}
</style>
