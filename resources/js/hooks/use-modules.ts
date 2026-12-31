import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** Which modules the menus show (App\Services\Modules). Something that belongs to no module always shows. */
export function useModules() {
    const { disabledModules } = usePage<SharedData>().props;

    return { isModuleOn: (module?: string) => !module || !disabledModules?.includes(module) };
}
