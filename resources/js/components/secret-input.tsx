import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';

/** What the server sends in place of a stored secret; sending it back leaves the secret unchanged. */
export const SECRET_MASK = '••••••••';

interface Props {
    id: string;
    value: string;
    onChange: (value: string) => void;
    /** Offer a Remove button that clears a stored secret (only where saving a blank clears it). */
    allowRemove?: boolean;
    type?: 'password' | 'text';
}

/**
 * A field for an API secret, token or password. The server never sends a stored secret, only the mask.
 * The field then starts empty and says a value is saved; typing replaces it, and an emptied field keeps it.
 */
export default function SecretInput({ id, value, onChange, allowRemove = false, type = 'password' }: Readonly<Props>) {
    const { t } = useTranslation();
    const [saved] = useState(value === SECRET_MASK);
    const [removed, setRemoved] = useState(false);
    const keepsSaved = saved && !removed;

    return (
        <div className="flex gap-2">
            <Input
                id={id}
                dir="ltr"
                type={type}
                autoComplete="off"
                value={value === SECRET_MASK ? '' : value}
                onChange={(e) => onChange(e.target.value === '' && keepsSaved ? SECRET_MASK : e.target.value)}
                placeholder={keepsSaved ? t('Saved. Type a new value to replace it.') : ''}
            />
            {allowRemove && keepsSaved && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => {
                        setRemoved(true);
                        onChange('');
                    }}
                >
                    {t('Remove')}
                </Button>
            )}
        </div>
    );
}
