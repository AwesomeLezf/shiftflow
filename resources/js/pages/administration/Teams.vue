<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminBulkDelete from '@/components/administration/AdminBulkDelete.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { create, destroySelected, show } from '@/routes/administration/teams';
import type { NamedEntry } from '@/types/administration';

const props = defineProps<{
    teams: (NamedEntry & { members_count: number; managers_count: number })[];
}>();
const selected = ref<number[]>([]);
const selectable = computed(() => props.teams.map((team) => team.id));
const { locale, t } = useLocale();
</script>

<template>
    <AdminSection
        :title="t('Teams')"
        :description="t('Assign employees and managers to teams.')"
    >
        <template #actions>
            <Button as-child
                ><Link :href="create()"
                    ><Plus aria-hidden="true" />{{ t('Add team') }}</Link
                ></Button
            >
        </template>

        <AdminBulkDelete
            v-model="selected"
            :ids="selectable"
            :url="destroySelected().url"
            description="Deleting the selected teams will also remove their member and manager assignments."
        />
        <div
            v-if="teams.length"
            class="overflow-x-auto rounded-xl border bg-card"
        >
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50 text-muted-foreground">
                    <tr>
                        <th scope="col" class="w-10 p-3">
                            <span class="sr-only">{{ t('Selection') }}</span>
                        </th>
                        <th scope="col" class="p-3">{{ t('Team') }}</th>
                        <th scope="col" class="p-3">{{ t('Members') }}</th>
                        <th scope="col" class="p-3">
                            {{ t('Team managers') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="team in teams"
                        :key="team.id"
                        class="border-t transition-colors focus-within:bg-muted/40 hover:bg-muted/40"
                    >
                        <td class="p-3">
                            <input
                                v-model="selected"
                                type="checkbox"
                                class="size-4 accent-primary"
                                :value="team.id"
                                :aria-label="
                                    t('Select :name').replace(
                                        ':name',
                                        team.name,
                                    )
                                "
                            />
                        </td>
                        <td class="p-3">
                            <Link
                                :href="show(team.id)"
                                class="font-semibold text-primary underline-offset-4 hover:underline"
                                >{{ team.name }}</Link
                            >
                        </td>
                        <td class="p-3">
                            {{ team.members_count.toLocaleString(locale) }}
                        </td>
                        <td class="p-3">
                            {{ team.managers_count.toLocaleString(locale) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-else
            class="rounded-xl border bg-card p-5 text-sm text-muted-foreground"
        >
            {{ t('No teams yet.') }}
        </p>
    </AdminSection>
</template>
