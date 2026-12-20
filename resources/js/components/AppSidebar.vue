<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminNavigation from '@/components/administration/AdminNavigation.vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import {
    useWorkspaceLinks,
    useWorkspaceNavigation,
} from '@/composables/useWorkspaceNavigation';
import { dashboard } from '@/routes';
import { index as employees } from '@/routes/administration/employees';
import { index as approvals } from '@/routes/approvals';
import {
    create as newRequest,
    index as myRequests,
} from '@/routes/leave-requests';

const { currentUrl } = useCurrentUrl();
const workspaceLinks = useWorkspaceLinks();
const navigation = useWorkspaceNavigation();
const administration = computed(() =>
    workspaceLinks.value.some(
        ({ key, href }) =>
            key === 'administration' &&
            (currentUrl.value === href ||
                currentUrl.value.startsWith(href + '/')),
    ),
);
const team = computed(() =>
    workspaceLinks.value.some(
        ({ key, href }) =>
            key === 'team' &&
            (currentUrl.value === href || currentUrl.value === approvals().url),
    ),
);
const workspaces = computed(() =>
    workspaceLinks.value.map((item) => ({
        ...item,
        href: item.key === 'administration' ? employees().url : item.href,
        isActive:
            item.key === 'administration'
                ? administration.value
                : item.key === 'team'
                  ? team.value
                  : !administration.value && !team.value,
    })),
);
const items = computed(() =>
    team.value
        ? navigation.value.filter(
              ({ href }) =>
                  href !== newRequest().url && href !== myRequests().url,
          )
        : navigation.value,
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader
            class="group-data-[collapsible=icon]:items-center group-data-[collapsible=icon]:px-0"
        >
            <Link
                :href="dashboard()"
                class="flex items-center gap-2 rounded-lg p-2 group-data-[collapsible=icon]:p-0 group-data-[collapsible=icon]:[&>div]:sr-only hover:bg-sidebar-accent focus-visible:ring-2 focus-visible:ring-sidebar-ring"
            >
                <AppLogo />
            </Link>
        </SidebarHeader>

        <SidebarContent class="gap-4">
            <NavMain label="Workspaces" :items="workspaces" />
            <AdminNavigation v-if="administration" />
            <NavMain
                v-else-if="items.length"
                :label="team ? 'Team workspace' : 'Time off'"
                :items="items"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
