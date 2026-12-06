import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { type ViewSwitch } from '@/types';
import { router } from '@inertiajs/react';
import { Home, ShieldCheck } from 'lucide-react';
import { useState } from 'react';

interface ViewSwitcherProps {
    viewSwitch: ViewSwitch;
    className?: string;
    onSwitch?: () => void;
}

const icons: Record<string, typeof Home> = {
    admin: ShieldCheck,
    member: Home,
};

/** Toggle between the admin and member views. Only rendered for staff users with a member portal. */
export function ViewSwitcher({ viewSwitch, className, onSwitch }: ViewSwitcherProps) {
    const { t } = useTranslation();
    const [isLoading, setIsLoading] = useState(false);

    if (!viewSwitch?.enabled) {
        return null;
    }

    const switchTo = (view: string) => {
        if (view === viewSwitch.activeView || isLoading) {
            return;
        }

        setIsLoading(true);
        onSwitch?.();

        router.post(
            '/switch-view',
            { view },
            {
                preserveScroll: false,
                preserveState: false,
                onFinish: () => setIsLoading(false),
            },
        );
    };

    return (
        <div role="group" aria-label={t('Switch view')} className={cn('grid grid-cols-2 gap-1 rounded-md bg-muted p-1', className)}>
            {viewSwitch.views.map((view) => {
                const Icon = icons[view.value] ?? Home;
                const active = view.value === viewSwitch.activeView;

                return (
                    <Button
                        key={view.value}
                        type="button"
                        size="sm"
                        variant={active ? 'default' : 'ghost'}
                        aria-pressed={active}
                        disabled={isLoading}
                        onClick={() => switchTo(view.value)}
                    >
                        <Icon className="me-1 h-4 w-4" />
                        {t(view.label)}
                    </Button>
                );
            })}
        </div>
    );
}
