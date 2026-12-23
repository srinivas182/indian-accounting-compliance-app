export type RoleValue = 'owner' | 'accountant' | 'staff' | 'ca';

export interface RoleOption {
    value: RoleValue;
    label: string;
    help: string;
    canBeAllowed: string[];
}

export interface Person {
    id: string;
    name: string;
    contact: string | null;
    role: RoleValue;
    allowed: string[];
    approveLimitPaise: number;
    joined: string;
    isYou: boolean;
}

export interface Invite {
    id: string;
    name: string;
    contact: string;
    role: RoleValue;
    expired: boolean;
}

export interface PeopleProps {
    people: Person[];
    invites: Invite[];
    roles: RoleOption[];
}
