import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export type Locale = 'en' | 'pl';

export function useLocale() {
    const page = usePage();
    const locale = computed(() => page.props.locale);

    return {
        locale,
        t: (message: string) => page.props.translations[message] ?? message,
    };
}
