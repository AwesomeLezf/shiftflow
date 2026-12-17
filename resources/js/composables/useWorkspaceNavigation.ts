import { usePage } from '@inertiajs/vue3';
import { Building2, ClipboardCheck, UserRound, Users } from '@lucide/vue';
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';
import { index as approvals } from '@/routes/approvals';
import type { NavItem } from '@/types';

const icons = {
    personal: UserRound,
    team: Users,
    administration: Building2,
};

export function useWorkspaceNavigation() {
    const page = usePage();

    const { t } = useLocale();

    return computed<NavItem[]>(() => {
        const links: NavItem[] = page.props.auth.workspaces.map(
            ({ key, label, href }) => ({
                title: label,
                href,
                icon: icons[key],
            }),
        );

        if (page.props.auth.canViewApprovals) {
            links.push({
                title: t('Approvals'),
                href: approvals().url,
                icon: ClipboardCheck,
            });
        }

        return links;
    });
}
