import type { NamedEntry } from '@/types/administration';

export const unitLabels = { days: 'Days', hours: 'Hours' };
export const balanceLabels = {
    own: 'Own balance',
    shared: 'Shared balance',
    unlimited: 'No limit',
};
export type LeaveUnit = keyof typeof unitLabels;
export type RequestReasonMode = 'hidden' | 'optional' | 'required';
export type BalanceMode = keyof typeof balanceLabels;

export type LeaveType = NamedEntry & {
    description: string | null;
    unit: LeaveUnit;
    balance_mode: BalanceMode;
    balance_source_id: number | null;
    balance_source: NamedEntry | null;
    annual_allowance_hundredths: number | null;
    prorate_first_year: boolean;
    availability: 'everyone' | 'contract_types';
    eligible_contract_types: NamedEntry[];
    show_name_in_team_calendar: boolean;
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
    approval_steps: number;
    warnings: string[];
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
        used_hundredths: number;
        available_hundredths: number;
    }[];
};

export const requestStatusLabels = {
    pending: 'Pending',
    approved: 'Approved',
    rejected: 'Rejected',
    withdrawn: 'Withdrawn',
    cancelled: 'Cancelled',
};

export type LeaveRequestStatus = keyof typeof requestStatusLabels;
export type LeaveRequestListItem = {
    id: number;
    leave_type: NamedEntry;
    starts_on: string;
    ends_on: string;
    amount_hundredths: number;
    unit: LeaveUnit;
    status: LeaveRequestStatus;
    employee?: { user: NamedEntry };
};

export type LeaveApprovalStep = {
    id: number;
    position: number;
    status: LeaveRequestStatus;
    is_current: boolean;
    approver?: { user: NamedEntry } | null;
    assignees?: { user: NamedEntry }[];
    decided_by: NamedEntry | null;
    decided_at: string | null;
    comment: string | null;
};

export type LeaveRequestDetails = LeaveRequestListItem & {
    employee: { user: NamedEntry };
    timezone: string;
    working_days: number;
    minutes_per_day: number | null;
    created_at: string;
    withdrawn_at: string | null;
    substitute: { user: NamedEntry } | null;
    leave_approval_workflow_version_id: number | null;
    approval_step: LeaveApprovalStep | null;
    approval_steps: LeaveApprovalStep[];
    reservations: {
        id: number;
        amount_hundredths: number;
        balance: { year: number; leave_type: NamedEntry };
        usage: {
            amount_hundredths: number;
            refund: { id: number } | null;
        } | null;
    }[];
};

export type BalanceSummary = {
    id: number;
    year: number;
    employee_id: number;
    employee_name: string;
    pool_name: string;
    unit: LeaveUnit;
    opening_hundredths: number;
    movements_hundredths: number;
    reserved_hundredths: number;
    used_hundredths: number;
    available_hundredths: number;
};

export const balanceEventLabels = {
    opening: 'Opening balance',
    accrual: 'Accrual',
    carryover_in: 'Carryover received',
    carryover_out: 'Carryover transferred',
    adjustment: 'Manual adjustment',
    reservation: 'Reserved',
    release: 'Reservation released',
    refund: 'Leave refunded',
    usage: 'Used',
};

export type BalanceHistoryEntry = {
    id: number;
    kind: keyof typeof balanceEventLabels;
    occurred_at: string;
    effective_on: string | null;
    amount_hundredths: number;
    reason: string | null;
    actor: string | null;
    request_id: number | null;
};

export type TeamAvailability = {
    available: number;
    partial: number;
    away: number;
    off: number;
};
