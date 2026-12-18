<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { index, show } from '@/routes/people';
import type { NamedEntry } from '@/types/administration';
import type { Paginated } from '@/types/leave';

type DirectoryPerson = NamedEntry & {
    position: string | null;
    location: string | null;
    teams: string[];
};
const props = defineProps<{
    people: Paginated<DirectoryPerson>;
    teams: NamedEntry[];
    filters: { search: string; team: number | null };
}>();
const { t } = useLocale();
const search = ref(props.filters.search);
const team = ref(props.filters.team);
const searching = ref(false);

function applyFilters() {
    router.get(
        index().url,
        { search: search.value, team: team.value },
        {
            preserveScroll: true,
            onStart: () => {
                searching.value = true;
            },
            onFinish: () => {
                searching.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="t('People')" />
    <section class="grid w-full max-w-5xl gap-5 p-4 sm:p-6">
        <h1 class="text-2xl font-semibold">{{ t('People') }}</h1>
        <form
            class="flex flex-wrap items-end gap-3"
            @submit.prevent="applyFilters"
        >
            <AdminField
                id="people-search"
                class="min-w-52"
                :label="t('Search by name')"
            >
                <Input
                    id="people-search"
                    v-model="search"
                    type="search"
                    maxlength="100"
                />
            </AdminField>
            <AdminField id="people-team" :label="t('Team')">
                <AdminSelect id="people-team" v-model="team">
                    <option :value="null">{{ t('All teams') }}</option>
                    <option
                        v-for="item in teams"
                        :key="item.id"
                        :value="item.id"
                    >
                        {{ item.name }}
                    </option>
                </AdminSelect>
            </AdminField>
            <Button type="submit" :disabled="searching">{{
                t('Search')
            }}</Button>
        </form>
        <p v-if="searching" role="status" class="text-sm text-muted-foreground">
            {{ t('Searching…') }}
        </p>
        <p
            v-if="!people.data.length"
            class="rounded-xl border bg-card p-4 text-sm"
        >
            {{ t('No people match the filters.') }}
        </p>
        <ul
            v-else
            :aria-busy="searching"
            class="divide-y rounded-xl border bg-card"
        >
            <li
                v-for="person in people.data"
                :key="person.id"
                class="grid gap-1 p-4"
            >
                <Link
                    :href="show(person.id)"
                    class="w-fit font-medium hover:underline"
                    >{{ person.name }}</Link
                >
                <p
                    v-if="person.position || person.location"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        [person.position, person.location]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                </p>
                <p v-if="person.teams.length" class="text-sm">
                    {{ person.teams.join(', ') }}
                </p>
            </li>
        </ul>
        <nav
            v-if="people.prev_page_url || people.next_page_url"
            class="flex gap-2"
            :aria-label="t('Pagination')"
        >
            <Button v-if="people.prev_page_url" variant="outline" as-child
                ><Link :href="people.prev_page_url">{{
                    t('Previous')
                }}</Link></Button
            >
            <Button v-if="people.next_page_url" variant="outline" as-child
                ><Link :href="people.next_page_url">{{
                    t('Next')
                }}</Link></Button
            >
        </nav>
    </section>
</template>
