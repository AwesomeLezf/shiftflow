import type { EmployeeRole } from '@/types';

export type NamedEntry = { id: number; name: string };
export type Location = NamedEntry & { timezone: string };

export const roleLabels: Record<EmployeeRole, string> = {
    employee: 'Employee',
    team_manager: 'Team manager',
    administrator: 'Administrator',
};

export type Employee = {
    id: number;
    user: NamedEntry & { email: string };
    role: EmployeeRole;
    is_active: boolean;
    hired_on: string | null;
    work_percentage: number;
    work_phone: string | null;
    birthday_month_day: string | null;
    location?: NamedEntry | null;
    position_id: number | null;
    contract_type_id: number | null;
    location_id: number | null;
    position: NamedEntry | null;
    teams: (NamedEntry & { pivot: { is_manager: boolean | number } })[];
};

export type TeamWithMembers = NamedEntry & {
    members: { id: number; pivot: { is_manager: boolean | number } }[];
};

export type TeamFormEmployee = Pick<Employee, 'id' | 'user' | 'role' | 'is_active'>;
