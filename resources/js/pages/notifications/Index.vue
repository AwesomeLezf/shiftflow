<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminPagination from '@/components/administration/AdminPagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { read } from '@/routes/notifications';
import type { Paginated } from '@/types/leave';

defineProps<{
    notifications: Paginated<{
        id: string;
        title: string;
        message: string | null;
        created_at: string;
        read_at: string | null;
        can_open: boolean;
    }>;
}>();
const { locale, t } = useLocale();
const date = computed(
    () =>
        new Intl.DateTimeFormat(locale.value, {
            dateStyle: 'medium',
            timeStyle: 'short',
        }),
);

usePoll(15000, { only: ['notifications', 'unreadNotifications'] });
</script>

<template>
    <Head :title="t('Notifications')" />
    <section class="grid max-w-3xl gap-5 p-4 sm:p-6">
        <h1 class="text-2xl font-semibold">{{ t('Notifications') }}</h1>

        <ul
            v-if="notifications.data.length"
            class="divide-y rounded-xl border bg-card"
        >
            <li
                v-for="entry in notifications.data"
                :key="entry.id"
                class="grid gap-3 p-4"
            >
                <div class="grid gap-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="font-semibold">{{ entry.title }}</h2>
                        <Badge
                            v-if="entry.read_at === null"
                            variant="secondary"
                            >{{ t('Unread') }}</Badge
                        >
                    </div>
                    <p v-if="entry.message" class="text-sm">
                        {{ entry.message }}
                    </p>
                    <time
                        :datetime="entry.created_at"
                        class="text-sm text-muted-foreground"
                        >{{ date.format(new Date(entry.created_at)) }}</time
                    >
                </div>

                <div
                    v-if="entry.can_open || entry.read_at === null"
                    class="flex flex-wrap gap-2"
                >
                    <Button
                        v-if="entry.can_open"
                        as-child
                        size="sm"
                        variant="outline"
                    >
                        <Link
                            :href="read(entry.id)"
                            as="button"
                            :data="{ open: true }"
                            >{{ t('View request') }}</Link
                        >
                    </Button>
                    <Button
                        v-if="entry.read_at === null"
                        as-child
                        size="sm"
                        variant="ghost"
                    >
                        <Link
                            :href="read(entry.id)"
                            as="button"
                            preserve-scroll
                            >{{ t('Mark as read') }}</Link
                        >
                    </Button>
                </div>
            </li>
        </ul>
        <p
            v-else
            class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
        >
            {{ t('You have no notifications yet.') }}
        </p>
        <AdminPagination
            :pages="notifications"
            :label="t('Notification pages')"
        />
    </section>
</template>
