import { Label } from '@/components/ui/label';
import { type ReactNode } from 'react';

/** A labelled form field with its hint and error. */
export default function Field({ id, label, hint, error, children }: Readonly<{ id: string; label: string; hint?: string; error?: string; children: ReactNode }>) {
    return (
        <div className="space-y-1">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && <p className="text-sm text-red-600 dark:text-red-400">{error}</p>}
        </div>
    );
}
