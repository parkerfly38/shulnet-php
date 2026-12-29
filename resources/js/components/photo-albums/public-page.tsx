import { Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

/** The plain page around public albums, as on the public calendar. */
export default function PublicPage({ children }: Readonly<{ children: ReactNode }>) {
    const { organization } = usePage<{ organization?: { name: string } }>().props;

    return (
        <div className="min-h-screen bg-gradient-to-b from-blue-50 to-white text-gray-900 dark:from-gray-950 dark:to-gray-900 dark:text-gray-100">
            <header className="mx-auto max-w-6xl px-4 pt-8 text-sm font-medium text-blue-800 dark:text-blue-300">
                <Link href="/photo-albums">{organization?.name}</Link>
            </header>
            <main className="mx-auto max-w-6xl space-y-6 px-4 py-6">{children}</main>
        </div>
    );
}
