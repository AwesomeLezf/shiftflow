<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import HrValueField from '@/components/people/HrValueField.vue';
import { useLocale } from '@/composables/useLocale';
import type { NamedEntry } from '@/types/administration';
import type { HrProfileField } from '@/types/hr';

defineProps<{ person: NamedEntry; fields: HrProfileField[] }>();
const { t } = useLocale();
</script>

<template>
    <Head :title="t('HR profile')" />
    <section class="grid w-full max-w-3xl gap-4 p-4 sm:p-6">
        <h1 class="text-2xl font-semibold">
            {{ t('HR profile') }} · {{ person.name }}
        </h1>
        <p v-if="!fields.length" class="rounded-xl border bg-card p-4 text-sm">
            {{ t('No HR fields are visible.') }}
        </p>
        <HrValueField
            v-for="field in fields"
            :key="field.id"
            :employee="person.id"
            :field="field"
        />
    </section>
</template>
