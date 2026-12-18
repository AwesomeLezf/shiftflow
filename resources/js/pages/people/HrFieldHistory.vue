<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { show } from '@/routes/hr-profile';
import type { NamedEntry } from '@/types/administration';
import type { HrValue } from '@/types/hr';
import type { Paginated } from '@/types/leave';

defineProps<{
    person: NamedEntry;
    fieldName: string;
    changes: Paginated<{
        id: number;
        at: string;
        actor: string | null;
        previous: HrValue;
        current: HrValue;
    }> | null;
}>();
const { t } = useLocale();
const { formatDate } = useLeaveFormat();
const display = (value: HrValue) =>
    Array.isArray(value) ? value.join(', ') : (value ?? '—');
</script>

<template>
    <Head :title="t('History') + ' · ' + fieldName" />
    <section class="grid w-full max-w-3xl gap-4 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-2xl font-semibold">
                {{ fieldName }} · {{ t('History') }}
            </h1>
            <Button variant="outline" as-child
                ><Link :href="show(person.id)">{{
                    t('HR profile')
                }}</Link></Button
            >
        </header>
        <p
            v-if="!changes?.data.length"
            class="rounded-xl border bg-card p-4 text-sm"
        >
            {{ t('No changes yet.') }}
        </p>
        <ul v-else class="divide-y rounded-xl border bg-card">
            <li
                v-for="change in changes.data"
                :key="change.id"
                class="grid gap-2 p-4 text-sm"
            >
                <p class="font-medium">
                    {{ formatDate(change.at.slice(0, 10))
                    }}<template v-if="change.actor">
                        · {{ change.actor }}</template
                    >
                </p>
                <dl class="grid gap-2 sm:grid-cols-2">
                    <div class="min-w-0">
                        <dt class="text-muted-foreground">
                            {{ t('Previous value') }}
                        </dt>
                        <dd class="wrap-anywhere whitespace-pre-wrap">
                            {{ display(change.previous) }}
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-muted-foreground">
                            {{ t('New value') }}
                        </dt>
                        <dd class="wrap-anywhere whitespace-pre-wrap">
                            {{ display(change.current) }}
                        </dd>
                    </div>
                </dl>
            </li>
        </ul>
        <nav
            v-if="changes?.prev_page_url || changes?.next_page_url"
            class="flex gap-2"
            :aria-label="t('Pagination')"
        >
            <Button v-if="changes.prev_page_url" variant="outline" as-child
                ><Link :href="changes.prev_page_url">{{
                    t('Previous')
                }}</Link></Button
            >
            <Button v-if="changes.next_page_url" variant="outline" as-child
                ><Link :href="changes.next_page_url">{{
                    t('Next')
                }}</Link></Button
            >
        </nav>
    </section>
</template>
