import type { LeaveUnit } from '@/types/leave';

export const frequencyLabels = { annual: 'Annual', monthly: 'Monthly' };
export type AccrualFrequency = keyof typeof frequencyLabels;

export type PolicyPool = { id: number; name: string; unit: LeaveUnit };
export type PolicyVersion = {
    id: number;
    effective_from: string;
    priority: number;
    contract_type_id: number | null;
    team_id: number | null;
    location_id: number | null;
    work_percentage: number | null;
    minimum_tenure_months: number;
    annual_hundredths: number;
    frequency: AccrualFrequency;
    prorate_first_year: boolean;
    prorate_work_percentage: boolean;
    carryover_limit_hundredths: number;
};
export type LeavePolicy = {
    id: number;
    name: string;
    leave_type: PolicyPool;
    latest_version: PolicyVersion | null;
    versions_count: number;
};
export type AccrualCalculation = {
    inputs: {
        employee_id: number;
        pool_id: number;
        as_of: string;
        hired_on: string | null;
        work_percentage: number;
        tenure_months: number | null;
        previous_available_hundredths: number;
    };
    result: {
        policy_id: number;
        policy_name: string;
        version_id: number;
        effective_from: string;
        pool_name: string;
        unit: LeaveUnit;
        frequency: AccrualFrequency;
        annual_allowance_hundredths: number;
        entitlement_hundredths: number;
        accrued_hundredths: number;
        carryover_hundredths: number;
        carryover_limit_hundredths: number;
        total_hundredths: number;
        grants: { date: string; amount_hundredths: number; due: boolean }[];
    };
};
