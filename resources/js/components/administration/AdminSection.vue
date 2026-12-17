<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useLocale } from '@/composables/useLocale';
import { index as catalog } from '@/routes/administration/catalog';
import { index as employees } from '@/routes/administration/employees';
import { show as settings } from '@/routes/administration/settings';
import { index as teams } from '@/routes/administration/teams';

const props = defineProps<{
    title: string;
    section: 'employees' | 'teams' | 'positions' | 'settings';
}>();
const { t } = useLocale();
const tabs = [
    { key: 'employees', label: 'Employees', href: employees() },
    { key: 'teams', label: 'Teams', href: teams() },
    { key: 'positions', label: 'Positions', href: catalog('positions') },
    { key: 'settings', label: 'Organization settings', href: settings() },
];
</script>

<template>
    <Head :title="props.title" />
    <section class="mx-auto grid w-full max-w-6xl gap-6 p-4 sm:p-6">
        <nav
            :aria-label="t('Administration')"
            class="flex flex-wrap gap-1 border-b pb-2"
        >
            <Link
                v-for="tab in tabs"
                :key="tab.key"
                :href="tab.href"
                :aria-current="tab.key === section ? 'true' : undefined"
                class="rounded-md px-3 py-2 text-sm font-medium hover:bg-accent"
                :class="
                    tab.key === section
                        ? 'bg-accent text-accent-foreground'
                        : 'text-muted-foreground'
                "
            >
                {{ t(tab.label) }}
            </Link>
        </nav>

        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ title }}</h1>
            <slot name="actions" />
        </header>

        <slot />
    </section>
</template>
