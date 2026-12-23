<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Badge } from '@/components/ui/badge';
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
    <AdminSection :title="t('Organization settings')">
        <form
            class="grid max-w-2xl gap-4 rounded-xl border bg-card p-4 sm:p-5"
            aria-labelledby="organization-general"
            @submit.prevent="form.patch(update().url)"
        >
            <h2 id="organization-general" class="font-semibold">
                {{ t('General settings') }}
            </h2>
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

        <div class="grid max-w-2xl gap-4 sm:grid-cols-2">
            <section
                class="flex flex-col items-start gap-3 rounded-xl border bg-card p-4 sm:p-5"
                aria-labelledby="organization-locations"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <h2 id="organization-locations" class="font-semibold">
                        {{ t('Locations') }}
                    </h2>
                    <Badge variant="secondary">{{ t('Optional') }}</Badge>
                </div>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Use locations for branches with different time zones, leave policies, or approval workflows.',
                        )
                    }}
                </p>
                <Button variant="outline" class="mt-auto" as-child>
                    <Link :href="catalog('locations')">
                        {{ t('Manage locations') }}
                    </Link>
                </Button>
            </section>

            <section
                class="flex flex-col items-start gap-3 rounded-xl border bg-card p-4 sm:p-5"
                aria-labelledby="organization-contract-types"
            >
                <h2 id="organization-contract-types" class="font-semibold">
                    {{ t('Contract types') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Manage the contract types available in employee profiles.',
                        )
                    }}
                </p>
                <Button variant="outline" class="mt-auto" as-child>
                    <Link :href="catalog('contract-types')">
                        {{ t('Manage contract types') }}
                    </Link>
                </Button>
            </section>
        </div>
    </AdminSection>
</template>
