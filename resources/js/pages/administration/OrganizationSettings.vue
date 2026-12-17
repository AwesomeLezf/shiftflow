<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { index as catalog } from '@/routes/administration/catalog';
import { update } from '@/routes/administration/settings';

const props = defineProps<{
    organization: { name: string; timezone: string };
    timezones: string[];
}>();

const { t } = useLocale();
const form = useForm({ ...props.organization });
</script>

<template>
    <AdminSection :title="t('Organization settings')" section="settings">
        <div class="flex flex-wrap gap-2">
            <Button variant="outline" as-child
                ><Link :href="catalog('locations')">{{
                    t('Locations')
                }}</Link></Button
            >
            <Button variant="outline" as-child
                ><Link :href="catalog('contract-types')">{{
                    t('Contract types')
                }}</Link></Button
            >
        </div>
        <form
            class="grid max-w-2xl gap-4 rounded-xl border bg-card p-4 sm:p-5"
            @submit.prevent="form.patch(update().url)"
        >
            <AdminField
                id="organization-name"
                :label="t('Organization name')"
                :error="form.errors.name"
                v-slot="{ errorId }"
            >
                <Input
                    id="organization-name"
                    v-model="form.name"
                    required
                    maxlength="255"
                    :aria-describedby="errorId"
                />
            </AdminField>
            <AdminField
                id="timezone"
                :label="t('Time zone')"
                :error="form.errors.timezone"
                v-slot="{ errorId }"
            >
                <AdminSelect
                    id="timezone"
                    v-model="form.timezone"
                    :aria-describedby="errorId"
                >
                    <option
                        v-for="timezone in timezones"
                        :key="timezone"
                        :value="timezone"
                    >
                        {{ timezone }}
                    </option>
                </AdminSelect>
            </AdminField>
            <Button type="submit" class="w-fit" :disabled="form.processing">{{
                t('Save changes')
            }}</Button>
        </form>
    </AdminSection>
</template>
