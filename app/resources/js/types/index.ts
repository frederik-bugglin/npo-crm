import { type Icon as PhosphorIcon } from '@phosphor-icons/react';

export interface Auth {
    user: User;
    darf?: { bearbeiten: boolean; verwalten: boolean; sichern: boolean };
    /** Set for auditors: the last day of their read access. */
    revisionBis?: string | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: PhosphorIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    pdfTeil: number;
    verein?: string | null;
    region: { waehrung: string; zahlenformat: 'ch' | 'de' };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
