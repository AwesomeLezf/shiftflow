<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { index } from '@/routes/notifications';

const page = usePage();
const { locale, t } = useLocale();
</script>

<template>
    <Button
        v-if="page.props.unreadNotifications !== null"
        as-child
        variant="ghost"
    >
        <Link :href="index()">
            <Bell class="size-4" aria-hidden="true" />
            <span class="sr-only sm:not-sr-only">{{ t('Notifications') }}</span>
            <Badge
                v-if="page.props.unreadNotifications > 0"
                variant="secondary"
            >
                <span class="sr-only">{{ t('Unread') }}</span>
                {{ page.props.unreadNotifications.toLocaleString(locale) }}
            </Badge>
        </Link>
    </Button>
</template>
