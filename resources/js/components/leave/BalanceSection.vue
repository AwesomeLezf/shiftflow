<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AdminSection from '@/components/administration/AdminSection.vue';

defineProps<{ isAdmin: boolean; title: string }>();
</script>

<template>
    <AdminSection
        v-if="isAdmin"
        :title="title"
        section="leave"
        leave-section="balances"
    >
        <template #actions><slot name="actions" /></template>
        <slot />
    </AdminSection>
    <template v-else>
        <Head :title="title" />
        <section class="grid max-w-5xl gap-5 p-4 sm:p-6">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold">{{ title }}</h1>
                <slot name="actions" />
            </header>
            <slot />
        </section>
    </template>
</template>
