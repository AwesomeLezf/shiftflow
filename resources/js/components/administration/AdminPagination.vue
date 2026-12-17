<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';

defineProps<{
    pages: { prev_page_url: string | null; next_page_url: string | null };
    label: string;
}>();
const { t } = useLocale();
</script>

<template>
    <nav
        v-if="pages.prev_page_url || pages.next_page_url"
        :aria-label="label"
        class="flex gap-2"
    >
        <Button v-if="pages.prev_page_url" as-child variant="outline">
            <Link :href="pages.prev_page_url">{{ t('Previous') }}</Link>
        </Button>
        <Button v-if="pages.next_page_url" as-child variant="outline">
            <Link :href="pages.next_page_url">{{ t('Next') }}</Link>
        </Button>
    </nav>
</template>
