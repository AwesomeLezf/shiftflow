import type { NamedEntry } from '@/types/administration';

export const unitLabels = { days: 'Days', hours: 'Hours' };
export const balanceLabels = {
    own: 'Own balance',
    shared: 'Shared balance',
    unlimited: 'No limit',
};
export type LeaveUnit = keyof typeof unitLabels;
export type BalanceMode = keyof typeof balanceLabels;

export type LeaveType = NamedEntry & {
    description: string | null;
    unit: LeaveUnit;
    balance_mode: BalanceMode;
    balance_source_id: number | null;
    balance_source: NamedEntry | null;
};
export type LeaveEmployee = {
    id: number;
    user: NamedEntry & { email: string };
};
export type LeaveBalance = {
    id: number;
    employee_profile_id: number;
    leave_type_id: number;
    year: number;
    amount_hundredths: number;
    employee: { user: NamedEntry };
    leave_type: NamedEntry & { unit: LeaveUnit };
};
export type Paginated<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type LeaveRequestSummary = {
    unit: LeaveUnit;
    working_days: number;
    minutes_per_day: number | null;
    amount_hundredths: number;
    pool_name: string | null;
    approver_name: string;
    periods: {
        year: number;
        amount_hundredths: number;
        available_hundredths: number | null;
        remaining_hundredths: number | null;
    }[];
};

export type LeaveOverview = {
    year: number;
    pending_count: number;
    balances: {
        id: number;
        name: string;
        unit: LeaveUnit;
        reserved_hundredths: number;
        available_hundredths: number;
    }[];
};
