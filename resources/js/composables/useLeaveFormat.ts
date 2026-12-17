import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

export function useLeaveFormat() {
    const { locale } = useLocale();
    const date = computed(
        () =>
            new Intl.DateTimeFormat(locale.value, {
                dateStyle: 'medium',
                timeZone: 'UTC',
            }),
    );
    const amount = computed(
        () =>
            new Intl.NumberFormat(locale.value, {
                maximumFractionDigits: 2,
            }),
    );

    return {
        formatDate: (value: string) =>
            date.value.format(new Date(value + 'T00:00:00Z')),
        formatAmount: (hundredths: number) =>
            amount.value.format(hundredths / 100),
    };
}
