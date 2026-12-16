import { usePage } from '@inertiajs/vue3';
import { Building2, UserRound, Users } from '@lucide/vue';
import { computed } from 'vue';
import type { NavItem } from '@/types';

const icons = {
    personal: UserRound,
    team: Users,
    administration: Building2,
};

export function useWorkspaceNavigation() {
    const page = usePage();

    return computed<NavItem[]>(() =>
        page.props.auth.workspaces.map(({ key, label, href }) => ({
            title: label,
            href,
            icon: icons[key],
        })),
    );
}
