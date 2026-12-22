<script setup lang="ts">
import { CalendarDate } from '@internationalized/date';
import type { DateValue } from '@internationalized/date';
import { CalendarDays, ChevronLeft, ChevronRight } from '@lucide/vue';
import {
    CalendarCell,
    CalendarCellTrigger,
    CalendarGrid,
    CalendarGridBody,
    CalendarGridRow,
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
import { computed, ref } from 'vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';

defineProps<{ id: string; errorId?: string }>();
const model = defineModel<string>({ required: true });
const { locale, t } = useLocale();
const open = ref(false);

// A leap year makes all month-day combinations available, including February 29.
const year = 2000;
const firstDate = new CalendarDate(year, 1, 1);
const lastDate = new CalendarDate(year, 12, 31);
const initialDate = new CalendarDate(year, new Date().getMonth() + 1, 1);
const selectedDate = computed(() => {
    if (!model.value) return null;
    const [month, day] = model.value.split('-').map(Number);
    return new CalendarDate(year, month, day);
});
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
            timeZone: 'UTC',
        }),
);

function selectDay(date: DateValue | undefined) {
    if (!date) return;
    model.value = date.toString().slice(5);
    open.value = false;
}
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                :id="id"
                type="button"
                variant="outline"
                class="w-full justify-between font-normal"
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
                    v-slot="{ date, grid }"
                    :model-value="selectedDate"
                    :default-placeholder="selectedDate ?? initialDate"
                    :min-value="firstDate"
                    :max-value="lastDate"
                    :locale="locale"
                    :calendar-label="t('Day and month')"
                    :aria-label="t('Day and month')"
                    :week-starts-on="1"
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
                            class="text-sm font-medium capitalize"
                        >
                            {{ monthFormat.format(date.toDate('UTC')) }}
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
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
