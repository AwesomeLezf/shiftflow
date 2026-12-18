import { usePage } from '@inertiajs/vue3';
import {
    Building2,
    CalendarDays,
    ClipboardCheck,
    ContactRound,
    ClipboardList,
    CalendarPlus,
    UserRound,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';
import { index as approvals } from '@/routes/approvals';
import {
    create as newRequest,
    index as myRequests,
} from '@/routes/leave-requests';
import { index as people } from '@/routes/people';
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
        const links: NavItem[] = [];

        if (page.props.auth.canViewTeamCalendar) {
            links.push(
                {
                    title: t('Request time off'),
                    href: newRequest().url,
                    icon: CalendarPlus,
                },
                {
                    title: t('My requests'),
                    href: myRequests().url,
                    icon: ClipboardList,
                },
            );
            links.push({
                title: t('Team calendar'),
                href: teamCalendar().url,
                icon: CalendarDays,
            });
        }

        if (page.props.auth.canViewPeople) {
            links.push({
                title: t('People'),
                href: people().url,
                icon: ContactRound,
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

export function useWorkspaceLinks() {
    const page = usePage();

    return computed(() =>
        page.props.auth.workspaces.map(({ key, label, href }) => ({
            key,
            title: label,
            href,
            icon: icons[key],
        })),
    );
}
