<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { importXml, index } from '@/routes/administration/holiday-calendars';

const props = defineProps<{ calendarId: number }>();
const { t } = useLocale();
const xmlForm = useForm<{ file: File | null }>({ file: null });
const xmlExample =
    '<holidays><holiday date="2027-01-02" name="Company day off" /></holidays>';

function selectXml(event: Event) {
    const input = event.target as HTMLInputElement;
    xmlForm.file = input.files?.[0] ?? null;
}

function uploadXml() {
    if (xmlForm.file === null) return;
    xmlForm.post(importXml(props.calendarId).url);
}
</script>

<template>
    <AdminSection
        :title="t('Import days off from XML')"
        :description="
            t('Use a full date for each entry. Dates already saved are kept.')
        "
    >
        <template #actions>
            <Button as-child variant="outline" class="ml-auto self-start">
                <Link :href="index({ query: { calendar: calendarId } })">
                    {{ t('Back to holiday calendar') }}
                </Link>
            </Button>
        </template>

        <form
            class="grid gap-4 rounded-xl border bg-card p-4"
            @submit.prevent="uploadXml"
        >
            <pre class="overflow-x-auto rounded-md border p-3 text-xs">{{
                xmlExample
            }}</pre>
            <AdminField
                id="holiday-xml"
                :label="t('XML file')"
                :error="xmlForm.errors.file"
                v-slot="{ errorId }"
            >
                <input
                    id="holiday-xml"
                    type="file"
                    accept=".xml,application/xml,text/xml"
                    class="block w-full text-sm file:mr-3 file:rounded-md file:border file:bg-secondary file:px-3 file:py-2 file:text-secondary-foreground"
                    :aria-describedby="errorId"
                    required
                    @change="selectXml"
                />
            </AdminField>
            <Button
                class="w-fit"
                type="submit"
                :disabled="xmlForm.file === null || xmlForm.processing"
            >
                {{ t('Import XML') }}
            </Button>
        </form>
    </AdminSection>
</template>
