export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    /* @chisel-2fa */
    two_factor_enabled?: boolean;
    /* @end-chisel-2fa */
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    workspaces: WorkspaceLink[];
    canViewApprovals: boolean;
    canViewTeamCalendar: boolean;
    canViewPeople: boolean;
    showSetupGuide: boolean;
};

export type EmployeeRole = 'employee' | 'team_manager' | 'administrator';

export type Workspace = 'personal' | 'team' | 'administration';

export type WorkspaceLink = {
    key: Workspace;
    label: string;
    href: string;
};

export type EmployeeProfile = {
    id: number;
    role: EmployeeRole;
    organization: {
        name: string;
        timezone: string;
    };
};

/* @chisel-passkeys */
export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};
/* @end-chisel-passkeys */

/* @chisel-2fa */
export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
/* @end-chisel-2fa */
