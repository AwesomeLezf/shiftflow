<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import type { Locale } from '@/composables/useLocale';
import { update } from '@/routes/language';

const { locale, t } = useLocale();
const processing = ref(false);
const languages = [
    { code: 'en', name: 'English' },
    { code: 'pl', name: 'Polski' },
] as const;

function changeLanguage(nextLocale: Locale) {
    if (nextLocale === locale.value || processing.value) return;

    processing.value = true;
    router.post(
        update().url,
        { locale: nextLocale },
        {
            preserveScroll: true,
            onSuccess: (page) => {
                document.documentElement.lang = page.props.locale;
                router.flushAll();
            },
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <div
        role="group"
        :aria-label="t('Language')"
        class="inline-flex shrink-0 gap-0.5 rounded-lg border p-0.5"
    >
        <Button
            v-for="language in languages"
            :key="language.code"
            type="button"
            size="sm"
            :variant="locale === language.code ? 'secondary' : 'ghost'"
            :aria-label="language.name"
            :aria-pressed="locale === language.code"
            :disabled="processing"
            :lang="language.code"
            @click="changeLanguage(language.code)"
        >
            {{ language.code.toUpperCase() }}
        </Button>
    </div>
</template>
