<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { show as hrProfile } from '@/routes/hr-profile';
import { index, show } from '@/routes/people';
import type { NamedEntry } from '@/types/administration';

defineProps<{
    canAccessHr: boolean;
    person: NamedEntry & {
        position: string | null;
        location: string | null;
        work_email: string | null;
        work_phone: string | null;
        team_contacts: (NamedEntry & { managers: NamedEntry[] })[];
    };
}>();
const { t } = useLocale();
</script>

<template>
    <Head :title="person.name" />
    <section class="grid max-w-3xl gap-5 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ person.name }}</h1>
            <Button v-if="canAccessHr" variant="outline" as-child
                ><Link :href="hrProfile(person.id)">{{
                    t('HR profile')
                }}</Link></Button
            >
            <Button variant="outline" as-child
                ><Link :href="index()">{{ t('Back to people') }}</Link></Button
            >
        </header>
        <section class="grid gap-3 rounded-xl border bg-card p-4">
            <h2 class="font-semibold">{{ t('Work contact') }}</h2>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div v-if="person.position">
                    <dt class="text-muted-foreground">{{ t('Position') }}</dt>
                    <dd>{{ person.position }}</dd>
                </div>
                <div v-if="person.location">
                    <dt class="text-muted-foreground">{{ t('Location') }}</dt>
                    <dd>{{ person.location }}</dd>
                </div>
                <div v-if="person.work_email">
                    <dt class="text-muted-foreground">{{ t('Work email') }}</dt>
                    <dd>
                        <a
                            class="wrap-anywhere underline"
                            :href="'mailto:' + person.work_email"
                            >{{ person.work_email }}</a
                        >
                    </dd>
                </div>
                <div v-if="person.work_phone">
                    <dt class="text-muted-foreground">{{ t('Work phone') }}</dt>
                    <dd>
                        <a
                            class="underline"
                            :href="'tel:' + person.work_phone"
                            >{{ person.work_phone }}</a
                        >
                    </dd>
                </div>
            </dl>
            <p
                v-if="!person.work_email && !person.work_phone"
                class="text-sm text-muted-foreground"
            >
                {{ t('No work contact details have been added.') }}
            </p>
        </section>
        <section
            v-if="person.team_contacts.length"
            class="grid gap-3 rounded-xl border bg-card p-4"
        >
            <h2 class="font-semibold">{{ t('Teams and managers') }}</h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="team in person.team_contacts"
                    :key="team.id"
                    class="grid gap-1 py-2"
                >
                    <p class="font-medium">{{ team.name }}</p>
                    <ul
                        v-if="team.managers.length"
                        class="flex flex-wrap gap-x-3"
                    >
                        <li v-for="manager in team.managers" :key="manager.id">
                            <Link :href="show(manager.id)" class="underline">{{
                                manager.name
                            }}</Link>
                        </li>
                    </ul>
                    <p v-else class="text-muted-foreground">
                        {{ t('No team manager assigned.') }}
                    </p>
                </li>
            </ul>
        </section>
    </section>
</template>
