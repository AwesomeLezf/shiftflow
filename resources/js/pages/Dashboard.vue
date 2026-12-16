<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { dashboard } from '@/routes';

const page = usePage();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Dashboard" />

    <section class="grid gap-1 p-6">
        <h1 class="text-2xl font-semibold">Dashboard</h1>
        <p class="text-muted-foreground">
            Signed in as {{ page.props.auth.user.name }}.
        </p>
    </section>
</template>
