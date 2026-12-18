import type { NamedEntry } from '@/types/administration';

export const hrKinds = {
    text: 'Text',
    long_text: 'Long text',
    date: 'Date',
    single_select: 'Single choice',
    multi_select: 'Multiple choices',
};

export type HrKind = keyof typeof hrKinds;
export type HrPermission = 'hidden' | 'read' | 'edit';
export type HrValue = string | string[] | null;
export type HrDefinition = NamedEntry & {
    kind: HrKind;
    options: string[] | null;
    permissions: Record<
        'employee' | 'team_manager' | 'administrator',
        HrPermission
    >;
};
export type HrProfileField = NamedEntry & {
    category: string;
    kind: HrKind;
    options: string[];
    permission: Exclude<HrPermission, 'hidden'>;
    value: HrValue;
};
