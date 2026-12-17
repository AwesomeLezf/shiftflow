import { usePage } from '@inertiajs/vue3';
import {
    Building2,
    CalendarDays,
    ClipboardCheck,
    UserRound,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';
import { index as approvals } from '@/routes/approvals';
import { show as teamCalendar } from '@/routes/team-calendar';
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

        if (page.props.auth.canViewTeamCalendar) {
            links.push({
                title: t('Team calendar'),
                href: teamCalendar().url,
                icon: CalendarDays,
            });
        }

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
