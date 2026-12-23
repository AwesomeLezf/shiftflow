<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminBulkDelete from '@/components/administration/AdminBulkDelete.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import TeamForm from '@/components/administration/TeamForm.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { create, destroySelected, show } from '@/routes/administration/teams';
import type {
    NamedEntry,
    TeamFormEmployee,
    TeamWithMembers,
} from '@/types/administration';

const props = defineProps<{
    teams: (NamedEntry & { members_count: number; managers_count: number })[];
    team: TeamWithMembers | null;
    employees: TeamFormEmployee[];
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
        <template v-if="team" #actions>
            <Button as-child>
                <Link :href="create()">
                    <Plus aria-hidden="true" />{{ t('Add another team') }}
                </Link>
            </Button>
        </template>

        <div class="grid items-start gap-5 lg:grid-cols-2">
            <div class="grid min-w-0 gap-3">
                <AdminBulkDelete
                    v-model="selected"
                    :ids="selectable"
                    :url="destroySelected().url"
                    description="Deleting the selected teams will also remove their member and manager assignments."
                />
                <ul
                    v-if="teams.length"
                    class="divide-y rounded-xl border bg-card"
                >
                    <li
                        v-for="entry in teams"
                        :key="entry.id"
                        class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-2 p-3 first:rounded-t-xl last:rounded-b-xl"
                        :class="{ 'bg-muted/40': entry.id === team?.id }"
                    >
                        <input
                            v-model="selected"
                            :id="`team-select-${entry.id}`"
                            type="checkbox"
                            class="mt-1 size-4 accent-primary"
                            :value="entry.id"
                            :aria-label="
                                t('Select :name').replace(':name', entry.name)
                            "
                        />
                        <div class="min-w-0 break-words">
                            <label
                                :for="`team-select-${entry.id}`"
                                class="font-medium"
                                >{{ entry.name }}</label
                            >
                            <dl
                                class="flex flex-wrap gap-x-3 text-sm text-muted-foreground"
                            >
                                <div class="flex gap-1">
                                    <dt>{{ t('Members') }}</dt>
                                    <dd>
                                        {{ entry.members_count.toLocaleString(locale) }}
                                    </dd>
                                </div>
                                <div class="flex gap-1">
                                    <dt>{{ t('Team managers') }}</dt>
                                    <dd>
                                        {{ entry.managers_count.toLocaleString(locale) }}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                        <Button size="sm" variant="outline" as-child>
                            <Link
                                :href="show(entry.id)"
                                :aria-current="
                                    entry.id === team?.id ? 'page' : undefined
                                "
                                :aria-label="t('Edit') + ' ' + entry.name"
                                >{{ t('Edit') }}</Link
                            >
                        </Button>
                    </li>
                </ul>
                <p
                    v-else
                    class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
                >
                    {{ t('No teams yet.') }}
                </p>
            </div>
            <TeamForm
                :key="team?.id ?? 'new'"
                :team="team"
                :employees="employees"
                :class="{ 'order-first lg:order-none': team }"
            />
        </div>
    </AdminSection>
</template>
