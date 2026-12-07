export interface AuditFieldChange {
    old: unknown;
    new: unknown;
}

export interface AuditEntry {
    id: number;
    created_at: string;
    user_id: number | null;
    user_name: string | null;
    category: 'change' | 'security' | 'access';
    event: string;
    type: string | null;
    type_label: string | null;
    auditable_id: number | null;
    description: string | null;
    changes: Record<string, AuditFieldChange> | null;
    metadata: Record<string, unknown> | null;
    source: string | null;
    ip_address: string | null;
}

export const REDACTED = '[redacted]';

const EVENT_LABELS: Record<string, string> = {
    created: 'Created',
    updated: 'Updated',
    deleted: 'Deleted',
    login: 'Signed in',
    login_failed: 'Failed sign-in',
    logout: 'Signed out',
    lockout: 'Locked out',
    password_reset: 'Password reset',
    password_reset_link_sent: 'Reset link sent',
    api_token_created: 'API token created',
    two_factor_failed: 'Wrong two-factor code',
    recovery_code_used: 'Recovery code used',
    exported: 'Exported',
    viewed: 'Viewed',
};

export function eventLabel(event: string): string {
    return EVENT_LABELS[event] ?? event.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
}

export function fieldLabel(field: string): string {
    return field.replace(/_id$/, '').replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
}

export function formatDateTime(value: string): string {
    return new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}

export const categoryBadgeClass: Record<AuditEntry['category'], string> = {
    change: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200',
    security: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
    access: 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
};
