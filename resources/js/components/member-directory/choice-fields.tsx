import { Checkbox } from '@/components/ui/checkbox';
import { useTranslation } from '@/hooks/use-translation';

/** Matches App\Services\MemberDirectory\DirectoryPolicy::FIELDS. */
export interface DirectoryChoices {
    listed: boolean;
    household: boolean;
    phone1: boolean;
    phone2: boolean;
    email: boolean;
    address: boolean;
}

interface Props {
    choices: DirectoryChoices;
    onChange: (choices: DirectoryChoices) => void;
}

/** One checkbox for the entry itself, and one for each detail in it. */
export default function ChoiceFields({ choices, onChange }: Readonly<Props>) {
    const { t } = useTranslation();
    const details: [keyof DirectoryChoices, string][] = [
        ['household', t('Household (spouse and children under 18)')],
        ['phone1', t('Primary Phone')],
        ['phone2', t('Secondary Phone')],
        ['email', t('Email')],
        ['address', t('Address')],
    ];

    const box = (field: keyof DirectoryChoices, label: string, disabled = false) => (
        <label key={field} className={`flex items-center gap-2 text-sm ${disabled ? 'text-muted-foreground' : ''}`}>
            <Checkbox checked={choices[field]} disabled={disabled} onCheckedChange={(on) => onChange({ ...choices, [field]: on === true })} />
            {label}
        </label>
    );

    return (
        <div className="space-y-3">
            {box('listed', t('Listed by name in the directory'))}
            <fieldset className="ms-6 space-y-3">
                <legend className="mb-2 text-sm text-muted-foreground">{t('Also show:')}</legend>
                {details.map(([field, label]) => box(field, label, !choices.listed))}
            </fieldset>
        </div>
    );
}
