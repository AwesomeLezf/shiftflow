<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useLocale } from '@/composables/useLocale';
import type { NavItem } from '@/types';

defineProps<{
    items: NavItem[];
    label: string;
    matchChildren?: boolean;
}>();

const { currentUrl, isCurrentUrl } = useCurrentUrl();
const { setOpenMobile } = useSidebar();
const { t } = useLocale();

function isActive(item: NavItem, matchChildren: boolean) {
    const href = typeof item.href === 'string' ? item.href : item.href.url;

    return (
        item.isActive ??
        (isCurrentUrl(item.href) ||
            (matchChildren && currentUrl.value.startsWith(href + '/')))
    );
}
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>{{ t(label) }}</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="isActive(item, !!matchChildren)"
                    :tooltip="item.title"
                >
                    <Link
                        :href="item.href"
                        :aria-current="
                            isActive(item, !!matchChildren) ? 'page' : undefined
                        "
                        @click="setOpenMobile(false)"
                    >
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
