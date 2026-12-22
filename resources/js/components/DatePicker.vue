<script setup lang="ts">
import { getLocalTimeZone, parseDate, today } from '@internationalized/date';
import type { DateValue } from '@internationalized/date';
import { CalendarDays, ChevronLeft, ChevronRight } from '@lucide/vue';
import {
    CalendarCell,
    CalendarCellTrigger,
    CalendarGrid,
    CalendarGridBody,
    CalendarGridHead,
    CalendarGridRow,
    CalendarHeadCell,
    CalendarHeader,
    CalendarHeading,
    CalendarNext,
    CalendarPrev,
    CalendarRoot,
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { computed, ref, shallowRef } from 'vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';

const props = defineProps<{
    id: string;
    errorId?: string;
    monthDay?: boolean;
    min?: string;
    max?: string;
    disabled?: boolean;
    clearable?: boolean;
}>();
const model = defineModel<string>({ required: true });
const { locale, t } = useLocale();
const open = ref(false);

// A leap year makes February 29 available even when only the month and day are saved.
const referenceYear = 2000;
const firstDate = computed(() =>
    parseDate(props.monthDay ? '2000-01-01' : (props.min ?? '0001-01-01')),
);
const lastDate = computed(() =>
    parseDate(props.monthDay ? '2000-12-31' : (props.max ?? '9999-12-31')),
);
const selectedDate = computed(() => {
    if (!model.value) return null;
    return parseDate(
        props.monthDay ? `${referenceYear}-${model.value}` : model.value,
    );
});
const placeholder = shallowRef<DateValue>(initialDate());
const calendarLabel = computed(() =>
    t(props.monthDay ? 'Day and month' : 'Date'),
);
const monthFormat = computed(
    () =>
        new Intl.DateTimeFormat(locale.value, {
            month: 'long',
            timeZone: 'UTC',
        }),
);
const dayFormat = computed(
    () =>
        new Intl.DateTimeFormat(locale.value, {
            month: 'long',
            day: 'numeric',
            year: props.monthDay ? undefined : 'numeric',
            timeZone: 'UTC',
        }),
);

function clamp(date: DateValue): DateValue {
    if (date.compare(firstDate.value) < 0) return firstDate.value;
    if (date.compare(lastDate.value) > 0) return lastDate.value;
    return date;
}

function initialDate() {
    const currentDay = today(getLocalTimeZone());
    const fallback = props.monthDay
        ? currentDay.set({ year: referenceYear })
        : currentDay;
    return clamp(selectedDate.value ?? fallback);
}

function setOpen(value: boolean) {
    if (value) placeholder.value = initialDate();
    open.value = value;
}

function changeYear(event: Event) {
    const input = event.target as HTMLInputElement;
    const year = input.valueAsNumber;
    if (
        Number.isInteger(year) &&
        year >= firstDate.value.year &&
        year <= lastDate.value.year
    ) {
        placeholder.value = clamp(placeholder.value.set({ year }));
    }
    input.value = String(placeholder.value.year);
}

function selectDay(date: DateValue | undefined) {
    if (!date) return;
    const value = date.toString();
    model.value = props.monthDay ? value.slice(5) : value;
    open.value = false;
}

function clearDate() {
    model.value = '';
    open.value = false;
}
</script>

<template>
    <PopoverRoot :open="open" @update:open="setOpen">
        <PopoverTrigger as-child>
            <Button
                :id="id"
                type="button"
                variant="outline"
                class="w-full justify-between font-normal"
                :disabled="disabled"
                :aria-describedby="
                    errorId ? id + '-value ' + errorId : id + '-value'
                "
                :aria-invalid="errorId ? true : undefined"
            >
                <span :id="id + '-value'">
                    {{
                        selectedDate
                            ? dayFormat.format(selectedDate.toDate('UTC'))
                            : t('Choose a date')
                    }}
                </span>
                <CalendarDays aria-hidden="true" />
            </Button>
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent
                align="start"
                :side-offset="6"
                class="z-50 rounded-xl border bg-popover p-3 text-popover-foreground shadow-md"
            >
                <CalendarRoot
                    v-slot="{ date, grid, weekDays }"
                    v-model:placeholder="placeholder"
                    :model-value="selectedDate"
                    :min-value="firstDate"
                    :max-value="lastDate"
                    :locale="locale"
                    :calendar-label="calendarLabel"
                    :aria-label="calendarLabel"
                    :week-starts-on="1"
                    weekday-format="short"
                    class="[&>div>div[role=heading]]:hidden"
                    initial-focus
                    prevent-deselect
                    @update:model-value="selectDay"
                >
                    <CalendarHeader
                        class="mb-2 flex items-center justify-between gap-2"
                    >
                        <CalendarPrev
                            :class="
                                buttonVariants({
                                    variant: 'outline',
                                    size: 'icon-sm',
                                })
                            "
                            :aria-label="t('Previous month')"
                        >
                            <ChevronLeft aria-hidden="true" />
                        </CalendarPrev>
                        <CalendarHeading
                            aria-live="polite"
                            class="flex items-center gap-2 text-sm font-medium capitalize"
                        >
                            <span>{{
                                monthFormat.format(date.toDate('UTC'))
                            }}</span>
                            <input
                                v-if="
                                    !monthDay &&
                                    firstDate.year !== lastDate.year
                                "
                                type="number"
                                inputmode="numeric"
                                :value="date.year"
                                :min="firstDate.year"
                                :max="lastDate.year"
                                :aria-label="t('Year')"
                                class="h-8 w-18 rounded-md border border-input bg-background px-2 text-sm focus-visible:outline-ring"
                                @change="changeYear"
                                @keydown.enter.prevent="changeYear"
                            />
                            <span v-else-if="!monthDay">{{ date.year }}</span>
                        </CalendarHeading>
                        <CalendarNext
                            :class="
                                buttonVariants({
                                    variant: 'outline',
                                    size: 'icon-sm',
                                })
                            "
                            :aria-label="t('Next month')"
                        >
                            <ChevronRight aria-hidden="true" />
                        </CalendarNext>
                    </CalendarHeader>
                    <CalendarGrid
                        v-for="month in grid"
                        :key="month.value.toString()"
                    >
                        <CalendarGridHead v-if="!monthDay">
                            <CalendarGridRow>
                                <CalendarHeadCell
                                    v-for="(weekday, index) in weekDays"
                                    :key="index"
                                    class="pb-1 text-center text-xs font-normal text-muted-foreground"
                                >
                                    {{ weekday }}
                                </CalendarHeadCell>
                            </CalendarGridRow>
                        </CalendarGridHead>
                        <CalendarGridBody>
                            <CalendarGridRow
                                v-for="week in month.rows"
                                :key="week[0].toString()"
                            >
                                <CalendarCell
                                    v-for="day in week"
                                    :key="day.toString()"
                                    :date="day"
                                >
                                    <CalendarCellTrigger
                                        :day="day"
                                        :month="month.value"
                                        :aria-label="
                                            dayFormat.format(day.toDate('UTC'))
                                        "
                                        :class="
                                            buttonVariants({
                                                variant: 'ghost',
                                                size: 'icon-sm',
                                            })
                                        "
                                        class="cursor-pointer data-[outside-view]:invisible data-[selected]:bg-primary data-[selected]:text-primary-foreground"
                                    />
                                </CalendarCell>
                            </CalendarGridRow>
                        </CalendarGridBody>
                    </CalendarGrid>
                </CalendarRoot>
                <Button
                    v-if="clearable && selectedDate"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="mt-2 w-full"
                    @click="clearDate"
                >
                    {{ t('Clear date') }}
                </Button>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
