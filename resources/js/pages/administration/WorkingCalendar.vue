<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { update } from '@/routes/administration/working-calendar';

const props = defineProps<{
    calendar: { working_days: number[]; minutes_per_workday: number };
}>();
const { t } = useLocale();
const form = useForm({
    ...props.calendar,
    working_days: [...props.calendar.working_days],
});
const weekdays = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
];
</script>

<template>
    <AdminSection
        :title="t('Working calendar')"
        section="leave"
        leave-section="calendar"
    >
        <form
            class="grid max-w-xl gap-5 rounded-xl border bg-card p-4 sm:p-5"
            @submit.prevent="form.patch(update().url, { preserveScroll: true })"
        >
            <fieldset class="grid gap-3">
                <legend class="mb-3 text-sm font-medium">
                    {{ t('Working days') }}
                </legend>
                <label
                    v-for="(day, index) in weekdays"
                    :key="day"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        v-model="form.working_days"
                        type="checkbox"
                        class="size-4 accent-primary"
                        :value="index + 1"
                    />
                    {{ t(day) }}
                </label>
                <InputError :message="form.errors.working_days" />
                <InputError
                    v-for="(error, key) in form.errors"
                    v-show="String(key).startsWith('working_days.')"
                    :key="key"
                    :message="error"
                />
            </fieldset>

            <AdminField
                id="workday-minutes"
                :label="t('Minutes per working day')"
                :error="form.errors.minutes_per_workday"
                v-slot="{ errorId }"
            >
                <Input
                    id="workday-minutes"
                    v-model="form.minutes_per_workday"
                    type="number"
                    min="1"
                    max="1440"
                    required
                    :aria-describedby="errorId"
                />
                <p class="text-sm text-muted-foreground">
                    {{ t('For example, enter 480 for an eight-hour workday.') }}
                </p>
            </AdminField>
            <Button type="submit" class="w-fit" :disabled="form.processing">{{
                t('Save changes')
            }}</Button>
        </form>
    </AdminSection>
</template>
